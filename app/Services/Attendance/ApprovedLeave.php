<?php

namespace App\Services\Attendance;

use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Builder;

/** Who has approved leave on a day. The register, the scanner and the alerts all ask here. */
class ApprovedLeave
{
    /**
     * @param  array<int, int>  $studentIds
     * @return array<int, int> Student => leave request.
     */
    public function ofStudents(array $studentIds, string $date): array
    {
        return $this->on('student_id', $studentIds, $date);
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, int> Person => leave request.
     */
    public function ofStaff(array $userIds, string $date): array
    {
        return $this->on('user_id', $userIds, $date);
    }

    /** @return Builder<LeaveRequest> */
    public static function covering(string $from, string $to): Builder
    {
        return LeaveRequest::query()->where('status', 'approved')
            ->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from);
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function on(string $column, array $ids, string $date): array
    {
        return $ids === [] ? [] : self::covering($date, $date)->whereIn($column, $ids)->orderBy('id')
            ->pluck('id', $column)->map(fn ($id): int => (int) $id)->all();
    }
}
