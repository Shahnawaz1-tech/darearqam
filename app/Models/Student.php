<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Services\Admissions\AdmissionWorkflow;
use App\Services\PlanLimits;
use App\Support\PhotoName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $class_id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $name_ur
 * @property string|null $father_name
 * @property string|null $roll_number
 * @property string|null $registration_number
 * @property string $status active|inactive|graduated|dropped
 * @property string|null $session
 * @property Carbon|null $admission_date
 */
class Student extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** Every way of making a student active passes the plan's student limit. */
    protected static function booted(): void
    {
        $check = function (Student $student): void {
            app(PlanLimits::class)->ensureRoom((int) $student->tenant_id, PlanLimits::STUDENT);
        };

        static::creating(function (Student $student) use ($check): void {
            if (($student->getAttribute('status') ?? 'active') === 'active') {
                $check($student);
            }
        });
        static::updating(function (Student $student) use ($check): void {
            if ($student->isDirty('status') && $student->status === 'active') {
                $check($student);
            }
        });
        // The application this student came from is finished at the same moment.
        static::updated(function (Student $student): void {
            if ($student->wasChanged('status') && $student->status === 'active' && $student->getOriginal('status') === 'pending_admission') {
                app(AdmissionWorkflow::class)->studentEnrolled($student);
            }
        });
        static::restoring(function (Student $student) use ($check): void {
            if ($student->status === 'active') {
                $check($student);
            }
        });
    }

    protected $fillable = [
        'is_demo',
        'class_id', 'user_id', 'name', 'name_ur', 'father_name', 'roll_number',
        'registration_number', 'wifaq_registration_number', 'date_of_birth', 'gender', 'phone',
        'address', 'photo', 'b_form', 'status', 'admission_date', 'session',
        'admission_number', 'first_name', 'last_name', 'email', 'blood_group',
        'nationality', 'religion', 'city', 'province', 'country', 'mother_name',
        'previous_session', 'previous_registration_number', 'date_of_leaving', 'leaving_reason',
        'guardian_name', 'guardian_relationship', 'guardian_phone', 'guardian_email',
        'guardian_address', 'emergency_contact', 'academic_year', 'department',
        'study_program', 'enrollment_type', 'previous_school', 'previous_class',
        'distinguishing_mark', 'academic_qualification', 'district', 'monthly_fee',
        'requested_class',
        'admission_approved',
        'has_two_photos', 'has_b_form_copy', 'has_father_cnic_copy', 'has_previous_certificate',
        'parent_declaration_accepted', 'parent_signature_name', 'declaration_date', 'admission_approved_by', 'madrasa_stamp_present',
        'completed_para_count', 'hifz_completion_date', 'dastarbandi_date',
        'assigned_teacher_id', 'branch_id', 'section_id', 'academic_session_id', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'admission_date' => 'date',
        'has_two_photos' => 'boolean',
        'has_b_form_copy' => 'boolean',
        'has_father_cnic_copy' => 'boolean',
        'has_previous_certificate' => 'boolean',
        'parent_declaration_accepted' => 'boolean',
        'madrasa_stamp_present' => 'boolean',
        'admission_approved' => 'boolean',
        'declaration_date' => 'date',
        'date_of_leaving' => 'date',
        'monthly_fee' => 'decimal:2',
        'hifz_completion_date' => 'date',
        'dastarbandi_date' => 'date',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<MadrasaClass, $this>
     */
    public function class(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The newest photo: the one the student put on their own login, or the one
     * the office took. The student's own when nobody can tell which is newer.
     */
    public function photoUrl(): ?string
    {
        $own = $this->user?->avatar;

        if (! $this->photo || ($own !== null && PhotoName::time($this->user->avatar_path) >= PhotoName::time($this->photo))) {
            return $own;
        }

        // Another photo gets another address, or an open page goes on showing the old one.
        return route('student-files.students.photo', ['student' => $this->id, 'v' => substr(md5($this->photo), 0, 8)]);
    }

    /** @return HasMany<StudentFeeInvoice, $this> */
    public function feeInvoices(): HasMany
    {
        return $this->hasMany(StudentFeeInvoice::class);
    }

    /** @return HasMany<StudentFeeConcession, $this> */
    public function feeConcessions(): HasMany
    {
        return $this->hasMany(StudentFeeConcession::class);
    }

    /** @return HasMany<HostelResidency, $this> */
    public function hostelStays(): HasMany
    {
        return $this->hasMany(HostelResidency::class);
    }

    /** @return HasMany<LibraryLoan, $this> */
    public function bookLoans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class);
    }

    /** @return HasMany<WifaqEntry, $this> */
    public function wifaqEntries(): HasMany
    {
        return $this->hasMany(WifaqEntry::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    /** @return HasMany<StudentGuardian, $this> */
    public function guardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    /** @return HasMany<StudentDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }

    /** @return HasMany<AdmissionApplication, $this> */
    public function admissionApplications(): HasMany
    {
        return $this->hasMany(AdmissionApplication::class)->latest('id');
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'academic_session_id');
    }

    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'student_subject', 'student_id', 'subject_id')
            ->withTimestamps();
    }

    /** @return HasMany<StudentStatusHistory, $this> */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(StudentStatusHistory::class);
    }

    /** @return HasMany<StudentActivityLog, $this> */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(StudentActivityLog::class);
    }

    /** @return HasOne<StudentHifzEnrollment, $this> */
    public function hifzEnrollment(): HasOne
    {
        return $this->hasOne(StudentHifzEnrollment::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
