<?php

namespace App\Services\Syllabus;

use App\Models\LessonPlan;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusAudit;
use App\Models\SyllabusItem;
use App\Models\SyllabusProgram;
use App\Models\SyllabusVersion;
use App\Models\TeachingEntry;
use App\Models\TeachingHoliday;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Keeps who changed what, with the values before and after. */
class SyllabusHistory
{
    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function record(string $action, Syllabus|SyllabusVersion|SyllabusItem|SyllabusAssignment|TeachingEntry|LessonPlan|TeachingHoliday|SyllabusProgram $record, string $title, ?User $by, array $old = [], array $new = [], ?string $reason = null): void
    {
        [$type, $syllabusId, $branchId] = match (true) {
            $record instanceof Syllabus => ['syllabus', $record->id, $record->branch_id],
            $record instanceof SyllabusVersion => ['version', $record->syllabus_id, $record->syllabus->branch_id],
            $record instanceof SyllabusItem => ['topic', $record->version->syllabus_id, $record->version->syllabus->branch_id],
            $record instanceof SyllabusAssignment => ['assignment', $record->syllabus_id, $record->class->branch_id],
            $record instanceof TeachingEntry => ['entry', $record->assignment->syllabus_id, $record->assignment->class->branch_id],
            $record instanceof LessonPlan => ['plan', $record->assignment->syllabus_id, $record->assignment->class->branch_id],
            $record instanceof TeachingHoliday => ['holiday', null, $record->branch_id],
            $record instanceof SyllabusProgram => ['program', null, null],
        };

        SyllabusAudit::create([
            'branch_id' => $branchId,
            'user_id' => $by?->id,
            'record_type' => $type,
            'record_id' => $record->getKey(),
            // A deleted syllabus is no longer there to point to.
            'syllabus_id' => $action === 'deleted' && $type === 'syllabus' ? null : $syllabusId,
            'action' => $action,
            'title' => mb_substr($title, 0, 200),
            'old_values' => $old === [] ? null : $old,
            'new_values' => $new === [] ? null : $new,
            'reason' => $reason,
        ]);
    }

    /**
     * The fields that differ from the saved record, before and after.
     *
     * @param  list<string>  $fields
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function changes(Model $record, array $fields): array
    {
        $old = $new = [];
        $plain = fn (mixed $value): mixed => $value instanceof CarbonInterface ? $value->toDateString() : $value;
        foreach ($fields as $field) {
            if ($record->isDirty($field)) {
                $old[$field] = $plain($record->getOriginal($field));
                $new[$field] = $plain($record->getAttribute($field));
            }
        }

        return [$old, $new];
    }
}
