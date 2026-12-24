<?php

namespace App\Models;

use App\Enums\AdmissionStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $student_id
 * @property int|null $academic_session_id
 * @property string|null $admission_number The application's own number, not the student's.
 * @property string $status See AdmissionStatus.
 * @property string $channel online|office
 * @property string|null $locale The language the family used.
 * @property int|null $department_id
 * @property int|null $class_id The class the family asked for. The office decides on the admission form.
 * @property int|null $section_id
 * @property int|null $form_version_id
 * @property int|null $contact_inquiry_id
 * @property string|null $student_name
 * @property string|null $father_name
 * @property string|null $father_mobile
 * @property string|null $guardian_name
 * @property string|null $family_message
 * @property array<string, mixed>|null $custom_fields
 * @property bool|null $wants_attendance_alerts
 * @property bool|null $wants_fee_alerts
 * @property Carbon|null $date_of_birth
 * @property Carbon|null $admission_date
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $declared_at
 * @property Carbon|null $decided_at
 * @property Carbon|null $enrolled_at
 * @property Carbon|null $confirmed_at
 */
class AdmissionApplication extends TenantOwnedModel
{
    public const HIFZ = ['not_started', 'in_progress', 'completed'];

    /** Sent by the family on the website, or written by the office. */
    public const CHANNELS = ['online', 'office'];

    /** How the family heard of the madrasa. */
    public const SOURCES = ['website', 'visit', 'family_or_friend', 'student_or_teacher', 'social_media', 'advertisement', 'phone', 'other'];

    /**
     * The B-form number is encrypted, so repeats are found by its hash. A refused
     * or finished application lets go of it: the child may apply again another year.
     */
    protected static function booted(): void
    {
        static::saving(function (AdmissionApplication $application): void {
            if (! $application->isDirty(['b_form', 'father_cnic', 'status'])) {
                return;
            }
            $holds = in_array($application->status, [...AdmissionStatus::open(), AdmissionStatus::Approved->value], true);
            $application->b_form_hash = $holds ? self::hashOf($application->b_form) : null;
            $application->father_cnic_hash = self::hashOf($application->father_cnic);
        });
    }

    public static function hashOf(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);

        return $digits === '' || $digits === null ? null : hash_hmac('sha256', $digits, (string) config('app.key'));
    }

    public function stage(): AdmissionStatus
    {
        return AdmissionStatus::from($this->status);
    }

    protected $fillable = [
        'created_by_id',
        'approved_by_id',
        'student_id',
        'branch_id',
        'admission_number',
        'status',
        'student_name',
        'student_name_ur',
        'father_name',
        'date_of_birth',
        'gender',
        'b_form',
        'b_form_hash',
        'blood_group_id',
        'nationality',
        'religion',
        'father_cnic',
        'father_cnic_hash',
        'father_occupation',
        'father_mobile',
        'guardian_name',
        'guardian_relationship',
        'guardian_whatsapp',
        'emergency_contact',
        'country',
        'province_id',
        'district_id',
        'city_id',
        'permanent_address',
        'current_address',
        'current_address_same',
        'academic_session_id',
        'department_id',
        'class_id',
        'previous_school',
        'previous_madrasa',
        'previous_class',
        'previous_education',
        'hifz_status',
        'current_para',
        'tajweed_level_id',
        'previous_result',
        'admission_date',
        'admission_fee',
        'monthly_fee',
        'discount_type',
        'discount_value',
        'office_remarks',
        'family_message',
        'submitted_at',
        'reviewed_at',
        'channel',
        'source',
        'locale',
        'section_id',
        'father_email',
        'guardian_mobile',
        'guardian_cnic',
        'guardian_email',
        'guardian_address',
        'wants_attendance_alerts',
        'wants_fee_alerts',
        'city_name',
        'district_name',
        'special_requirements',
        'family_remarks',
        'custom_fields',
        'form_version_id',
        'declared_at',
        'contact_inquiry_id',
        'decided_at',
        'enrolled_at',
        'confirmed_at',
        'confirmed_by_id',
    ];

    protected $hidden = [
        'b_form',
        'b_form_hash',
        'father_cnic',
        'father_cnic_hash',
        'guardian_cnic',
    ];

    protected function casts(): array
    {
        return [
            'b_form' => 'encrypted',
            'father_cnic' => 'encrypted',
            'guardian_cnic' => 'encrypted',
            'custom_fields' => 'array',
            'wants_attendance_alerts' => 'boolean',
            'wants_fee_alerts' => 'boolean',
            'declared_at' => 'datetime',
            'decided_at' => 'datetime',
            'enrolled_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'date_of_birth' => 'date',
            'admission_date' => 'date',
            'current_address_same' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'admission_fee' => 'decimal:2',
            'monthly_fee' => 'decimal:2',
            'discount_value' => 'decimal:2',
        ];
    }

    /** @return HasMany<AdmissionDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class);
    }

    /** @return HasMany<AdmissionAssessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(AdmissionAssessment::class);
    }

    /** @return HasMany<AdmissionInterview, $this> */
    public function interviews(): HasMany
    {
        return $this->hasMany(AdmissionInterview::class);
    }

    /** @return HasMany<AdmissionMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AdmissionMessage::class);
    }

    /** @return BelongsTo<AdmissionFormVersion, $this> The form the family filled in. */
    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(AdmissionFormVersion::class, 'form_version_id');
    }

    /** @return BelongsTo<ContactInquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(ContactInquiry::class, 'contact_inquiry_id');
    }

    /** @return HasMany<AdmissionApplicationAuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AdmissionApplicationAuditLog::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<AdmissionDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(AdmissionDepartment::class, 'department_id');
    }

    /** @return BelongsTo<MadrasaClass, $this> */
    public function madrasaClass(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<StudentSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(StudentSection::class, 'section_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /** @return BelongsTo<AdmissionBloodGroup, $this> */
    public function bloodGroup(): BelongsTo
    {
        return $this->belongsTo(AdmissionBloodGroup::class, 'blood_group_id');
    }

    /** @return BelongsTo<AdmissionProvince, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(AdmissionProvince::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(AdmissionDistrict::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(AdmissionCity::class);
    }

    /** @return BelongsTo<AdmissionTajweedLevel, $this> */
    public function tajweedLevel(): BelongsTo
    {
        return $this->belongsTo(AdmissionTajweedLevel::class, 'tajweed_level_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }
}
