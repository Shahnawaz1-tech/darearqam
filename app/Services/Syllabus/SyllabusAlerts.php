<?php

namespace App\Services\Syllabus;

use App\Jobs\DeliverSyllabusAlert;
use App\Models\LessonPlan;
use App\Models\SyllabusAlert;
use App\Models\TeachingEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SyllabusAlertRaised;
use App\Tenancy\PlatformDatabase;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Tells teachers and the office what needs attention in the open madrasa. Each
 * thing is told once: the key of an alert says what it is about and when.
 */
class SyllabusAlerts
{
    /** How many lessons or classes a message names before "and 5 more". */
    private const NAMED = 4;

    /** @var array<int, User> */
    private array $people = [];

    public function __construct(
        private readonly Tracks $tracks,
        private readonly Coverage $coverage,
        private readonly TeachingRights $rights,
        private readonly SyllabusSettings $settings,
        private readonly TenantContext $context,
    ) {}

    /** Returns how many new alerts there are. */
    public function send(): int
    {
        $settings = $this->settings->all();
        $wanted = array_keys(array_filter($settings['alerts']));
        $tracks = $this->tracks->all()->filter(fn (Track $track): bool => $track->isOpen());
        if ($wanted === [] || $tracks->isEmpty()) {
            return 0;
        }
        $today = TeachingCalendar::day($this->context->today());
        $board = Board::make($tracks, $this->coverage, $this->rights, $today);
        $managers = $this->managers();
        $count = 0;
        foreach ($wanted as $type) {
            $count += match ($type) {
                'upcoming' => $this->upcoming($board, $today),
                'reminder' => $this->notRecorded($board, $managers, $today, 'reminder'),
                'missed_entry' => $this->notRecorded($board, $managers, $today, 'missed_entry'),
                'behind' => $this->behind($board, $managers, $today),
                'target_near' => $this->targetNear($board, $managers, $today, $settings['near_days']),
                default => $this->completed($board, $managers),
            };
        }

        return $count;
    }

    /** Tomorrow's planned lessons, to the teacher of each. */
    private function upcoming(Board $board, CarbonImmutable $today): int
    {
        $day = $today->addDay();
        $lessons = [];
        LessonPlan::query()->with('item:id,title')->where('status', 'planned')->whereDate('planned_on', $day->toDateString())->orderBy('id')->get()
            ->each(function (LessonPlan $plan) use ($board, &$lessons): void {
                $key = $plan->assignment_id.':'.($plan->section_id ?? 0);
                $track = $board->tracks->get($key);
                foreach ($track === null ? [] : ($plan->teacher_id === null ? $board->teachers[$key] : [$plan->teacher_id]) as $teacherId) {
                    $lessons[$teacherId][] = $track->title().': '.$plan->item->title;
                }
            });

        return $this->toEach($lessons, 'upcoming', "upcoming:{$day->toDateString()}", '/teacher/miqdar/planner',
            fn (string $locale): string => __('Lessons planned for tomorrow', [], $locale));
    }

    /**
     * Classes whose timetable or plan had a lesson, but nobody recorded one:
     * today as a reminder, and the teaching day before as missed.
     *
     * @param  Collection<int, int|null>  $managers
     */
    private function notRecorded(Board $board, Collection $managers, CarbonImmutable $today, string $type): int
    {
        $missing = [];
        $from = $type === 'reminder' ? $today : $today->subDays(7);
        $recorded = TeachingEntry::query()->valid()->where('taught_on', '>=', $from)->toBase()->get(['assignment_id', 'section_id', 'taught_on'])
            ->map(fn (stdClass $row): string => $row->assignment_id.':'.(int) $row->section_id.':'.substr((string) $row->taught_on, 0, 10))->flip();
        $settled = LessonPlan::query()->where('planned_on', '>=', $from)->whereIn('status', ['planned', 'missed'])->toBase()->get(['assignment_id', 'section_id', 'planned_on', 'status'])
            ->groupBy(fn (stdClass $row): string => $row->assignment_id.':'.(int) $row->section_id.':'.substr((string) $row->planned_on, 0, 10));

        $calendar = $this->coverage->calendar;
        foreach ($board->tracks as $key => $track) {
            if ($board->progress[$key]->status === 'completed' || $track->startsOn()?->greaterThan($today)) {
                continue;
            }
            // Without a timetable nobody can know that there was a lesson, unless one was planned.
            $day = $type === 'reminder' ? $today : $this->lessonDayBefore($track, $today, $settled);
            if ($day === null) {
                continue;
            }
            $at = "{$key}:{$day->toDateString()}";
            $plans = $settled->get($at, collect());
            $expected = $plans->where('status', 'planned')->isNotEmpty() || ($calendar->hasTimetable($track) && $calendar->isTeachingDay($track, $day));
            // "Not held", with its reason, is an answer too.
            if ($expected && ! $recorded->has($at) && ($plans->isEmpty() || $plans->where('status', 'planned')->isNotEmpty())) {
                $missing[$key] = $day;
            }
        }
        if ($missing === []) {
            return 0;
        }

        $lines = [];
        foreach ($missing as $key => $day) {
            foreach ($board->teachers[$key] as $teacherId) {
                $lines[$teacherId][] = $board->tracks[$key]->title();
            }
        }
        $title = $type === 'reminder'
            ? fn (string $locale): string => __('Please record what you taught today', [], $locale)
            : fn (string $locale): string => __('A lesson was not recorded', [], $locale);
        $count = $this->toEach($lines, $type, "{$type}:{$today->toDateString()}", '/teacher/miqdar/teach', $title);

        // The office hears about missed days, not about lessons of today that may still be recorded.
        return $type === 'reminder' ? $count
            : $count + $this->toOffice($board, $managers, array_keys($missing), $type, "{$type}:office:{$today->toDateString()}", '/admin/miqdar/history', $title);
    }

    /** @param Collection<(int|string), Collection<int, stdClass>> $plans */
    private function lessonDayBefore(Track $track, CarbonImmutable $today, Collection $plans): ?CarbonImmutable
    {
        $start = $track->startsOn();
        for ($day = $today->subDay(), $i = 0; $i < 7; $day = $day->subDay(), $i++) {
            if ($start !== null && $day->lessThan($start)) {
                return null;
            }
            if ($plans->has("{$track->key()}:{$day->toDateString()}") || ($this->coverage->calendar->hasTimetable($track) && $this->coverage->calendar->isTeachingDay($track, $day))) {
                return $day;
            }
        }

        return null;
    }

    /** @param Collection<int, int|null> $managers */
    private function behind(Board $board, Collection $managers, CarbonImmutable $today): int
    {
        $late = array_keys(array_filter($board->progress, fn (Progress $progress): bool => $progress->status === 'behind'));
        if ($late === []) {
            return 0;
        }
        // Once a week is enough for something that takes weeks to catch up.
        $week = $today->format('o-W');
        $lines = [];
        foreach ($late as $key) {
            foreach ($board->teachers[$key] as $teacherId) {
                $lines[$teacherId][] = $board->tracks[$key]->title().' ('.$board->progress[$key]->done().'%)';
            }
        }
        $title = fn (string $locale): string => __('Syllabus behind the plan', [], $locale);

        return $this->toEach($lines, 'behind', "behind:{$week}", '/teacher/miqdar/classes', $title)
            + $this->toOffice($board, $managers, $late, 'behind', "behind:office:{$week}", '/admin/miqdar/analytics', $title);
    }

    /** @param Collection<int, int|null> $managers */
    private function targetNear(Board $board, Collection $managers, CarbonImmutable $today, int $days): int
    {
        $count = 0;
        foreach ($board->progress as $key => $progress) {
            $target = $progress->targetOn;
            if ($target === null || in_array($progress->status, ['completed', 'not_ready'], true) || $target->lessThan($today) || $target->greaterThan($today->addDays($days))) {
                continue;
            }
            $track = $board->tracks[$key];
            $message = fn (string $locale): string => __(':class is at :percent% and the target date is :date.', [
                'class' => $track->title(), 'percent' => $progress->done(), 'date' => $target->format('d-m-Y'),
            ], $locale);
            $count += $this->aboutTrack($board, $managers, $key, 'target_near', "target:{$key}:{$target->toDateString()}",
                fn (string $locale): string => __('The target date is near', [], $locale), $message);
        }

        return $count;
    }

    /** @param Collection<int, int|null> $managers */
    private function completed(Board $board, Collection $managers): int
    {
        $count = 0;
        foreach ($board->progress as $key => $progress) {
            if ($progress->status !== 'completed') {
                continue;
            }
            $track = $board->tracks[$key];
            $count += $this->aboutTrack($board, $managers, $key, 'completed', "completed:{$key}:v{$track->assignment->version?->number}",
                fn (string $locale): string => __('Syllabus completed', [], $locale),
                fn (string $locale): string => __(':class has completed ":title".', ['class' => $track->title(), 'title' => $track->assignment->syllabus->title], $locale));
        }

        return $count;
    }

    /**
     * One thing about one class, to its teachers and its managers.
     *
     * @param  Collection<int, int|null>  $managers
     * @param  \Closure(string): string  $title
     * @param  \Closure(string): string  $message
     */
    private function aboutTrack(Board $board, Collection $managers, string $key, string $type, string $alertKey, \Closure $title, \Closure $message): int
    {
        $track = $board->tracks[$key];
        $path = "/miqdar/progress/{$track->assignment->id}".($track->section === null ? '' : "/{$track->section->id}");
        $count = 0;
        foreach ($board->teachers[$key] as $teacherId) {
            $count += $this->tell($teacherId, $type, $alertKey, "/teacher{$path}", $title, $message);
        }
        foreach ($managers->filter(fn (?int $branchId): bool => $branchId === null || $branchId === $track->branchId())->keys() as $userId) {
            $count += $this->tell($userId, $type, $alertKey, "/admin{$path}", $title, $message);
        }

        return $count;
    }

    /**
     * @param  array<int, list<string>>  $lines  Person => what it is about.
     * @param  \Closure(string): string  $title
     */
    private function toEach(array $lines, string $type, string $key, string $url, \Closure $title): int
    {
        $count = 0;
        foreach ($lines as $userId => $own) {
            $count += $this->tell($userId, $type, $key, $url, $title, fn (string $locale): string => $this->list($own, $locale));
        }

        return $count;
    }

    /**
     * @param  Collection<int, int|null>  $managers
     * @param  list<string>  $keys
     * @param  \Closure(string): string  $title
     */
    private function toOffice(Board $board, Collection $managers, array $keys, string $type, string $alertKey, string $url, \Closure $title): int
    {
        $lines = [];
        foreach ($managers as $userId => $branchId) {
            foreach ($keys as $key) {
                if ($branchId === null || $branchId === $board->tracks[$key]->branchId()) {
                    $lines[$userId][] = $board->tracks[$key]->title();
                }
            }
        }

        return $this->toEach($lines, $type, $alertKey, $url, $title);
    }

    /** @param list<string> $lines */
    private function list(array $lines, string $locale): string
    {
        $more = count($lines) - self::NAMED;

        return implode(in_array($locale, ['ur', 'ar'], true) ? '، ' : ', ', array_slice($lines, 0, self::NAMED))
            .($more > 0 ? ' '.__('and :count more', ['count' => $more], $locale) : '');
    }

    /**
     * @param  \Closure(string): string  $title
     * @param  \Closure(string): string  $message
     */
    private function tell(int $userId, string $type, string $key, string $url, \Closure $title, \Closure $message): int
    {
        $user = $this->people[$userId] ??= User::query()->find($userId) ?? new User;
        if (! $user->exists || SyllabusAlert::query()->where('user_id', $userId)->where('alert_key', $key)->exists()) {
            return 0;
        }
        /** @var Tenant $tenant */
        $tenant = $this->context->current();
        $locale = (string) ($user->getAttribute('locale') ?: $tenant->default_locale ?: config('app.locale'));
        $channel = $this->settings->all()['channel'];

        $alert = SyllabusAlert::create([
            'user_id' => $userId, 'type' => $type, 'alert_key' => $key, 'title' => $title($locale), 'message' => mb_substr($message($locale), 0, 500), 'action_url' => $url,
            'channel' => $channel, 'delivery_status' => $channel === null ? null : 'queued',
        ]);
        $user->notify(new SyllabusAlertRaised($alert, __('Open', [], $locale)));
        if ($channel !== null) {
            DeliverSyllabusAlert::dispatch($tenant->id, $alert->id)->afterCommit();
        }

        return 1;
    }

    /** @return Collection<int, int|null> Manager => the branch they are limited to. */
    private function managers(): Collection
    {
        return PlatformDatabase::table('tenant_user')->where('tenant_id', $this->context->current()?->getKey())->whereNull('suspended_at')
            ->whereIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN])->get(['user_id', 'role', 'branch_id'])
            // A branch admin without a branch manages nothing.
            ->mapWithKeys(fn (stdClass $row): array => [(int) $row->user_id => $row->role === Tenant::ROLE_BRANCH_ADMIN ? (int) $row->branch_id : null]);
    }
}
