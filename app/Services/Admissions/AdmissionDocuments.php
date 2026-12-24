<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionDocumentType;
use App\Models\User;
use App\Support\SafeOriginalFilename;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * The papers of an application: what is asked for, what came, and whether the
 * office has checked it. Files are private and are never overwritten; a newer
 * one replaces the older, which stays in the history.
 */
class AdmissionDocuments
{
    private const KINDS = ['jpg', 'jpeg', 'png', 'pdf'];

    private const MAX_KB = 10240;

    public function __construct(
        private readonly AdmissionForm $form,
        private readonly AdmissionOptions $options,
        private readonly AdmissionWorkflow $workflow,
        private readonly AdmissionNotifier $notifier,
    ) {}

    /** @return Collection<int, AdmissionDocumentType> */
    public function types(): Collection
    {
        return AdmissionDocumentType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Never more than pictures and PDF, whatever the settings say.
     *
     * @return list<string>
     */
    public function kinds(AdmissionDocumentType $type): array
    {
        return array_values(array_intersect((array) $type->allowed_mimes, self::KINDS)) ?: self::KINDS;
    }

    public function maxKb(AdmissionDocumentType $type): int
    {
        return min((int) $type->max_size_kb, self::MAX_KB);
    }

    /** @return list<array{id: int, name: string, required: bool, kinds: list<string>, max_bytes: int}> The papers a form asks for. */
    public function offered(): array
    {
        return array_values($this->types()->map(fn (AdmissionDocumentType $type): array => [
            'id' => $type->id, 'name' => $type->localName(), 'required' => $type->is_required, 'kinds' => $this->kinds($type), 'max_bytes' => $this->maxKb($type) * 1024,
        ])->all());
    }

    /** @return array<string, list<string>> The file is judged by its content, not by its name. */
    public function rules(string $audience): array
    {
        $must = $audience === AdmissionForm::FAMILY && $this->options->on('online.documents_required');
        $rules = ['documents' => ['nullable', 'array'], 'files' => ['nullable', 'array']];
        foreach ($this->types() as $type) {
            $rules["documents.{$type->id}"] = $this->fileRules($must && $type->is_required, $this->kinds($type), $this->maxKb($type));
        }
        foreach ($this->form->fileFields($audience) as $field) {
            $rules["files.{$field['key']}"] = $this->fileRules($field['required'] && $audience === AdmissionForm::FAMILY, $field['kinds'], $field['max_kb']);
        }

        return $rules;
    }

    /** @return array<string, string> The papers by name, for messages about mistakes. */
    public function names(string $audience): array
    {
        $names = $this->form->names($audience);
        foreach ($this->types() as $type) {
            $names["documents.{$type->id}"] = $type->localName();
        }

        return $names;
    }

    /**
     * Stores the files of a form. The caller deletes $stored if its own work fails.
     *
     * @param  array<int|string, UploadedFile|null>  $documents  By document type id.
     * @param  array<string, UploadedFile|null>  $files  By key of a question of the madrasa's own.
     * @param  list<string>  $stored
     */
    public function store(AdmissionApplication $application, array $documents, array $files, ?User $by, string $audience, array &$stored): int
    {
        $count = 0;
        foreach ($this->types() as $type) {
            if (($documents[$type->id] ?? null) instanceof UploadedFile) {
                $this->put($application, $documents[$type->id], ['document_type_id' => $type->id], $by, $stored);
                $count++;
            }
        }
        foreach ($this->form->fileFields($audience) as $field) {
            if (($files[$field['key']] ?? null) instanceof UploadedFile) {
                $this->put($application, $files[$field['key']], ['field_key' => $field['key']], $by, $stored);
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param  array<int|string, UploadedFile|null>  $documents
     * @param  array<string, UploadedFile|null>  $files
     */
    public function add(AdmissionApplication $application, array $documents, array $files, User $by): void
    {
        $stored = [];
        try {
            DB::transaction(function () use ($application, $documents, $files, $by, &$stored): void {
                $application = $this->workflow->lock($application);
                $this->workflow->ensureUndecided($application);
                if ($this->store($application, $documents, $files, $by, AdmissionForm::OFFICE, $stored) === 0) {
                    throw ValidationException::withMessages(['documents' => __('Choose a file first.')]);
                }
                $this->workflow->log($application, $by, 'documents_added', $application->status);
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($stored);

            throw $exception;
        }
    }

    public function check(AdmissionApplication $application, AdmissionDocument $document, string $status, ?string $remarks, User $by): void
    {
        DB::transaction(function () use ($application, $document, $status, $remarks, $by): void {
            $application = $this->workflow->lock($application);
            $this->workflow->ensureUndecided($application);
            $document = $application->documents()->with('documentType')->findOrFail($document->id);
            if ($document->superseded_at !== null) {
                throw ValidationException::withMessages(['status' => __('A newer file has replaced this one. Check the newer file.')]);
            }
            $document->update(['status' => $status, 'remarks' => $remarks, 'checked_by_id' => $by->id, 'checked_at' => now()]);
            $this->workflow->log($application, $by, "document_{$status}", $application->status, $remarks, details: ['document' => $this->nameOf($document)]);

            // The family has to send something, so the application waits for them.
            $to = AdmissionStatus::DocumentsIncomplete;
            if ($status === 'replacement_requested' && $application->stage() !== $to && ! $application->stage()->waitsForFamily() && $application->stage()->canBecome($to)) {
                $this->workflow->change($application, $to, $by, $to->value);
                $this->notifier->send($application, 'correction_requested');
            }
        });
    }

    /**
     * Every paper asked for, with what came for it.
     *
     * @return list<array{key: string, type_id: int|null, field_key: string|null, name: string, required: bool, status: string, current: AdmissionDocument|null, older: list<AdmissionDocument>}>
     */
    public function overview(AdmissionApplication $application, string $audience = AdmissionForm::OFFICE): array
    {
        $all = $application->documents()->with(['documentType', 'checkedBy:id,name'])->orderByDesc('id')->get();
        $rows = [];
        foreach ($this->types() as $type) {
            $rows[] = $this->row("type{$type->id}", $type->id, null, $type->localName(), $type->is_required, $all->where('document_type_id', $type->id));
        }
        foreach ($this->form->fileFields($audience) as $field) {
            $rows[] = $this->row($field['key'], null, $field['key'], AdmissionOptions::text($field['label']), $field['required'], $all->where('field_key', $field['key']));
        }
        // Papers whose kind is no longer asked for are still shown.
        $shown = array_column($rows, 'key');
        foreach ($all->groupBy(fn (AdmissionDocument $file): string => $file->field_key ?? "type{$file->document_type_id}") as $key => $files) {
            if (! in_array($key, $shown, true)) {
                $rows[] = $this->row((string) $key, null, null, $this->nameOf($files->firstOrFail()), false, $files);
            }
        }

        return $rows;
    }

    /**
     * @param  Collection<int, AdmissionDocument>  $files  Newest first.
     * @return array{key: string, type_id: int|null, field_key: string|null, name: string, required: bool, status: string, current: AdmissionDocument|null, older: list<AdmissionDocument>}
     */
    private function row(string $key, ?int $type, ?string $field, string $name, bool $required, Collection $files): array
    {
        $current = $files->first(fn (AdmissionDocument $file): bool => $file->superseded_at === null);

        return [
            'key' => $key, 'type_id' => $type, 'field_key' => $field, 'name' => $name, 'required' => $required,
            'status' => $current->status ?? 'not_submitted', 'current' => $current,
            'older' => array_values($files->filter(fn (AdmissionDocument $file): bool => $file !== $current)->all()),
        ];
    }

    /** @return list<string> Names of required papers that nobody has marked as verified. */
    public function unverified(AdmissionApplication $application): array
    {
        return array_values(array_map(fn (array $row): string => $row['name'], array_filter(
            $this->overview($application),
            fn (array $row): bool => $row['required'] && $row['status'] !== 'verified',
        )));
    }

    /**
     * Papers the family can send now: refused ones, and required ones that never came.
     *
     * @return list<array{key: string, type_id: int|null, field_key: string|null, name: string, required: bool, status: string, current: AdmissionDocument|null, older: list<AdmissionDocument>}>
     */
    public function wantedFromFamily(AdmissionApplication $application): array
    {
        return array_values(array_filter(
            $this->overview($application, AdmissionForm::FAMILY),
            fn (array $row): bool => ($row['type_id'] !== null || $row['field_key'] !== null)
                && (in_array($row['status'], AdmissionDocument::REFUSED, true) || ($row['required'] && $row['status'] === 'not_submitted')),
        ));
    }

    public function nameOf(AdmissionDocument $document): string
    {
        if ($document->documentType !== null) {
            return $document->documentType->localName();
        }
        foreach ($document->field_key === null ? [] : $this->form->fileFields(AdmissionForm::OFFICE) as $field) {
            if ($field['key'] === $document->field_key) {
                return AdmissionOptions::text($field['label']);
            }
        }

        return $document->original_filename;
    }

    /**
     * @param  list<string>  $kinds
     * @return list<string>
     */
    private function fileRules(bool $required, array $kinds, int $maxKb): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'mimes:'.implode(',', $kinds), "max:{$maxKb}"];
    }

    /**
     * @param  array{document_type_id?: int, field_key?: string}  $for
     * @param  list<string>  $stored
     */
    private function put(AdmissionApplication $application, UploadedFile $file, array $for, ?User $by, array &$stored): void
    {
        $path = $file->store("tenants/{$application->tenant_id}/admissions/{$application->id}", 'private');
        if ($path === false) {
            throw new RuntimeException('An admission document could not be stored.');
        }
        $stored[] = $path;
        $application->documents()->current()->where($for)->update(['superseded_at' => now()]);
        AdmissionDocument::create([
            ...$for,
            'admission_application_id' => $application->id,
            'uploaded_by_id' => $by?->id,
            'disk' => 'private',
            'path' => $path,
            'original_filename' => SafeOriginalFilename::fromUpload($file),
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => (int) $file->getSize(),
            'status' => 'submitted',
        ]);
    }
}
