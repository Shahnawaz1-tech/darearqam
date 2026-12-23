<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionDocumentType;
use App\Models\Branch;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\StudentStatusHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Admissions\ApplicationRules;
use App\Support\Homepage\PublicTenant;
use App\Support\SafeOriginalFilename;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Applications families send from the website, up to the point where the
 * office finishes them on the ordinary admission form.
 */
class OnlineAdmissions
{
    /** No 0/O or 1/I: the number is read out on the phone and copied by hand. */
    private const LETTERS = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const PER_PHONE_PER_DAY = 10;

    /** Code of a document type => type of the student's document. */
    private const DOCUMENT_TYPES = ['B_FORM_COPY' => 'b_form', 'PREVIOUS_CERTIFICATE' => 'previous_certificate'];

    public function isOpen(Tenant $madrasa): bool
    {
        return $madrasa->admissions_open && $madrasa->isWritable() && PublicTenant::isOpen($madrasa);
    }

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return Branch::query()->where('is_active', true)->orderBy('name')->get();
    }

    /** @return Collection<int, AdmissionDocumentType> */
    public function documentTypes(): Collection
    {
        return AdmissionDocumentType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return array<string, list<string>> */
    public function documentRules(): array
    {
        $rules = ['documents' => ['nullable', 'array']];
        foreach ($this->documentTypes() as $type) {
            // Never more than pictures and PDF, whatever the settings say.
            $kinds = array_intersect((array) $type->allowed_mimes, ['jpg', 'jpeg', 'png', 'pdf']) ?: ['jpg', 'jpeg', 'png', 'pdf'];
            $rules["documents.{$type->id}"] = ['nullable', 'file', 'mimes:'.implode(',', $kinds), 'max:'.min((int) $type->max_size_kb, 10240)];
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data  Validated with ApplicationRules.
     * @param  array<int|string, UploadedFile|null>  $files  By document type id.
     */
    public function submit(Tenant $madrasa, array $data, array $files): AdmissionApplication
    {
        $data = $this->clean($data);
        $this->refuseRepeats($data);

        $session = AcademicSession::query()->where('is_active', true)->where('is_current', true)->first();
        $branches = $this->branches();
        $stored = [];

        try {
            return DB::transaction(function () use ($madrasa, $data, $files, $session, $branches, &$stored): AdmissionApplication {
                $application = AdmissionApplication::create([
                    ...$data,
                    // One branch needs no question; none means the main office.
                    'branch_id' => $branches->count() === 1 ? $branches->first()?->id : ($data['branch_id'] ?? null),
                    'academic_session_id' => $session?->id,
                    'admission_number' => $this->number(),
                    'status' => 'pending',
                    'submitted_at' => now(),
                ]);

                foreach ($this->documentTypes() as $type) {
                    $file = $files[$type->id] ?? null;
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }
                    $path = $file->store("tenants/{$madrasa->id}/admissions/{$application->id}", 'private');
                    if ($path === false) {
                        throw new RuntimeException('An admission document could not be stored.');
                    }
                    $stored[] = $path;
                    AdmissionDocument::create([
                        'admission_application_id' => $application->id,
                        'document_type_id' => $type->id,
                        'disk' => 'private',
                        'path' => $path,
                        'original_filename' => SafeOriginalFilename::fromUpload($file),
                        'mime_type' => (string) $file->getMimeType(),
                        'size_bytes' => (int) $file->getSize(),
                    ]);
                }
                $this->log($application, null, 'submitted', null);

                return $application;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($stored);

            throw $exception;
        }
    }

    /** Needs both the number and the phone; says nothing about which was wrong. */
    public function find(string $number, string $phone): ?AdmissionApplication
    {
        $wanted = ApplicationRules::plainNumber($number);

        return $wanted === '' ? null : AdmissionApplication::query()
            ->where('father_mobile', ApplicationRules::normalMobile($phone))
            ->get()
            ->first(fn (AdmissionApplication $application): bool => ApplicationRules::plainNumber((string) $application->admission_number) === $wanted);
    }

    /** @param  array<string, mixed>  $data */
    public function correct(AdmissionApplication $application, array $data, User $by): void
    {
        DB::transaction(function () use ($application, $data, $by): void {
            $application = $this->lock($application);
            $this->ensureUndecided($application);
            $application->fill($this->clean($data));
            $changed = array_keys($application->getDirty());
            if ($changed === []) {
                return;
            }
            $application->save();
            // Which fields, not their contents: the log is not a second copy of the family's details.
            $this->log($application, $by, 'updated', $application->status, changed: $changed);
        });
    }

    public function move(AdmissionApplication $application, string $status, ?string $message, User $by): void
    {
        DB::transaction(function () use ($application, $status, $message, $by): void {
            $application = $this->lock($application);
            $this->ensureNotAccepted($application);
            $previous = $application->status;
            if ($previous === $status || ($previous === 'rejected' && $status !== 'under_review')) {
                throw ValidationException::withMessages(['status' => __('This application has already changed. Open it again to see where it stands.')]);
            }
            $application->update(['status' => $status, 'family_message' => $message, 'reviewed_at' => now()]);
            $this->log($application, $by, $status, $previous, $message);
        });
    }

    /**
     * Makes a student waiting for admission, with guardian and documents. Doing
     * it twice returns the same student. Class, fees and roll number are given
     * on the admission form, which makes the student active.
     */
    public function accept(AdmissionApplication $application, User $by): Student
    {
        $copied = [];

        try {
            return DB::transaction(function () use ($application, $by, &$copied): Student {
                $application = $this->lock($application);
                if ($application->student_id !== null) {
                    return Student::query()->withTrashed()->findOrFail($application->student_id);
                }
                $this->ensureUndecided($application);

                $documents = $application->documents()->with('documentType')->orderBy('id')->get();
                $has = fn (string $code): bool => $documents->contains(fn (AdmissionDocument $document): bool => $document->documentType?->code === $code);
                $student = Student::create([
                    'name' => $application->student_name,
                    'father_name' => $application->father_name,
                    'date_of_birth' => $application->date_of_birth,
                    'gender' => $application->gender,
                    'phone' => $application->father_mobile,
                    'emergency_contact' => $application->father_mobile,
                    'address' => $application->current_address,
                    'study_program' => $application->department?->name,
                    'previous_school' => $application->previous_school,
                    'previous_class' => $application->previous_class,
                    'branch_id' => $application->branch_id,
                    'academic_session_id' => $application->academic_session_id,
                    'academic_year' => $application->academicSession?->name,
                    'session' => $application->academicSession?->name,
                    'has_b_form_copy' => $has('B_FORM_COPY'),
                    'has_father_cnic_copy' => $has('FATHER_CNIC_COPY'),
                    'has_previous_certificate' => $has('PREVIOUS_CERTIFICATE'),
                    'status' => 'pending_admission',
                    'created_by' => $by->id,
                    'updated_by' => $by->id,
                ]);
                StudentGuardian::create([
                    'student_id' => $student->id,
                    'name' => $application->guardian_name ?: $application->father_name,
                    'relationship' => $application->guardian_relationship ?: ($application->guardian_name ? 'Guardian' : 'Father'),
                    'phone' => $application->father_mobile,
                    'whatsapp_number' => $application->guardian_whatsapp,
                    'emergency_contact' => $application->father_mobile,
                    'address' => $application->current_address,
                    'is_primary' => true,
                    'can_receive_fee_alerts' => true,
                    'can_receive_attendance_alerts' => true,
                ]);

                foreach ($documents as $document) {
                    $this->copyDocument($document, $student, $by, $copied);
                }

                StudentStatusHistory::create([
                    'student_id' => $student->id, 'previous_status' => null, 'new_status' => 'pending_admission',
                    'reason' => "Online application {$application->admission_number} accepted", 'changed_by' => $by->id,
                ]);
                StudentActivityLog::create([
                    'student_id' => $student->id, 'user_id' => $by->id, 'action' => 'admission_created',
                    'description' => "Created from online application {$application->admission_number}",
                ]);

                $previous = $application->status;
                $application->update([
                    'status' => 'approved', 'student_id' => $student->id, 'approved_by_id' => $by->id,
                    'family_message' => null, 'reviewed_at' => now(),
                ]);
                $this->log($application, $by, 'approved', $previous);

                return $student;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($copied);

            throw $exception;
        }
    }

    /**
     * The student gets a copy, so removing it later leaves the application whole.
     *
     * @param  list<string>  $copied
     */
    private function copyDocument(AdmissionDocument $document, Student $student, User $by, array &$copied): void
    {
        $disk = Storage::disk('private');
        if (! $disk->exists($document->path)) {
            return;
        }
        $isPhoto = $document->documentType?->code === 'STUDENT_PHOTO';
        $folder = $isPhoto ? 'students/photos' : "students/{$student->id}/documents";
        $path = "tenants/{$student->tenant_id}/{$folder}/".Str::random(40).'.'.pathinfo($document->path, PATHINFO_EXTENSION);
        if (! $disk->copy($document->path, $path)) {
            throw new RuntimeException('An admission document could not be copied.');
        }
        $copied[] = $path;

        if ($isPhoto) {
            $student->update(['photo' => $path]);

            return;
        }
        StudentDocument::create([
            'student_id' => $student->id,
            'type' => self::DOCUMENT_TYPES[$document->documentType?->code] ?? 'other',
            'title' => $document->documentType->name ?? $document->original_filename,
            'file_path' => $path,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->size_bytes,
            'uploaded_by' => $by->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        foreach (['father_mobile', 'guardian_whatsapp'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = ApplicationRules::normalMobile($data[$field]);
            }
        }
        if (($data['hifz_status'] ?? null) !== 'in_progress') {
            $data['current_para'] = null;
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    private function refuseRepeats(array $data): void
    {
        $fromPhone = AdmissionApplication::query()->where('father_mobile', $data['father_mobile']);

        if ((clone $fromPhone)->where('student_name', $data['student_name'])->whereDate('date_of_birth', $data['date_of_birth'])
            ->whereNotIn('status', ['approved', 'rejected'])->exists()) {
            throw ValidationException::withMessages(['student_name' => __('We already have an application for this child. Check it with your application number, or call the madrasa.')]);
        }
        if ((clone $fromPhone)->where('submitted_at', '>', now()->subDay())->count() >= self::PER_PHONE_PER_DAY) {
            throw ValidationException::withMessages(['father_mobile' => __('Too many applications came from this number today. Please call the madrasa.')]);
        }
    }

    /** Random, so that nobody can walk through the numbers of other families. */
    private function number(): string
    {
        do {
            $number = 'A'.now()->format('y').'-';
            for ($i = 0; $i < 6; $i++) {
                $number .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
        } while (AdmissionApplication::query()->where('admission_number', $number)->exists());

        return $number;
    }

    private function lock(AdmissionApplication $application): AdmissionApplication
    {
        return AdmissionApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
    }

    private function ensureNotAccepted(AdmissionApplication $application): void
    {
        if ($application->status === 'approved') {
            throw ValidationException::withMessages(['status' => __('This application is already accepted. Change the student’s record instead.')]);
        }
    }

    private function ensureUndecided(AdmissionApplication $application): void
    {
        $this->ensureNotAccepted($application);
        if ($application->status === 'rejected') {
            throw ValidationException::withMessages(['status' => __('This application was refused. Open it again first.')]);
        }
    }

    /** @param  list<string>|null  $changed */
    private function log(AdmissionApplication $application, ?User $by, string $action, ?string $previous, ?string $remarks = null, ?array $changed = null): void
    {
        $application->auditLogs()->create([
            'actor_id' => $by?->id,
            'action' => $action,
            'previous_status' => $previous,
            'new_status' => $application->status,
            'changed_fields' => $changed,
            'remarks' => $remarks,
        ]);
    }
}
