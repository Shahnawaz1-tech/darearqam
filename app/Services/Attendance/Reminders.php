<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\AttendanceSubmission;
use App\Models\MadrasaClass;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Asks teachers for the registers that are due, asks again for those that stay
 * out, and tells the office which ones are missing. Each register has one row
 * that remembers this, so nobody is asked twice for the same thing.
 *
 * @phpstan-import-type DaySession from AttendanceSettings
 * @phpstan-import-type Place from Submissions
 */
class Reminders
{
    /** The register of a class is complete with everybody marked, also where nobody hands it in. */
    private const OPEN = ['none', 'partial'];

    public function __construct(
        private readonly AttendanceSettings $settings,
        private readonly SessionClock $clock,
        private readonly Submissions $submissions,
        private readonly ResponsibleTeachers $teachers,
        private readonly AttendanceNews $news,
    ) {}

    /** What the clock asks for now. */
    public function run(Tenant $tenant): void
    {
        $rules = $this->settings->all();
        $date = $this->clock->today();
        $now = $this->clock->now()->format('H:i');
        foreach ($this->settings->sessions() as $session) {
            $at = $this->clock->remindAt($session);
            if ($at === null || $now < $at) {
                continue;
            }
            $open = $this->open($date, $session['key']);
            if ($rules['remind_teachers']) {
                $this->remind($tenant, $open->filter(fn (array $one): bool => $one['request']->reminders < $rules['remind_times']
                    && ($one['request']->last_reminded_at === null || $one['request']->last_reminded_at->lte(now()->subMinutes($rules['remind_every'])))), $date, $session['key']);
            }
            if ($this->clock->isMissing($date, $session['key'])) {
                $this->overdue($tenant, $open, $date, $session['key'], $rules['tell_missing']);
            }
        }
    }

    /**
     * The office asks by hand. Who was asked a moment ago is left alone.
     *
     * @param  Collection<int, MadrasaClass>  $classes  The classes this person may see.
     * @return int How many teachers were asked.
     */
    public function now(Tenant $tenant, Collection $classes, string $session): int
    {
        $date = $this->clock->today();

        return $this->remind($tenant, $this->open($date, $session, $classes)
            ->filter(fn (array $one): bool => $one['request']->last_reminded_at?->gt(now()->subMinutes(5)) !== true), $date, $session);
    }

    /** A register came in: the teacher gets a confirmation and the office hears of it. */
    public function submitted(Tenant $tenant, AttendanceSubmission $submission, User $by): void
    {
        $date = $submission->date->toDateString();
        AttendanceRequest::query()->whereDate('date', $date)->where('class_id', $submission->class_id)->where('session', $submission->session)
            ->when($submission->section_key > 0, fn ($query) => $query->where('section_key', $submission->section_key))
            ->whereNull('finished_at')->update(['status' => AttendanceRequest::SUBMITTED, 'finished_at' => now()]);

        $class = MadrasaClass::query()->with(['sections' => fn ($query) => $query->whereKey($submission->section_key)])->find($submission->class_id);
        if ($class === null) {
            return;
        }
        $place = trim($class->name.' '.($class->sections->first()->name ?? ''));
        $query = http_build_query(array_filter(['class_id' => $class->id, 'section_id' => $submission->section_key ?: null, 'date' => $date, 'session' => $submission->session]));
        $words = fn (string $locale): array => [
            'place' => $place, 'session' => $this->settings->name($submission->session, $locale), 'date' => AttendanceNews::day($date, $locale),
            'marked' => $submission->marked, 'students' => $submission->students, 'name' => $by->name,
        ];
        $office = $this->news->office($tenant, $class->branch_id);
        if (! $office->contains($by)) {
            $this->news->tell($tenant, [$by], 'attendance', fn (string $locale): array => [
                'title' => (string) __('Attendance handed in', [], $locale),
                'text' => (string) __(':place, :session, :date: :marked of :students students are marked.', $words($locale), $locale),
                'url' => "/teacher/attendance?{$query}",
            ]);
        }
        if ($this->settings->all()['tell_submitted']) {
            $absent = Days::between(Attendance::query(), 'date', $date, $date)->where('class_id', $class->id)->where('session', $submission->session)->where('status', 'absent')
                ->when($submission->section_key > 0, fn ($query) => $query->where('section_id', $submission->section_key))->with('student:id,name,tenant_id')->get()
                ->map(fn (Attendance $record): string => (string) $record->student?->name)->filter()->sort()->values();
            $this->news->tell($tenant, $office->reject(fn (User $person): bool => $person->is($by)), 'attendance', fn (string $locale): array => [
                'title' => (string) __('Attendance of :place is in', $words($locale), $locale),
                'text' => __(':name handed in :session, :date: :marked of :students students are marked.', $words($locale), $locale)
                    .($absent->isEmpty() ? '' : ' '.__('Absent: :names', ['names' => self::few(array_values($absent->all()), $locale)], $locale)),
                'url' => "/admin/attendance?{$query}",
            ]);
        }
    }

    /**
     * The registers of a session that are not in, each with its row. Rows of
     * registers that came in are closed on the way.
     *
     * @param  Collection<int, MadrasaClass>|null  $classes
     * @return Collection<int, array{place: Place, branch: int|null, request: AttendanceRequest}>
     */
    private function open(string $date, string $session, ?Collection $classes = null): Collection
    {
        $offDays = [];
        $classes = ($classes ?? MadrasaClass::query()->active()->orderBy('sort_order')->orderBy('name')->get()->toBase())
            ->filter(function (MadrasaClass $class) use (&$offDays, $date): bool {
                $offDays[(int) $class->branch_id] ??= [$this->clock->dayOff($date, $class->branch_id)];

                return $offDays[(int) $class->branch_id][0] === null;
            })->values();
        $branches = $classes->pluck('branch_id', 'id');
        $requests = AttendanceRequest::query()->whereDate('date', $date)->where('session', $session)->whereIn('class_id', $branches->keys())->get()
            ->keyBy(fn (AttendanceRequest $request): string => $request->class_id.':'.$request->section_key);

        $open = collect();
        foreach ($this->submissions->board($classes, $date, $session) as $place) {
            $request = $requests->get($place['class_id'].':'.(int) $place['section_id']);
            if (! in_array($place['state'], self::OPEN, true)) {
                if ($request !== null && $request->finished_at === null) {
                    $request->update(['status' => AttendanceRequest::SUBMITTED, 'finished_at' => now()]);
                }

                continue;
            }
            $request ??= AttendanceRequest::query()->createOrFirst([
                'class_id' => $place['class_id'], 'section_key' => (int) $place['section_id'], 'date' => $date, 'session' => $session,
            ]);
            if ($request->finished_at !== null) {
                // It was complete and is not any more, for example after a new student came.
                $request->update(['status' => $request->overdue_at === null ? AttendanceRequest::PENDING : AttendanceRequest::OVERDUE, 'finished_at' => null]);
            }
            $open->push(['place' => $place, 'branch' => $branches->get($place['class_id']), 'request' => $request]);
        }

        return $open;
    }

    /** @param Collection<int, array{place: Place, branch: int|null, request: AttendanceRequest}> $due */
    private function remind(Tenant $tenant, Collection $due, string $date, string $session): int
    {
        if ($due->isEmpty()) {
            return 0;
        }
        $teachers = $this->teachers->of($tenant, array_values($due->map(fn (array $one): array => ['class_id' => $one['place']['class_id'], 'section_id' => $one['place']['section_id']])->all()));
        $tasks = [];
        foreach ($due as $one) {
            $responsible = $teachers[$one['place']['class_id'].':'.(int) $one['place']['section_id']];
            $request = $one['request'];
            // Two servers at the same moment: only one of them finds the old number.
            $mine = $responsible->isNotEmpty() && AttendanceRequest::query()->whereKey($request->id)->where('reminders', $request->reminders)->whereNull('finished_at')->update([
                'reminders' => $request->reminders + 1, 'last_reminded_at' => now(), 'teacher_ids' => json_encode($responsible->modelKeys()),
            ]) === 1;
            foreach ($mine ? $responsible : [] as $teacher) {
                $tasks[$teacher->id]['person'] = $teacher;
                $tasks[$teacher->id]['places'][] = $one['place'];
            }
        }

        foreach ($tasks as ['person' => $teacher, 'places' => $places]) {
            $only = count($places) === 1 ? $places[0] : null;
            $query = http_build_query(array_filter(['class_id' => $only['class_id'] ?? null, 'section_id' => $only['section_id'] ?? null, 'date' => $date, 'session' => $session]));
            $this->news->tell($tenant, [$teacher], 'reminder', fn (string $locale, User $person): array => [
                'title' => (string) __('Please take the attendance', [], $locale),
                'text' => (string) __(':session, :date: the attendance of :places is not in yet.', [
                    'session' => $this->settings->name($session, $locale), 'date' => AttendanceNews::day($date, $locale), 'places' => self::names($places, $locale),
                ], $locale),
                'url' => AttendanceNews::area($person).'/attendance?'.$query,
                'action' => (string) __('Take attendance', [], $locale),
            ]);
        }

        return count($tasks);
    }

    /** @param Collection<int, array{place: Place, branch: int|null, request: AttendanceRequest}> $open */
    private function overdue(Tenant $tenant, Collection $open, string $date, string $session, bool $tell): void
    {
        $new = $open->filter(fn (array $one): bool => $one['request']->overdue_at === null && AttendanceRequest::query()->whereKey($one['request']->id)
            ->whereNull('overdue_at')->update(['status' => AttendanceRequest::OVERDUE, 'overdue_at' => now()]) === 1)->values();
        if (! $tell || $new->isEmpty()) {
            return;
        }

        $words = fn (Collection $missing): \Closure => fn (string $locale): array => [
            'title' => (string) trans_choice(':count register is missing|:count registers are missing', $missing->count(), ['count' => $missing->count()], $locale),
            'text' => (string) __(':session, :date: nobody handed in the attendance of :places.', [
                'session' => $this->settings->name($session, $locale), 'date' => AttendanceNews::day($date, $locale), 'places' => self::names($missing->pluck('place')->all(), $locale),
            ], $locale),
            'url' => '/admin/attendance?'.http_build_query(['date' => $date, 'session' => $session]),
        ];
        // One message for all of them. A branch admin hears only of the own branch.
        $this->news->tell($tenant, $office = $this->news->office($tenant, null), 'reminder', $words($new));
        foreach ($new->whereNotNull('branch')->groupBy('branch') as $branch => $missing) {
            $this->news->tell($tenant, $this->news->office($tenant, (int) $branch)->diff($office), 'reminder', $words($missing));
        }
    }

    /** @param array<int, array<string, mixed>> $places */
    private static function names(array $places, string $locale): string
    {
        return self::few(array_map(fn (array $place): string => trim($place['class'].' '.$place['section']), array_values($places)), $locale);
    }

    /** @param list<string> $names */
    private static function few(array $names, string $locale): string
    {
        $more = count($names) - 6;

        return implode(', ', array_slice($names, 0, 6)).($more > 0 ? ' '.__('and :count more', ['count' => $more], $locale) : '');
    }
}
