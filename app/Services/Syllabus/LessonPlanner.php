<?php

namespace App\Services\Syllabus;

use App\Models\LessonPlan;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Plans lessons for coming days. A plan never counts as teaching. */
class LessonPlanner
{
    public function __construct(
        private readonly Coverage $coverage,
        private readonly TeachingLog $log,
        private readonly TeachingRights $rights,
        private readonly SyllabusHistory $history,
        private readonly TenantContext $context,
    ) {}

    /** @param array<string, mixed> $data */
    public function plan(User $by, Track $track, array $data): LessonPlan
    {
        $this->refuseIf(! $track->isOpen(), 'item_id', __('Lessons cannot be planned for this syllabus now.'));
        $item = $this->log->topic($track, (int) $data['item_id']) ?? throw ValidationException::withMessages(['item_id' => __('Choose a topic of the current syllabus.')]);
        $day = $this->day($track, (string) $data['planned_on']);

        return DB::transaction(function () use ($by, $track, $data, $item, $day): LessonPlan {
            $plan = LessonPlan::create([
                'assignment_id' => $track->assignment->id, 'section_id' => $track->section?->id, 'item_id' => $item->id, 'lineage' => $item->lineage,
                'teacher_id' => $this->teacher($track, $data['teacher_id'] ?? null), 'planned_on' => $day, 'quantity' => $data['quantity'] ?? null,
                'periods' => $data['periods'] ?? null, 'note' => $data['note'] ?? null, 'status' => 'planned', 'created_by' => $by->id,
                'live_key' => $this->freeKey($track, $item->lineage, $day),
            ]);
            $this->history->record('planned', $plan, $track->title().' · '.$item->title, $by, new: ['planned_on' => $day->toDateString()]);

            return $plan;
        });
    }

    /** Another day for a lesson that is still to come or was not held. */
    public function move(User $by, LessonPlan $plan, Track $track, string $to): void
    {
        $this->refuseIf($plan->status === 'taught', 'planned_on', __('This lesson has been taught.'));
        $day = $this->day($track, $to);
        DB::transaction(function () use ($by, $plan, $track, $day): void {
            $old = $plan->planned_on->toDateString();
            if ($old === $day->toDateString() && $plan->status === 'planned') {
                return;
            }
            $plan->update([
                'planned_on' => $day, 'first_planned_on' => $plan->first_planned_on ?? $old, 'status' => 'planned', 'missed_reason' => null, 'missed_note' => null,
                'live_key' => $this->freeKey($track, $plan->lineage, $day, $plan),
            ]);
            $this->history->record('moved', $plan, $track->title().' · '.$plan->item->title, $by, ['planned_on' => $old], ['planned_on' => $day->toDateString()]);
        });
    }

    /** The lesson did not take place. */
    public function missed(User $by, LessonPlan $plan, Track $track, string $reason, ?string $note, ?string $moveTo): void
    {
        $this->refuseIf($plan->status !== 'planned', 'reason', __('Only a planned lesson can be marked as not held.'));
        $this->refuseIf($plan->planned_on->greaterThan(TeachingCalendar::day($this->context->today())), 'reason', __('This day has not come yet. Move or remove the lesson instead.'));
        DB::transaction(function () use ($by, $plan, $track, $reason, $note, $moveTo): void {
            $plan->update(['status' => 'missed', 'missed_reason' => $reason, 'missed_note' => $note, 'live_key' => null]);
            $this->history->record('missed', $plan, $track->title().' · '.$plan->item->title, $by, new: ['reason' => $reason, 'planned_on' => $plan->planned_on->toDateString()], reason: $note);
            if ($moveTo !== null) {
                // The missed day stays in the record; the lesson gets a plan of its own.
                $next = $this->plan($by, $track, [...$plan->only(['item_id', 'teacher_id', 'quantity', 'periods', 'note']), 'planned_on' => $moveTo]);
                $next->update(['first_planned_on' => $plan->first_planned_on ?? $plan->planned_on]);
            }
        });
    }

    public function remove(User $by, LessonPlan $plan, Track $track): void
    {
        $this->refuseIf($plan->status === 'taught', 'message', __('This lesson has been taught.'));
        DB::transaction(function () use ($by, $plan, $track): void {
            $this->history->record('removed', $plan, $track->title().' · '.$plan->item->title, $by, ['planned_on' => $plan->planned_on->toDateString()]);
            $plan->delete();
        });
    }

    /**
     * Plans the next topics in order on the teaching days of a week that have
     * no lesson yet, as many as their periods allow. Returns how many.
     */
    public function fill(User $by, Track $track, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $this->refuseIf(! $track->isOpen(), 'message', __('Lessons cannot be planned for this syllabus now.'));
        $today = TeachingCalendar::day($this->context->today());
        $from = TeachingCalendar::day($from)->max($today);

        return DB::transaction(function () use ($by, $track, $from, $to): int {
            $plans = LessonPlan::query()->where('assignment_id', $track->assignment->id)->where('section_id', $track->section?->id)->where('status', 'planned')->get();
            $busy = $plans->map(fn (LessonPlan $plan): string => $plan->planned_on->toDateString())->flip();
            $ahead = $plans->groupBy('lineage')->map(fn ($own): int => (int) $own->sum(fn (LessonPlan $plan): int => max(1, (int) $plan->periods)));

            // How many periods each open topic still needs, less what is already planned.
            $queue = [];
            foreach ($this->coverage->one($track)->topics as $topic) {
                $needs = $topic->isComplete() ? 0 : max(1, (int) ceil(($topic->node->item->periods ?? 1) * (1 - $topic->share()))) - (int) $ahead->get($topic->node->item->lineage, 0);
                if ($needs > 0) {
                    $queue[] = ['item' => $topic->node->item, 'needs' => $needs];
                }
            }

            $made = 0;
            foreach ($this->coverage->calendar->days($track, $from, $to) as $day) {
                $free = $busy->has($day->toDateString()) ? 0 : $this->coverage->calendar->periodsOn($track, $day);
                while ($free > 0 && $queue !== []) {
                    $periods = min($free, $queue[0]['needs']);
                    $this->plan($by, $track, ['item_id' => $queue[0]['item']->id, 'planned_on' => $day->toDateString(), 'periods' => $periods]);
                    $made++;
                    $free -= $periods;
                    $queue[0]['needs'] -= $periods;
                    if ($queue[0]['needs'] <= 0) {
                        array_shift($queue);
                    }
                }
            }

            return $made;
        });
    }

    private function day(Track $track, string $date): CarbonImmutable
    {
        $day = TeachingCalendar::day($date);
        $this->refuseIf($day->lessThan(TeachingCalendar::day($this->context->today())), 'planned_on', __('Choose today or a later day.'));
        $ends = $track->assignment->session->ends_at;
        $this->refuseIf($ends !== null && $day->greaterThan($ends), 'planned_on', __('This day is outside the session :name.', ['name' => $track->assignment->session->name]));
        $holiday = $this->coverage->calendar->holiday($track->branchId(), $day);
        $this->refuseIf($holiday !== null, 'planned_on', __('There is no teaching on this day: :holiday.', ['holiday' => $holiday]));

        return $day;
    }

    private function teacher(Track $track, mixed $teacherId): ?int
    {
        $teachers = $this->rights->teachers(collect([$track->key() => $track]))[$track->key()];
        if (empty($teacherId)) {
            return $teachers[0] ?? null;
        }
        $this->refuseIf(! in_array((int) $teacherId, $teachers, true), 'teacher_id', __('Choose a teacher of this class and subject.'));

        return (int) $teacherId;
    }

    private function freeKey(Track $track, string $lineage, CarbonImmutable $day, ?LessonPlan $except = null): string
    {
        $key = implode('|', [$track->key(), $lineage, $day->toDateString()]);
        $this->refuseIf(LessonPlan::query()->where('live_key', $key)->when($except, fn ($query) => $query->whereKeyNot($except->id))->exists(),
            'planned_on', __('This topic is already planned for this day.'));

        return $key;
    }

    /** @param string|array<string>|null $message */
    private function refuseIf(bool $refused, string $field, string|array|null $message): void
    {
        if ($refused) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
