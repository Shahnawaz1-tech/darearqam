<?php

namespace App\Services\Admissions;

use App\Actions\Students\GenerateAdmissionNumber;
use App\Enums\AdmissionStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\Student;
use App\Models\StudentActivityLog;
use App\Models\StudentDocument;
use App\Models\StudentGuardian;
use App\Models\StudentHifzEnrollment;
use App\Models\StudentStatusHistory;
use App\Models\User;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Accepting an application: it becomes a student who waits for a class. The
 * class, roll number, fee and logins are given on the ordinary admission form,
 * which makes the student active.
 */
class AdmissionConversion
{
    /** Code of a document type => type of the student's document. */
    private const DOCUMENT_TYPES = ['B_FORM_COPY' => 'b_form', 'PREVIOUS_CERTIFICATE' => 'previous_certificate'];

    public function __construct(
        private readonly AdmissionWorkflow $workflow,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionNotifier $notifier,
        private readonly GenerateAdmissionNumber $numbers,
        private readonly StudentAccess $access,
        private readonly TenantContext $context,
    ) {}

    /**
     * Students who may be this same child: the same B-form number, or the same
     * name, birthday and father or phone.
     *
     * @return Collection<int, Student>
     */
    public function lookalikes(AdmissionApplication $application): Collection
    {
        if ($application->student_id !== null) {
            return new Collection;
        }

        return Student::query()->with('class:id,name')
            ->where(function (Builder $query) use ($application): void {
                if (filled($application->getAttribute('b_form'))) {
                    $query->orWhere('b_form', $application->getAttribute('b_form'));
                }
                if ($application->date_of_birth !== null) {
                    $query->orWhere(fn (Builder $same) => $same->where('name', $application->student_name)
                        ->whereDate('date_of_birth', $application->date_of_birth->toDateString())
                        ->where(fn (Builder $family) => $family->where('father_name', $application->father_name)
                            ->orWhere('phone', $application->father_mobile)
                            ->orWhereHas('guardians', fn (Builder $guardian) => $guardian->where('phone', $application->father_mobile))));
                }
                // No clue at all matches nobody.
                $query->orWhereRaw('1 = 0');
            })
            ->orderBy('id')->limit(5)->get();
    }

    /**
     * Doing it twice returns the same student.
     *
     * @param  int|null  $existing  A student who left and now comes back.
     * @param  bool  $different  The office looked at the students above: this is another child.
     */
    public function accept(AdmissionApplication $application, User $by, ?int $existing = null, bool $different = false): Student
    {
        $copied = [];

        try {
            return DB::transaction(function () use ($application, $by, $existing, $different, &$copied): Student {
                $application = $this->workflow->lock($application);
                if ($application->student_id !== null) {
                    return Student::query()->withTrashed()->findOrFail($application->student_id);
                }
                $this->workflow->ensureUndecided($application);
                $this->ensureReady($application);
                $returning = $this->returning($application, $by, $existing, $different);

                $documents = $application->documents()->current()->whereNotIn('status', AdmissionDocument::REFUSED)
                    ->with('documentType')->orderBy('id')->get();
                $student = $returning === null
                    ? $this->newStudent($application, $documents, $by)
                    : $this->bringBack($returning, $application, $documents, $by);
                $this->guardians($student, $application);
                $this->quran($student, $application, $by);
                foreach ($documents as $document) {
                    $this->copyDocument($document, $student, $by, $copied);
                }

                $this->workflow->change($application, AdmissionStatus::Approved, $by, 'approved', null, [
                    'student_id' => $student->id, 'approved_by_id' => $by->id,
                    'family_message' => null, 'reviewed_at' => now(), 'decided_at' => now(),
                ]);
                $this->notifier->send($application, 'approved');

                return $student;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($copied);

            throw $exception;
        }
    }

    private function ensureReady(AdmissionApplication $application): void
    {
        if (! $application->stage()->isOpen()) {
            throw ValidationException::withMessages(['status' => __('Send this application first. It is still a draft.')]);
        }
        $messages = array_map(fn (string $key): string => match ($key) {
            'assessment_open' => __('A test is still planned. Enter its result or cancel it first.'),
            'interview_open' => __('An interview is still planned. Enter its result or cancel it first.'),
            'assessment' => __('This madrasa accepts only after a test. Enter a result first.'),
            'interview' => __('This madrasa accepts only after an interview. Enter one first.'),
            default => __('Not all required papers are verified yet.'),
        }, $this->workflow->missingForApproval($application, $this->documents));
        if ($messages !== []) {
            throw ValidationException::withMessages(['status' => implode(' ', $messages)]);
        }
        // The student record needs these. A draft or an old application may lack them.
        if (blank($application->student_name) || blank($application->father_name) || blank($application->getAttribute('gender')) || $application->date_of_birth === null) {
            throw ValidationException::withMessages(['status' => __('Complete the child’s name, father’s name, birthday and gender first.')]);
        }
    }

    private function returning(AdmissionApplication $application, User $by, ?int $existing, bool $different): ?Student
    {
        $matches = $this->lookalikes($application);
        if ($existing !== null) {
            $student = Student::query()->whereKey($existing)->lockForUpdate()->first();
            if ($student === null || ! $matches->contains('id', $existing) || ! $this->access->canView($by, $student)) {
                throw ValidationException::withMessages(['student_id' => __('Choose one of the students shown.')]);
            }
            $taken = AdmissionApplication::query()->where('student_id', $student->id)->where('status', AdmissionStatus::Approved->value)->exists();
            if ($taken || in_array($student->status, ['active', 'suspended'], true)) {
                throw ValidationException::withMessages(['student_id' => __('This child is already a student here. Refuse the application instead of accepting it again.')]);
            }

            return $student;
        }
        if ($matches->isEmpty()) {
            return null;
        }
        $sameForm = filled($application->getAttribute('b_form')) && $matches->contains('b_form', $application->getAttribute('b_form'));
        if ($sameForm || ! $different) {
            throw ValidationException::withMessages(['student_id' => $sameForm
                ? __('A student with this B-form number is already on record.')
                : __('A student with the same name and birthday is already on record. Say whether this is the same child.')]);
        }

        return null;
    }

    /** @param  Collection<int, AdmissionDocument>  $documents */
    private function newStudent(AdmissionApplication $application, Collection $documents, User $by): Student
    {
        $student = Student::create([
            ...$this->details($application, $documents),
            'phone' => $this->freePhone($application->father_mobile),
            'admission_number' => $this->numbers->handle($this->context->current() ?? abort(403), $application->academicSession?->name),
            'status' => 'pending_admission',
            'created_by' => $by->id,
            'updated_by' => $by->id,
        ]);
        $kind = $application->getAttribute('channel') === 'office' ? 'Application' : 'Online application';
        $this->remember($student, null, "{$kind} {$application->admission_number} accepted", 'admission_created', 'Created from '.lcfirst($kind)." {$application->admission_number}", $by);

        return $student;
    }

    /**
     * Someone who studied here before keeps the record and admission number.
     * Class and roll number are given again; the earlier ones stay in the
     * enrollment history.
     *
     * @param  Collection<int, AdmissionDocument>  $documents
     */
    private function bringBack(Student $student, AdmissionApplication $application, Collection $documents, User $by): Student
    {
        $previous = $student->status;
        $student->update([
            ...array_filter($this->details($application, $documents), fn (mixed $value): bool => $value !== null && $value !== false),
            'admission_number' => $student->admission_number
                ?: $this->numbers->handle($this->context->current() ?? abort(403), $application->academicSession?->name),
            'class_id' => null, 'section_id' => null, 'roll_number' => null,
            'status' => 'pending_admission',
            'updated_by' => $by->id,
        ]);
        $this->remember($student, $previous, "Application {$application->admission_number} accepted for a returning student", 'admission_reopened', "Comes back with application {$application->admission_number}", $by);

        return $student;
    }

    /**
     * @param  Collection<int, AdmissionDocument>  $documents
     * @return array<string, mixed>
     */
    private function details(AdmissionApplication $application, Collection $documents): array
    {
        $has = fn (string $code): bool => $documents->contains(fn (AdmissionDocument $document): bool => $document->documentType?->code === $code);
        $value = fn (string $key): mixed => $application->getAttribute($key);

        return [
            'name' => $application->student_name,
            'name_ur' => $value('student_name_ur'),
            'father_name' => $application->father_name,
            'date_of_birth' => $application->date_of_birth,
            'gender' => $value('gender'),
            'b_form' => $value('b_form'),
            'blood_group' => $application->bloodGroup?->name,
            'nationality' => $value('nationality'),
            'religion' => $value('religion'),
            'emergency_contact' => $value('emergency_contact') ?: $application->father_mobile,
            'address' => $value('current_address'),
            'city' => $value('city_name'),
            'district' => $value('district_name'),
            'province' => $application->province?->name,
            'study_program' => $application->department?->name,
            'requested_class' => $application->madrasaClass?->name,
            'previous_school' => mb_substr(implode(' / ', array_filter([$value('previous_school'), $value('previous_madrasa')])), 0, 150) ?: null,
            'previous_class' => $value('previous_class'),
            'academic_qualification' => $value('previous_education') === null ? null : mb_substr((string) $value('previous_education'), 0, 150),
            'branch_id' => $application->branch_id,
            'academic_session_id' => $application->academic_session_id,
            'academic_year' => $application->academicSession?->name,
            'session' => $application->academicSession?->name,
            'admission_date' => $application->admission_date,
            'has_b_form_copy' => $has('B_FORM_COPY'),
            'has_father_cnic_copy' => $has('FATHER_CNIC_COPY'),
            'has_previous_certificate' => $has('PREVIOUS_CERTIFICATE'),
        ];
    }

    /**
     * Brothers and sisters share the father's phone, but the admission form
     * takes a phone for one student only. The guardian keeps it in any case.
     */
    private function freePhone(?string $phone): ?string
    {
        return $phone === null || Student::withTrashed()->where('phone', $phone)->exists() ? null : $phone;
    }

    /** One record when the father is the guardian, two when someone else is. */
    private function guardians(Student $student, AdmissionApplication $application): void
    {
        $value = fn (string $key): mixed => $application->getAttribute($key);
        $address = $value('current_address');
        $emergency = $value('emergency_contact') ?: $application->father_mobile;
        $other = filled($application->guardian_name) && ! $this->sameName($application->guardian_name, $application->father_name);
        // A family that was not asked is told, as accepted families always were. A "no" is kept.
        $alerts = ['can_receive_fee_alerts' => $application->wants_fee_alerts ?? true, 'can_receive_attendance_alerts' => $application->wants_attendance_alerts ?? true];
        $father = [
            'name' => $application->father_name,
            'relationship' => $other ? 'Father' : ($value('guardian_relationship') ?: 'Father'),
            'phone' => $application->father_mobile,
            'email' => $value('father_email') ?: ($other ? null : $value('guardian_email')),
            'cnic' => $value('father_cnic') ?: ($other ? null : $value('guardian_cnic')),
            'occupation' => $value('father_occupation'),
            'whatsapp_number' => $other ? null : $value('guardian_whatsapp'),
            'emergency_contact' => $emergency,
            'address' => $address,
        ];

        if (! $other) {
            $this->guardian($student, [...$father, ...$alerts, 'is_primary' => true]);

            return;
        }
        $this->guardian($student, [
            'name' => $application->guardian_name,
            'relationship' => $value('guardian_relationship') ?: 'Guardian',
            'phone' => $value('guardian_mobile') ?: $application->father_mobile,
            'email' => $value('guardian_email'),
            'cnic' => $value('guardian_cnic'),
            'whatsapp_number' => $value('guardian_whatsapp'),
            'emergency_contact' => $emergency,
            'address' => $value('guardian_address') ?: $address,
            ...$alerts,
            'is_primary' => true,
        ]);
        $this->guardian($student, [...$father, 'is_primary' => false, 'can_receive_fee_alerts' => false, 'can_receive_attendance_alerts' => false]);
    }

    /**
     * A returning student may already have this person on record: that one is
     * brought up to date, with the login it may have.
     *
     * @param  array<string, mixed>  $data
     */
    private function guardian(Student $student, array $data): void
    {
        $known = $student->guardians()->get()->first(fn (StudentGuardian $guardian): bool => $this->sameName($guardian->getAttribute('name'), $data['name']));
        if ($data['is_primary']) {
            $student->guardians()->when($known !== null, fn (Builder $query) => $query->whereKeyNot($known?->getKey()))->update(['is_primary' => false]);
        }
        if ($known !== null) {
            $known->update(array_filter($data, fn (mixed $value): bool => $value !== null));

            return;
        }
        StudentGuardian::create([...$data, 'student_id' => $student->id]);
    }

    /** What the family said about Quran learning, where the Hifz pages look for it. */
    private function quran(Student $student, AdmissionApplication $application, User $by): void
    {
        $code = $application->department?->code;
        $level = $application->tajweedLevel?->name;
        $progress = match ($application->getAttribute('hifz_status')) {
            'completed' => 'Hifz completed',
            'in_progress' => 'Hifz in progress'.($application->getAttribute('current_para') ? ', para '.$application->getAttribute('current_para') : ''),
            default => null,
        };
        if (! in_array($code, ['HIFZ', 'NAZRA'], true) && $level === null && $progress === null) {
            return;
        }
        $enrollment = StudentHifzEnrollment::query()->firstOrNew(['student_id' => $student->id]);
        $enrollment->fill(array_filter([
            'hifz_program' => $code === 'HIFZ' ? true : null,
            'nazra_program' => $code === 'NAZRA' ? true : null,
            'quran_learning_level' => $level,
            'previous_hifz_progress' => $progress,
            'created_by' => $enrollment->exists ? null : $by->id,
            'updated_by' => $by->id,
        ], fn (mixed $value): bool => $value !== null))->save();
    }

    private function sameName(?string $one, ?string $two): bool
    {
        return Str::lower(Str::squish((string) $one)) === Str::lower(Str::squish((string) $two));
    }

    private function remember(Student $student, ?string $previous, string $reason, string $action, string $description, User $by): void
    {
        StudentStatusHistory::create([
            'student_id' => $student->id, 'previous_status' => $previous, 'new_status' => 'pending_admission',
            'reason' => $reason, 'changed_by' => $by->id,
        ]);
        StudentActivityLog::create([
            'student_id' => $student->id, 'user_id' => $by->id, 'action' => $action, 'description' => $description,
        ]);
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
            'title' => mb_substr($document->documentType->name ?? $this->documents->nameOf($document), 0, 150),
            'file_path' => $path,
            'original_filename' => $document->original_filename,
            'mime_type' => $document->mime_type,
            'file_size' => $document->size_bytes,
            'uploaded_by' => $by->id,
        ]);
    }
}
