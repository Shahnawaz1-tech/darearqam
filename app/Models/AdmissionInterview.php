<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $admission_application_id
 * @property int|null $interviewer_id
 * @property string|null $interviewer_name
 * @property Carbon $scheduled_on
 * @property string|null $scheduled_time
 * @property string|null $place
 * @property string $status
 * @property bool|null $student_attended
 * @property bool|null $parent_attended
 * @property string|null $recommendation
 * @property string|null $remarks
 * @property-read AdmissionApplication|null $application
 */
class AdmissionInterview extends TenantOwnedModel
{
    public const RECOMMENDATIONS = ['admit', 'admit_with_condition', 'do_not_admit'];

    protected $attributes = ['status' => 'scheduled'];

    protected $fillable = [
        'admission_application_id', 'interviewer_id', 'interviewer_name', 'scheduled_on', 'scheduled_time', 'place', 'status',
        'student_attended', 'parent_attended', 'recommendation', 'remarks', 'completed_at', 'created_by_id', 'recorded_by_id',
    ];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'student_attended' => 'boolean', 'parent_attended' => 'boolean', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<AdmissionApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}
