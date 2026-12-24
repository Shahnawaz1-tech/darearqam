<?php

namespace App\Services\Syllabus;

use App\Models\LessonPlan;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusItem;
use App\Models\TeachingEntry;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Writes down what was taught, and corrects it without losing what stood there. */
class TeachingLog
{
    public function __construct(
        private readonly Coverage $coverage,
        private readonly Tracks $tracks,
        private readonly TeachingRights $rights,
        private readonly SyllabusSettings $settings,
        private readonly SyllabusHistory $history,
        private readonly TenantContext $context,
    ) {}

    /** @param array<string, mixed> $data */
    public function record(User $by, Track $track, array $data): TeachingEntry
    {
        return DB::transaction(function () use ($by, $track, $data): TeachingEntry {
            // One entry at a time for a class, so two people cannot record the same part.
            SyllabusAssignment::query()->whereKey($track->assignment->id)->lockForUpdate()->first();
            $again = empty($data['request_key']) ? null : TeachingEntry::query()->where('request_key', $data['request_key'])->first();
            if ($again !== null) {
                return $again;
            }

            $this->refuseIf(! $track->isOpen(), 'item_id', __('Lessons cannot be recorded for this syllabus now.'));
            $node = $this->coverage->outline($track)->find((int) $data['item_id']);
            if ($node === null || ! $node->isTopic || ! $node->isActive) {
                throw ValidationException::withMessages(['item_id' => __('Choose a topic of the current syllabus.')]);
            }
            $day = TeachingCalendar::day((string) $data['taught_on']);
            $this->checkDay($by, $track, $day);
            $kind = $this->kind($track, (string) $data['kind']);
            $counts = SyllabusCatalog::counts($kind, (bool) $track->assignment->version?->revision_counts);
            $teacherId = $this->teacher($by, $track, $data);
            [$from, $to] = $this->range($track, $node, $data, $kind, null);

            $key = $this->liveKey($track, $node->item->lineage, $kind, $day, $teacherId);
            $this->refuseIf(TeachingEntry::query()->where('live_key', $key)->exists(), 'item_id', __('This topic is already recorded for this day. Correct that entry instead.'));

            $entry = TeachingEntry::create([
                'assignment_id' => $track->assignment->id, 'section_id' => $track->section?->id, 'version_id' => $track->assignment->version_id,
                'item_id' => $node->item->id, 'lineage' => $node->item->lineage, 'teacher_id' => $teacherId, 'recorded_by' => $by->id, 'taught_on' => $day,
                'kind' => $kind, 'counts' => $counts, 'from_quantity' => $from, 'to_quantity' => $to, 'quantity' => round($to - $from, 2),
                ...$this->notes($data), 'request_key' => $data['request_key'] ?? null, 'live_key' => $key,
            ]);
            $this->fulfilPlan($entry, $track, isset($data['plan_id']) ? (int) $data['plan_id'] : null);

            return $entry;
        });
    }

    /** @param array<string, mixed> $data */
    public function correct(User $by, TeachingEntry $entry, Track $track, array $data): void
    {
        $this->mayChange($by, $entry, $track);
        DB::transaction(function () use ($by, $entry, $track, $data): void {
            SyllabusAssignment::query()->whereKey($track->assignment->id)->lockForUpdate()->first();
            $day = TeachingCalendar::day((string) $data['taught_on']);
            $this->checkDay($by, $track, $day);
            $kind = $this->kind($track, (string) $data['kind']);
            [$from, $to] = $this->range($track, $this->nodeOf($entry, $track), $data, $kind, $entry);
            $key = $this->liveKey($track, $entry->lineage, $kind, $day, $entry->teacher_id);
            $this->refuseIf(TeachingEntry::query()->where('live_key', $key)->whereKeyNot($entry->id)->exists(), 'taught_on', __('This topic is already recorded for this day. Correct that entry instead.'));

            $entry->fill([
                'taught_on' => $day, 'kind' => $kind, 'from_quantity' => $from, 'to_quantity' => $to, 'quantity' => round($to - $from, 2),
                // The version it was taught from decides whether revision counts.
                'counts' => SyllabusCatalog::counts($kind, (bool) $entry->item->version->revision_counts),
                ...$this->notes($data), 'live_key' => $key,
            ]);
            [$old, $new] = SyllabusHistory::changes($entry, ['taught_on', 'kind', 'from_quantity', 'to_quantity', 'periods', 'minutes', 'reference', 'quality', 'remarks']);
            $entry->save();
            if ($new !== []) {
                $this->history->record('corrected', $entry, $track->title().' · '.$entry->item->title, $by, $old, $new, (string) $data['reason']);
            }
        });
    }

    /** Takes an entry out of the count. The entry itself stays, with the reason. */
    public function void(User $by, TeachingEntry $entry, Track $track, string $reason): void
    {
        $this->mayChange($by, $entry, $track);
        DB::transaction(function () use ($by, $entry, $track, $reason): void {
            $entry->update(['voided_at' => now(), 'voided_by' => $by->id, 'void_reason' => $reason, 'live_key' => null]);
            LessonPlan::query()->where('entry_id', $entry->id)->update(['status' => 'planned', 'entry_id' => null]);
            $this->history->record('cancelled', $entry, $track->title().' · '.$entry->item->title, $by,
                ['taught_on' => $entry->taught_on->toDateString(), 'kind' => $entry->kind, 'from_quantity' => $entry->from_quantity, 'to_quantity' => $entry->to_quantity], [], $reason);
        });
    }

    /** Managers any time; teachers their own entries while the days for it are not over. */
    public function canChange(User $by, TeachingEntry $entry, Track $track, bool $isManager): bool
    {
        if ($entry->voided_at !== null || $track->assignment->session->closed_at !== null || $track->assignment->session->archived_at !== null) {
            return false;
        }

        return $isManager || (in_array($by->id, [$entry->teacher_id, $entry->recorded_by], true)
            && TeachingCalendar::day($entry->taught_on)->greaterThanOrEqualTo($this->earliest()));
    }

    /** The oldest day a teacher may still write to. */
    public function earliest(): CarbonImmutable
    {
        return TeachingCalendar::day($this->context->today())->subDays($this->settings->all()['backdate_days']);
    }

    /** How far the topic is by all other entries. */
    public function stateWithout(Track $track, OutlineNode $node, ?TeachingEntry $except): TopicState
    {
        $state = new TopicState($node, max(0.01, $node->item->quantity));
        TeachingEntry::query()->valid()->where('assignment_id', $track->assignment->id)->where('section_id', $track->section?->id)
            ->where('lineage', $node->item->lineage)->where('counts', true)->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->orderBy('taught_on')->orderBy('id')->get()
            ->each(fn (TeachingEntry $entry) => $state->add($entry->from_quantity, $entry->to_quantity, $entry->taught_on));

        return $state;
    }

    /** The topic in the outline of today, or as it was when it has since been dropped. */
    public function nodeOf(TeachingEntry $entry, Track $track): OutlineNode
    {
        foreach ($this->coverage->outline($track)->nodes as $node) {
            if ($node->item->lineage === $entry->lineage) {
                return $node;
            }
        }

        return new OutlineNode($entry->item, 0, '', true, true, null, null, []);
    }

    private function mayChange(User $by, TeachingEntry $entry, Track $track): void
    {
        $isManager = $this->tracks->isManager($by);
        abort_unless($isManager || $this->tracks->mayRecord($by, $track), 403);
        $this->refuseIf(! $this->canChange($by, $entry, $track, $isManager), 'message', __('This entry can no longer be changed by you. Ask the office.'));
    }

    private function checkDay(User $by, Track $track, CarbonImmutable $day): void
    {
        $this->refuseIf($day->greaterThan(TeachingCalendar::day($this->context->today())), 'taught_on', __('A lesson cannot be recorded before it is taught.'));
        $session = $track->assignment->session;
        $this->refuseIf(($session->starts_at !== null && $day->lessThan($session->starts_at)) || ($session->ends_at !== null && $day->greaterThan($session->ends_at)),
            'taught_on', __('This day is outside the session :name.', ['name' => $session->name]));
        $this->refuseIf(! $this->tracks->isManager($by) && $day->lessThan($this->earliest()), 'taught_on',
            __('Teachers can record lessons of the last :count days. Ask the office for older ones.', ['count' => $this->settings->all()['backdate_days']]));
    }

    private function kind(Track $track, string $kind): string
    {
        $this->refuseIf(! in_array($kind, SyllabusCatalog::kinds($track->assignment->syllabus->program), true), 'kind', __('This kind of lesson is not part of the program.'));

        return $kind;
    }

    /**
     * A teacher records only for themself. The office names a teacher of the class.
     *
     * @param  array<string, mixed>  $data
     */
    private function teacher(User $by, Track $track, array $data): ?int
    {
        if (! $this->tracks->isManager($by)) {
            return $by->id;
        }
        $teachers = $this->rights->teachers(collect([$track->key() => $track]))[$track->key()];
        if (empty($data['teacher_id'])) {
            return $teachers[0] ?? null;
        }
        $this->refuseIf(! in_array((int) $data['teacher_id'], $teachers, true), 'teacher_id', __('Choose a teacher of this class and subject.'));

        return (int) $data['teacher_id'];
    }

    /**
     * The part of the topic this lesson covered, as "done before" and "done
     * after". Pages, ayat and the like come as numbers; a single lesson as the
     * percentage finished by now.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: float, 1: float}
     */
    private function range(Track $track, OutlineNode $node, array $data, string $kind, ?TeachingEntry $except): array
    {
        $state = $this->stateWithout($track, $node, $except);
        $isNew = in_array($kind, SyllabusCatalog::NEW, true);

        if ($node->item->quantity <= 1.0) {
            $to = round($state->quantity * min(100, max(1, (int) ($data['part'] ?? 100))) / 100, 2);
            $from = $isNew ? $state->nextFrom() : 0.0;
            $this->refuseIf($isNew && $to <= $from + 0.004, 'part', $state->isComplete()
                ? __('This topic is already complete. Record it as revision.')
                : __(':percent% of this topic is already recorded.', ['percent' => Progress::percent($state->share())]));

            return [$from, $to];
        }

        $first = $node->item->first_unit;
        $last = $first + (int) $node->item->quantity - 1;
        foreach (['from', 'to'] as $field) {
            $this->refuseIf(! isset($data[$field]), $field, __('Enter where the lesson began and ended.'));
            $this->refuseIf((int) $data[$field] < $first || (int) $data[$field] > $last, $field, __('This topic runs from :first to :last.', ['first' => $first, 'last' => $last]));
        }
        $this->refuseIf((int) $data['to'] < (int) $data['from'], 'to', __('The end cannot be before the beginning.'));
        $from = (float) ((int) $data['from'] - $first);
        $to = (float) ((int) $data['to'] - $first + 1);
        $this->refuseIf($isNew && $state->overlaps($from, $to), 'from', $state->isComplete()
            ? __('This topic is already complete. Record it as revision.')
            : __('Part of this was already recorded: :parts.', ['parts' => implode(', ', array_map(fn (array $part): string => ($first + (int) $part[0]).'–'.($first + (int) $part[1] - 1), $state->parts))]));

        return [$from, $to];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function notes(array $data): array
    {
        return [
            'periods' => $data['periods'] ?? null, 'minutes' => $data['minutes'] ?? null, 'reference' => $data['reference'] ?? null,
            'quality' => $data['quality'] ?? null, 'remarks' => $data['remarks'] ?? null,
        ];
    }

    private function liveKey(Track $track, string $lineage, string $kind, CarbonImmutable $day, ?int $teacherId): string
    {
        return implode('|', [$track->key(), $lineage, $kind, $day->toDateString(), $teacherId ?? 0]);
    }

    /** The plan it was opened from, or one for the same topic and day. */
    private function fulfilPlan(TeachingEntry $entry, Track $track, ?int $planId): void
    {
        $plan = LessonPlan::query()->where('assignment_id', $track->assignment->id)->where('section_id', $track->section?->id)
            ->where('lineage', $entry->lineage)->where('status', 'planned')
            ->when($planId !== null, fn ($query) => $query->whereKey($planId), fn ($query) => $query->whereDate('planned_on', $entry->taught_on->toDateString()))
            ->first();
        $plan?->update(['status' => 'taught', 'entry_id' => $entry->id]);
    }

    /** @param string|array<string>|null $message */
    private function refuseIf(bool $refused, string $field, string|array|null $message): void
    {
        if ($refused) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** Whether an item belongs to what the track is taught now. */
    public function topic(Track $track, int $itemId): ?SyllabusItem
    {
        $node = $this->coverage->outline($track)->find($itemId);

        return $node !== null && $node->isTopic && $node->isActive ? $node->item : null;
    }
}
