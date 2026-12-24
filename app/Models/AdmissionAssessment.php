<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A test of one applicant.
 *
 * @property int $id
 * @property int $admission_application_id
 * @property int|null $template_id
 * @property string $name
 * @property string $category
 * @property int $total_marks
 * @property int $passing_marks
 * @property list<array{name: string, marks: int}>|null $criteria
 * @property int|null $evaluator_id
 * @property string|null $evaluator_name
 * @property Carbon $scheduled_on
 * @property string|null $scheduled_time
 * @property string|null $place
 * @property string $status
 * @property list<float>|null $scores
 * @property string|null $marks
 * @property bool|null $passed
 * @property string|null $remarks
 * @property-read AdmissionApplication|null $application
 */
class AdmissionAssessment extends TenantOwnedModel
{
    /** missed: the child did not come. */
    public const STATUSES = ['scheduled', 'completed', 'missed', 'cancelled'];

    protected $attributes = ['status' => 'scheduled'];

    protected $fillable = [
        'admission_application_id', 'template_id', 'name', 'category', 'total_marks', 'passing_marks', 'criteria',
        'evaluator_id', 'evaluator_name', 'scheduled_on', 'scheduled_time', 'place', 'status', 'scores', 'marks', 'passed',
        'remarks', 'completed_at', 'created_by_id', 'recorded_by_id',
    ];

    protected function casts(): array
    {
        return [
            'criteria' => 'array', 'scores' => 'array', 'scheduled_on' => 'date', 'passed' => 'boolean', 'completed_at' => 'datetime',
            'total_marks' => 'integer', 'passing_marks' => 'integer', 'marks' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<AdmissionApplication, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    /** @return BelongsTo<AdmissionAssessmentTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(AdmissionAssessmentTemplate::class, 'template_id');
    }
}
