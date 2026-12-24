<?php

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\User;
use App\Support\Admissions\ApplicationRules;
use App\Support\Admissions\FormFields;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Writes applications down: from the website, from the office, and corrections
 * to both. The same answers are cleaned and checked the same way.
 *
 * @phpstan-type Files array{documents?: array<int|string, \Illuminate\Http\UploadedFile|null>, files?: array<string, \Illuminate\Http\UploadedFile|null>}
 */
class AdmissionIntake
{
    /** No 0/O or 1/I: the number is read out on the phone and copied by hand. */
    private const LETTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const PER_PHONE_PER_DAY = 10;

    public function __construct(
        private readonly AdmissionForm $form,
        private readonly AdmissionOptions $options,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionWorkflow $workflow,
        private readonly AdmissionNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated with AdmissionForm::rules().
     * @param  Files  $files
     * @param  User|null  $by  Null when the family sends it.
     * @param  array<string, mixed>  $with  Never from the browser: branch of the person writing, inquiry.
     */
    public function create(array $data, array $files, ?User $by, bool $draft = false, array $with = []): AdmissionApplication
    {
        $audience = $by === null ? AdmissionForm::FAMILY : AdmissionForm::OFFICE;
        $data = [...$this->clean($data), 'custom_fields' => $this->form->answers($data, $audience), ...$with];
        $data['branch_id'] ??= $this->onlyBranch();
        $data['academic_session_id'] ??= $this->options->sessions(office: $by !== null)->first()?->id;
        $this->form->refuseMismatch($data, $by === null);
        $this->refuseRepeats($data, $by === null);

        return $this->storing(fn (array &$stored): AdmissionApplication => $this->write($data, $files, $by, $draft, $audience, $stored));
    }

    /**
     * Corrections by the office. A draft may be sent at the same time.
     *
     * @param  array<string, mixed>  $data
     */
    public function correct(AdmissionApplication $application, array $data, User $by, bool $send = false): void
    {
        $this->storing(function () use ($application, $data, $by, $send): AdmissionApplication {
            $application = $this->workflow->lock($application);
            $this->workflow->ensureUndecided($application);
            if ($send && $application->stage() !== AdmissionStatus::Draft) {
                throw ValidationException::withMessages(['status' => __('This application has already changed. Open it again to see where it stands.')]);
            }
            $clean = $this->clean($data);
            // Only what was on the page: a question that is not asked keeps its answer.
            if (array_key_exists('custom', $data)) {
                $clean['custom_fields'] = $this->form->answers($data, AdmissionForm::OFFICE, $application->custom_fields);
            }
            $this->form->refuseMismatch([...$application->only(['branch_id', 'department_id', 'class_id', 'section_id']), ...$clean], false);
            $application->fill($clean);
            $changed = array_keys($application->getDirty());
            if ($application->isDirty(['b_form', 'father_mobile', 'student_name', 'date_of_birth'])) {
                $this->refuseRepeats([...$application->only(['b_form', 'father_mobile', 'student_name']), 'date_of_birth' => $application->date_of_birth?->toDateString()], false, $application->id);
            }
            if ($send) {
                $application->fill(['form_version_id' => $this->form->version()?->id, 'submitted_at' => now()]);
                $this->workflow->change($application, AdmissionStatus::Pending, $by, 'submitted');
                $this->notifier->send($application, 'submitted');
            } elseif ($changed !== []) {
                $application->save();
                // Which fields, not their contents: the log is not a second copy of the family's details.
                $this->workflow->log($application, $by, 'updated', $application->status, changed: $changed);
            }

            return $application;
        });
    }

    /**
     * The family answers a request: a few words, papers, or both.
     *
     * @param  Files  $files
     */
    public function reply(AdmissionApplication $application, ?string $words, array $files): void
    {
        $this->storing(function (array &$stored) use ($application, $words, $files): AdmissionApplication {
            $application = $this->workflow->lock($application);
            if (! $this->canReply($application)) {
                throw ValidationException::withMessages(['reply' => __('The madrasa is not waiting for an answer. Please call if something has changed.')]);
            }
            $wanted = $this->documents->wantedFromFamily($application);
            $documents = array_intersect_key($files['documents'] ?? [], array_flip(array_filter(array_column($wanted, 'type_id'))));
            $own = array_intersect_key($files['files'] ?? [], array_flip(array_filter(array_column($wanted, 'field_key'))));
            $count = $this->documents->store($application, $documents, $own, null, AdmissionForm::FAMILY, $stored);
            if ($count === 0 && blank($words)) {
                throw ValidationException::withMessages(['reply' => __('Write an answer or add a paper.')]);
            }
            $previous = $application->status;
            // Back to the office only when no refused paper is left.
            $left = array_filter($this->documents->wantedFromFamily($application), fn (array $row): bool => $row['status'] !== 'not_submitted');
            if ($application->stage()->waitsForFamily() && $left === []) {
                $application->update(['status' => AdmissionStatus::UnderReview->value, 'family_message' => null]);
                $this->workflow->settle($application);
            }
            $this->workflow->log($application, null, 'family_replied', $previous, $words, details: $count > 0 ? ['papers' => $count] : null);

            return $application;
        });
    }

    public function canReply(AdmissionApplication $application): bool
    {
        return $application->stage()->isOpen()
            && ($application->stage()->waitsForFamily()
                || $application->documents()->current()->whereIn('status', ['rejected', 'replacement_requested'])->exists());
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Files  $files
     * @param  list<string>  $stored
     */
    private function write(array $data, array $files, ?User $by, bool $draft, string $audience, array &$stored): AdmissionApplication
    {
        $application = AdmissionApplication::create([
            ...$data,
            'channel' => $by === null ? 'online' : 'office',
            'locale' => $by === null ? app()->getLocale() : null,
            'created_by_id' => $by?->id,
            'admission_number' => $this->number(),
            'form_version_id' => $this->form->version()?->id,
            'status' => $draft ? AdmissionStatus::Draft->value : AdmissionStatus::Pending->value,
            'submitted_at' => $draft ? null : now(),
        ]);
        $this->documents->store($application, $files['documents'] ?? [], $files['files'] ?? [], $by, $audience, $stored);
        $agreed = $by === null
            ? array_map(fn (array $item): string => AdmissionOptions::text($item['text']), $this->options->declarations())
            : [];
        $this->workflow->log($application, $by, $draft ? 'drafted' : 'submitted', null, details: $agreed === [] ? null : ['agreed' => $agreed]);
        if (! $draft) {
            $this->notifier->send($application, 'submitted');
        }

        return $application;
    }

    /**
     * Everything or nothing: files are removed again when the records fail.
     *
     * @param  callable(list<string>&): AdmissionApplication  $work
     */
    private function storing(callable $work): AdmissionApplication
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($work, &$stored): AdmissionApplication {
                return $work($stored);
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('private')->delete($stored);

            throw ValidationException::withMessages(['b_form' => __('There is already an application with this B-form number.')]);
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($stored);

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        unset($data['custom'], $data['documents'], $data['files'], $data['declarations']);
        foreach (FormFields::all() as $key => $field) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $data[$key] = match ($field['type']) {
                'mobile' => ApplicationRules::normalMobile($data[$key]),
                'cnic' => ApplicationRules::normalCnic($data[$key]),
                'email' => blank($data[$key]) ? null : mb_strtolower(trim((string) $data[$key])),
                'yesno' => (bool) $data[$key],
                default => $data[$key] === '' ? null : $data[$key],
            };
        }
        if (array_key_exists('hifz_status', $data) && $data['hifz_status'] !== 'in_progress') {
            $data['current_para'] = null;
        }
        // Without a name there is no other guardian than the father.
        if (array_key_exists('guardian_name', $data) && blank($data['guardian_name'])) {
            foreach (FormFields::guardianOnly() as $key) {
                if (array_key_exists($key, $data)) {
                    $data[$key] = null;
                }
            }
        }

        return $data;
    }

    /** One branch needs no question; none means the main office. */
    private function onlyBranch(): ?int
    {
        $branches = $this->options->branches(office: true);

        return $branches->count() === 1 ? $branches->first()?->id : null;
    }

    /** @param  array<string, mixed>  $data */
    private function refuseRepeats(array $data, bool $family, ?int $except = null): void
    {
        $others = AdmissionApplication::query()->when($except !== null, fn ($query) => $query->whereKeyNot($except));
        $live = [...AdmissionStatus::open(), AdmissionStatus::Approved->value];

        if (filled($data['b_form'] ?? null)
            && ($same = (clone $others)->where('b_form_hash', AdmissionApplication::hashOf($data['b_form']))->first(['id', 'admission_number'])) !== null) {
            throw ValidationException::withMessages(['b_form' => $family
                ? __('We already have an application for this child. Check it with your application number, or call the madrasa.')
                : __('Application :number already has this B-form number.', ['number' => $same->admission_number])]);
        }
        if (blank($data['father_mobile'] ?? null)) {
            return;
        }
        $fromPhone = (clone $others)->where('father_mobile', $data['father_mobile']);
        if (filled($data['date_of_birth'] ?? null)
            && ($same = (clone $fromPhone)->where('student_name', $data['student_name'])->whereDate('date_of_birth', $data['date_of_birth'])
                ->whereIn('status', $live)->first(['id', 'admission_number'])) !== null) {
            throw ValidationException::withMessages(['student_name' => $family
                ? __('We already have an application for this child. Check it with your application number, or call the madrasa.')
                : __('Application :number is already open for this child.', ['number' => $same->admission_number])]);
        }
        if ($family && (clone $fromPhone)->where('submitted_at', '>', now()->subDay())->count() >= self::PER_PHONE_PER_DAY) {
            throw ValidationException::withMessages(['father_mobile' => __('Too many applications came from this number today. Please call the madrasa.')]);
        }
    }

    /** Random, so that nobody can walk through the numbers of other families. */
    private function number(): string
    {
        $prefix = (string) ($this->options->get('numbers.application_prefix') ?: 'A');
        do {
            $number = $prefix.now()->format('y').'-';
            for ($i = 0; $i < 6; $i++) {
                $number .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (AdmissionApplication::query()->where('admission_number', $number)->exists());

        return $number;
    }
}
