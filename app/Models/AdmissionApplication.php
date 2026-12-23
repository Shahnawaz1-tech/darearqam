<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property int|null $student_id
 * @property int|null $academic_session_id
 * @property string|null $admission_number The application's own number, not the student's.
 * @property string $status draft|pending|under_review|correction_requested|approved|rejected
 * @property string|null $family_message
 * @property Carbon|null $date_of_birth
 * @property Carbon|null $submitted_at
 */
class AdmissionApplication extends TenantOwnedModel
{
    public const HIFZ = ['not_started', 'in_progress', 'completed'];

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
    ];

    protected $hidden = [
        'b_form',
        'b_form_hash',
        'father_cnic',
        'father_cnic_hash',
    ];

    protected function casts(): array
    {
        return [
            'b_form' => 'encrypted',
            'father_cnic' => 'encrypted',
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

    public function madrasaClass(): BelongsTo
    {
        return $this->belongsTo(MadrasaClass::class, 'class_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function bloodGroup(): BelongsTo
    {
        return $this->belongsTo(AdmissionBloodGroup::class, 'blood_group_id');
    }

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

    public function tajweedLevel(): BelongsTo
    {
        return $this->belongsTo(AdmissionTajweedLevel::class, 'tajweed_level_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }
}
