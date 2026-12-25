<?php

namespace App\Http\Controllers\Syllabus;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Services\Syllabus\Board;
use App\Services\Syllabus\Coverage;
use App\Services\Syllabus\Progress;
use App\Services\Syllabus\SyllabusFigures;
use App\Services\Syllabus\TeachingCalendar;
use App\Services\Syllabus\TeachingRights;
use App\Services\Syllabus\Track;
use App\Services\Syllabus\Tracks;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What the pages of the module share. The office, teachers and (where allowed)
 * computer operators open the same pages under their own address; what each
 * sees is decided by Tracks.
 *
 * @phpstan-type Filters array{session: string, department: string, branch: string, class: string, section: string, subject: string, teacher: string, status: string, from: string, to: string}
 */
trait MiqdarPages
{
    use ActsInMadrasa;

    private function base(Request $request): string
    {
        return match (true) {
            $request->routeIs('teacher.*') => '/teacher/miqdar',
            $request->routeIs('operator.*') => '/operator/miqdar',
            default => '/admin/miqdar',
        };
    }

    /** An operator reads only while the madrasa allows it. The other roles pass by their route. */
    private function mayRead(Request $request): User
    {
        $user = $this->user($request);
        abort_if($request->routeIs('operator.*') && ! app(Tracks::class)->isReader($user), 403);

        return $user;
    }

    /** @return Filters */
    private function filters(Request $request, int $days = 7): array
    {
        $today = TeachingCalendar::day($this->today());
        $status = $this->text($request, 'status', 20);
        $to = $this->date($request, 'to')?->min($today) ?? $today;
        $from = $this->date($request, 'from') ?? $to->subDays($days - 1);

        return [
            // The current session, unless another one was asked for.
            'session' => $this->number($request, 'session') ?: (string) app(AcademicOptions::class)->defaultSession()?->id,
            'department' => $this->number($request, 'department'),
            'branch' => $this->number($request, 'branch'),
            'class' => $this->number($request, 'class'),
            'section' => $this->number($request, 'section'),
            'subject' => $this->number($request, 'subject'),
            'teacher' => $this->number($request, 'teacher'),
            'status' => in_array($status, Progress::STATUSES, true) ? $status : '',
            'from' => $from->min($to)->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    private function date(Request $request, string $key): ?CarbonImmutable
    {
        $value = $this->text($request, $key, 10);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
            ? TeachingCalendar::day($value) : null;
    }

    /**
     * Everything the person may see in the session, and the part that fits the filters.
     *
     * @param  Filters  $filters
     * @return array{0: Collection<string, Track>, 1: Board}
     */
    private function board(User $user, array $filters, Coverage $coverage): array
    {
        $tracks = app(Tracks::class);
        $all = $tracks->for($user, ['session' => $filters['session']]);

        return [$all, Board::make($tracks->narrow($all, $filters), $coverage, app(TeachingRights::class), TeachingCalendar::day($filters['to']), $filters['status'])];
    }

    /**
     * What the filters offer: only what has a syllabus the person may see.
     *
     * @param  Collection<string, Track>  $tracks
     * @return array<string, mixed>
     */
    private function choices(User $user, Collection $tracks): array
    {
        $options = app(AcademicOptions::class);
        $teachers = app(TeachingRights::class)->teachers($tracks);
        $classIds = fn (Collection $own): array => array_values($own->map(fn (Track $track): int => $track->assignment->class_id)->unique()->all());

        return [
            'sessions' => $options->sessions(),
            'departments' => $options->departments(),
            'branches' => $user->isMadrasaAdmin() ? $options->branches($user) : [],
            'classes' => array_values($tracks->groupBy(fn (Track $track): int => $track->assignment->class_id)->map(fn (Collection $own): array => [
                'id' => $own->first()?->assignment->class_id, 'name' => $own->first()?->className(), 'department_id' => $own->first()?->assignment->class->department_id,
                'sections' => array_values($own->map(fn (Track $track): ?array => $track->section === null ? null : ['id' => $track->section->id, 'name' => $track->section->name])->filter()->unique('id')->all()),
            ])->all()),
            'subjects' => array_values($tracks->groupBy(fn (Track $track): string => SyllabusFigures::subjectKey($track))->sortKeys()->map(fn (Collection $own): array => [
                'id' => $own->first()?->assignment->subject_id, 'name' => $own->first()?->assignment->subject->name, 'class_ids' => $classIds($own),
                'ids' => array_values($own->map(fn (Track $track): int => $track->assignment->subject_id)->unique()->all()),
            ])->all()),
            'teachers' => User::query()->whereIn('id', array_unique(array_merge([], ...array_values($teachers))))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $teacher): array => ['id' => $teacher->id, 'name' => $teacher->name])->all(),
        ];
    }
}
