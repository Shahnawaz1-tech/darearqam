<?php

namespace App\Services\Syllabus;

use App\Models\LessonPlan;
use App\Models\MadrasaClass;
use App\Models\StudentSection;
use App\Models\Syllabus;
use App\Models\SyllabusAssignment;
use App\Models\SyllabusItem;
use App\Models\SyllabusVersion;
use App\Models\TeachingEntry;
use App\Models\User;
use App\Services\Academics\AcademicOptions;
use App\Support\ClassAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes syllabi. Only a draft version can be rebuilt; a published one is
 * replaced by a new version, so what was taught from it stays readable.
 */
class SyllabusBuilder
{
    private const CONTENT = ['parent_id', 'lineage', 'title', 'description', 'objectives', 'position', 'measure', 'unit_label', 'quantity', 'first_unit', 'periods', 'is_active'];

    public function __construct(
        private readonly SyllabusHistory $history,
        private readonly ClassAccess $classes,
        private readonly AcademicOptions $options,
        private readonly TeachingCalendar $calendar,
        private readonly TenantContext $context,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, ?Syllabus $source, bool $withStarter, User $by): Syllabus
    {
        return DB::transaction(function () use ($data, $source, $withStarter, $by): Syllabus {
            $syllabus = Syllabus::create([...$this->details($data), 'is_template' => (bool) ($data['is_template'] ?? false), 'status' => 'draft', 'created_by' => $by->id]);
            $version = SyllabusVersion::create([...$this->period($data), 'syllabus_id' => $syllabus->id, 'number' => 1, 'status' => 'draft', 'created_by' => $by->id]);

            if ($source !== null) {
                $from = $source->versions()->where('status', 'published')->first() ?? $source->versions()->first();
                if ($from !== null) {
                    $this->copyItems($from, $version, sameTopics: false, withDates: false);
                }
            } elseif ($withStarter) {
                $this->plant($version, null, SyllabusCatalog::starter($syllabus->program));
            }
            $this->history->record('created', $syllabus, $syllabus->title, $by);

            return $syllabus;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Syllabus $syllabus, array $data, User $by): void
    {
        DB::transaction(function () use ($syllabus, $data, $by): void {
            // Its classes belong to this session, so it cannot change under them.
            if ($syllabus->assignments()->exists()) {
                unset($data['academic_session_id'], $data['branch_id']);
            }
            $syllabus->fill(array_intersect_key($this->details($data), $data));
            [$old, $new] = SyllabusHistory::changes($syllabus, ['title', 'description', 'academic_session_id', 'department_id', 'branch_id', 'program', 'program_id']);
            $syllabus->save();

            $version = $this->newest($syllabus);
            $version->fill($this->period($data));
            // A published version keeps its rule about revision: it already decided what counted.
            if (! $version->isDraft()) {
                $version->revision_counts = (bool) $version->getOriginal('revision_counts');
            }
            [$oldPeriod, $newPeriod] = SyllabusHistory::changes($version, ['starts_on', 'target_on', 'revision_counts']);
            $version->save();
            if ([...$new, ...$newPeriod] !== []) {
                $this->history->record('updated', $syllabus, $syllabus->title, $by, [...$old, ...$oldPeriod], [...$new, ...$newPeriod]);
            }
        });
    }

    public function newest(Syllabus $syllabus): SyllabusVersion
    {
        return $syllabus->versions()->firstOrFail();
    }

    /* ---------------------------------------------------------- the outline */

    /** @param array<string, mixed> $data */
    public function addItem(SyllabusVersion $version, array $data, User $by): SyllabusItem
    {
        $this->mustBeDraft($version);

        return DB::transaction(function () use ($version, $data, $by): SyllabusItem {
            $parent = $this->parent($version, $data['parent_id'] ?? null);
            $item = SyllabusItem::create([
                ...$this->itemFields($data), 'version_id' => $version->id, 'parent_id' => $parent?->id, 'lineage' => (string) Str::uuid(),
                'position' => $this->nextPosition($version, $parent?->id),
            ]);
            $this->checkPrerequisite($item);
            $this->history->record('created', $item, $item->title, $by);

            return $item;
        });
    }

    /**
     * Numbered topics in one go: "Para 1" to "Para 30", "Chapter 1" to "Chapter 12".
     *
     * @param  array<string, mixed>  $data
     */
    public function addMany(SyllabusVersion $version, array $data, User $by): int
    {
        $this->mustBeDraft($version);

        return DB::transaction(function () use ($version, $data, $by): int {
            $parent = $this->parent($version, $data['parent_id'] ?? null);
            $position = $this->nextPosition($version, $parent?->id);
            $first = (int) $data['first_number'];
            $unit = (int) ($data['first_unit'] ?? 1);
            $item = null;
            for ($i = 0; $i < (int) $data['count']; $i++) {
                $item = SyllabusItem::create([
                    'version_id' => $version->id, 'parent_id' => $parent?->id, 'lineage' => (string) Str::uuid(),
                    'title' => mb_substr(trim($data['title'].' '.($first + $i)), 0, 200), 'position' => $position + $i,
                    'measure' => $data['measure'], 'unit_label' => $data['measure'] === 'custom' ? ($data['unit_label'] ?? null) : null,
                    'quantity' => $data['quantity'], 'periods' => $data['periods'] ?? null,
                    // Pages run on from one topic to the next: 1–20, 21–40 …
                    'first_unit' => ($data['running'] ?? false) ? $unit + $i * (int) $data['quantity'] : 1,
                ]);
            }
            if ($item !== null) {
                $this->history->record('created_many', $item, (string) $data['title'], $by, new: ['count' => (int) $data['count']]);
            }

            return (int) $data['count'];
        });
    }

    /** @param array<string, mixed> $data */
    public function updateItem(SyllabusItem $item, array $data, User $by): void
    {
        DB::transaction(function () use ($item, $data, $by): void {
            $fields = $this->itemFields($data);
            if (! $item->version->isDraft()) {
                // The targets of a published syllabus can move; what it consists of cannot.
                $fields = array_intersect_key($fields, array_flip(['planned_from', 'planned_to', 'periods', 'description', 'objectives']));
            } elseif (array_key_exists('parent_id', $data) && (int) $data['parent_id'] !== (int) $item->parent_id) {
                $parent = $this->parent($item->version, $data['parent_id'], $item);
                $fields += ['parent_id' => $parent?->id, 'position' => $this->nextPosition($item->version, $parent?->id)];
            }
            $item->fill($fields);
            $this->checkPrerequisite($item);
            [$old, $new] = SyllabusHistory::changes($item, array_keys($fields));
            $item->save();
            if ($new !== []) {
                $this->history->record($item->version->isDraft() ? 'updated' : 'targets_moved', $item, $item->title, $by, $old, $new);
            }
        });
    }

    /** One place up or down among the topics beside it. */
    public function moveItem(SyllabusItem $item, bool $up): void
    {
        $this->mustBeDraft($item->version);
        DB::transaction(function () use ($item, $up): void {
            $ids = $this->beside($item->version, $item->parent_id)->pluck('id')->all();
            $at = (int) array_search($item->id, $ids, true);
            $to = $at + ($up ? -1 : 1);
            if (isset($ids[$to])) {
                [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            }
            foreach ($ids as $position => $id) {
                SyllabusItem::query()->whereKey($id)->update(['position' => $position + 1]);
            }
        });
    }

    public function toggleItem(SyllabusItem $item, User $by): void
    {
        $this->mustBeDraft($item->version);
        DB::transaction(function () use ($item, $by): void {
            $item->update(['is_active' => ! $item->is_active]);
            $this->history->record($item->is_active ? 'restored' : 'archived', $item, $item->title, $by);
        });
    }

    public function deleteItem(SyllabusItem $item, User $by): void
    {
        $this->mustBeDraft($item->version);
        DB::transaction(function () use ($item, $by): void {
            $all = SyllabusItem::query()->where('version_id', $item->version_id)->get(['id', 'parent_id', 'lineage'])->groupBy(fn (SyllabusItem $row): int => (int) $row->parent_id);
            $below = function (int $id) use (&$below, $all): array {
                return $all->get($id, collect())->flatMap(fn (SyllabusItem $child): array => [$child->lineage, ...$below($child->id)])->all();
            };
            $this->refuseIf(TeachingEntry::query()->whereIn('lineage', [$item->lineage, ...$below($item->id)])->exists(),
                __('Lessons have been taught from this topic, so it cannot be deleted. Take it out of use instead.'));
            $this->history->record('deleted', $item, $item->title, $by);
            $item->delete();
        });
    }

    /** Spreads the topics over the teaching days between the first day and the target. */
    public function spreadDates(SyllabusVersion $version, User $by): void
    {
        $this->refuseIf($version->starts_on === null || $version->target_on === null, __('Set the first day and the target date of the syllabus first.'));
        /** @var CarbonImmutable $start */
        $start = $version->starts_on;
        /** @var CarbonImmutable $target */
        $target = $version->target_on;
        $topics = (new Outline($version->items()->get()))->topics();
        $days = $this->calendar->workingDays($version->syllabus->branch_id, $start, $target);
        $this->refuseIf($topics === [] || $days === [], __('There is nothing to spread: add topics, and choose dates with teaching days between them.'));

        $periods = array_filter($topics, fn (OutlineNode $node): bool => $node->item->periods === null) === [];
        $units = count(array_unique(array_map(fn (OutlineNode $node): string => $node->item->measure.'|'.$node->item->unit_label, $topics)));
        $weigh = fn (OutlineNode $node): float => $periods ? (float) max(1, (int) $node->item->periods) : ($units === 1 ? $node->item->quantity : 1.0);
        $total = array_sum(array_map($weigh, $topics));

        DB::transaction(function () use ($version, $by, $topics, $days, $weigh, $total): void {
            $before = 0.0;
            foreach ($topics as $node) {
                $first = (int) min(count($days) - 1, floor(round($before / $total * count($days), 6)));
                $before += $weigh($node);
                $last = (int) max($first, min(count($days) - 1, ceil(round($before / $total * count($days), 6)) - 1));
                $node->item->update(['planned_from' => $days[$first], 'planned_to' => $days[$last]]);
            }
            $this->history->record('dates_spread', $version, $version->syllabus->title, $by);
        });
    }

    /* ---------------------------------------------------------- versions */

    public function publish(SyllabusVersion $version, User $by): void
    {
        $this->mustBeDraft($version);
        DB::transaction(function () use ($version, $by): void {
            $syllabus = Syllabus::query()->lockForUpdate()->findOrFail($version->syllabus_id);
            $this->refuseIf($syllabus->is_template, __('A template is not taught from. Make a syllabus from it first.'));
            $items = $version->items()->get();
            $this->refuseIf((new Outline($items))->topics() === [], __('Add at least one topic before publishing.'));

            $syllabus->versions()->where('status', 'published')->update(['status' => 'superseded']);
            $version->update(['status' => 'published', 'published_by' => $by->id, 'published_at' => now()]);
            $syllabus->update(['status' => 'published', 'archived_at' => null]);
            $syllabus->assignments()->where('status', 'active')->update(['version_id' => $version->id]);
            $this->movePlans($syllabus, $items);
            $this->history->record('published', $version, $syllabus->title, $by, new: ['version' => $version->number]);
        });
    }

    /** A new draft with the same topics, to change without touching what is being taught. */
    public function revise(Syllabus $syllabus, ?string $note, User $by): SyllabusVersion
    {
        return DB::transaction(function () use ($syllabus, $note, $by): SyllabusVersion {
            Syllabus::query()->lockForUpdate()->findOrFail($syllabus->id);
            $newest = $this->newest($syllabus);
            $this->refuseIf($newest->isDraft(), __('This syllabus already has a draft. Finish or discard it first.'));
            $draft = SyllabusVersion::create([
                'syllabus_id' => $syllabus->id, 'number' => $newest->number + 1, 'status' => 'draft', 'change_note' => $note, 'created_by' => $by->id,
                'starts_on' => $newest->starts_on, 'target_on' => $newest->target_on, 'revision_counts' => $newest->revision_counts,
            ]);
            $this->copyItems($newest, $draft, sameTopics: true, withDates: true);
            $this->history->record('revised', $draft, $syllabus->title, $by, new: ['version' => $draft->number], reason: $note);

            return $draft;
        });
    }

    /** Throws the draft of a revision away. The published version goes on as before. */
    public function discard(SyllabusVersion $version, User $by): void
    {
        $this->mustBeDraft($version);
        $this->refuseIf($version->number === 1, __('This is the first version. Delete the syllabus instead.'));
        DB::transaction(function () use ($version, $by): void {
            $this->history->record('discarded', $version, $version->syllabus->title, $by, old: ['version' => $version->number]);
            $version->delete();
        });
    }

    /**
     * What a draft changes against the version being taught.
     *
     * @return array{added: list<string>, removed: list<string>, changed: list<string>}
     */
    public function difference(SyllabusVersion $draft, SyllabusVersion $before): array
    {
        $topics = fn (SyllabusVersion $version): Collection => collect((new Outline($version->items()->get()))->topics())->keyBy(fn (OutlineNode $node): string => $node->item->lineage);
        $new = $topics($draft);
        $old = $topics($before);
        $title = fn (OutlineNode $node): string => $node->item->title;

        return [
            'added' => array_values($new->diffKeys($old)->map($title)->all()),
            'removed' => array_values($old->diffKeys($new)->map($title)->all()),
            'changed' => array_values($new->intersectByKeys($old)->filter(function (OutlineNode $node, string $lineage) use ($old): bool {
                $was = $old->get($lineage)?->item;

                return $was !== null && ([$was->title, $was->quantity, $was->measure, $was->first_unit] !== [$node->item->title, $node->item->quantity, $node->item->measure, $node->item->first_unit]);
            })->map($title)->all()),
        ];
    }

    /* ---------------------------------------------------------- archive, delete */

    public function archive(Syllabus $syllabus, User $by): void
    {
        $this->refuseIf($syllabus->assignments()->where('status', 'active')->exists(), __('Classes still follow this syllabus. End it for them first.'));
        DB::transaction(function () use ($syllabus, $by): void {
            $syllabus->update(['status' => 'archived', 'archived_at' => now()]);
            $this->history->record('archived', $syllabus, $syllabus->title, $by);
        });
    }

    public function restore(Syllabus $syllabus, User $by): void
    {
        DB::transaction(function () use ($syllabus, $by): void {
            $syllabus->update(['status' => $syllabus->versions()->where('status', 'published')->exists() ? 'published' : 'draft', 'archived_at' => null]);
            $this->history->record('restored', $syllabus, $syllabus->title, $by);
        });
    }

    public function delete(Syllabus $syllabus, User $by): void
    {
        $this->refuseIf(TeachingEntry::query()->whereIn('assignment_id', $syllabus->assignments()->select('id'))->exists(),
            __('Lessons have been taught from this syllabus, so it cannot be deleted. Archive it instead.'));
        DB::transaction(function () use ($syllabus, $by): void {
            $this->history->record('deleted', $syllabus, $syllabus->title, $by);
            $syllabus->delete();
        });
    }

    /* ---------------------------------------------------------- classes */

    /** @param array<string, mixed> $data */
    public function assign(Syllabus $syllabus, array $data, User $by): SyllabusAssignment
    {
        $this->refuseIf($syllabus->is_template, __('A template is not taught from. Make a syllabus from it first.'), 'class_id');
        $this->refuseIf($syllabus->status === 'archived', __('This syllabus is archived. Restore it first.'), 'class_id');

        return DB::transaction(function () use ($syllabus, $data, $by): SyllabusAssignment {
            $class = $this->classFor($syllabus, (int) $data['class_id'], $by);
            $subjectId = (int) $data['subject_id'];
            $this->refuseIf(! $this->classes->subjects($class->id)->whereKey($subjectId)->exists(), __('This subject is not taught in the chosen class.'), 'subject_id');
            $sectionId = empty($data['section_id']) ? null : (int) $data['section_id'];
            $this->refuseIf($sectionId !== null && ! $this->classes->sections($class->id)->whereKey($sectionId)->exists(), __('This section is not in the chosen class.'), 'section_id');
            $bySection = $sectionId === null && ($data['by_section'] ?? false);
            $this->refuseIf($sectionId !== null && ! $this->classes->subjects($class->id, $sectionId)->whereKey($subjectId)->exists(), __('The chosen section does not learn this subject.'), 'section_id');
            $this->refuseIf($bySection && ! $this->classes->sections($class->id)->exists(), __('This class has no sections.'), 'by_section');

            $sessionId = (int) $syllabus->academic_session_id;
            $key = SyllabusAssignment::liveKey($sessionId, $class->id, $sectionId, $subjectId);
            $taken = SyllabusAssignment::query()->where('live_key', $key)->with('syllabus:id,title')->first();
            $this->refuseIf($taken !== null, __('This class already follows ":title" for the subject. End that one first.', ['title' => $taken?->syllabus->title]), 'subject_id');

            $assignment = SyllabusAssignment::create([
                'syllabus_id' => $syllabus->id, 'version_id' => $syllabus->versions()->where('status', 'published')->value('id'),
                'academic_session_id' => $sessionId, 'class_id' => $class->id, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'by_section' => $bySection,
                'starts_on' => $data['starts_on'] ?? null, 'target_on' => $data['target_on'] ?? null, 'status' => 'active', 'assigned_by' => $by->id, 'live_key' => $key,
            ]);
            $this->history->record('assigned', $assignment, $this->nameOf($assignment), $by, new: ['syllabus' => $syllabus->title]);

            return $assignment;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateAssignment(SyllabusAssignment $assignment, array $data, User $by): void
    {
        DB::transaction(function () use ($assignment, $data, $by): void {
            $assignment->fill(['starts_on' => $data['starts_on'] ?? null, 'target_on' => $data['target_on'] ?? null]);
            [$old, $new] = SyllabusHistory::changes($assignment, ['starts_on', 'target_on']);
            $assignment->save();
            if ($new !== []) {
                $this->history->record('targets_moved', $assignment, $this->nameOf($assignment), $by, $old, $new);
            }
        });
    }

    /** The class stops following it. What was taught stays in the history. */
    public function end(SyllabusAssignment $assignment, User $by): void
    {
        DB::transaction(function () use ($assignment, $by): void {
            if ($assignment->entries()->exists()) {
                $assignment->update(['status' => 'ended', 'ended_on' => $this->context->today()->toDateString(), 'live_key' => null]);
                LessonPlan::query()->where('assignment_id', $assignment->id)->where('status', 'planned')->delete();
                $this->history->record('ended', $assignment, $this->nameOf($assignment), $by);

                return;
            }
            // Nothing was taught, so there is no history to keep.
            $this->history->record('unassigned', $assignment, $this->nameOf($assignment), $by);
            $assignment->delete();
        });
    }

    public function reopen(SyllabusAssignment $assignment, User $by): void
    {
        DB::transaction(function () use ($assignment, $by): void {
            $key = SyllabusAssignment::liveKey($assignment->academic_session_id, $assignment->class_id, $assignment->section_id, $assignment->subject_id);
            $this->refuseIf(SyllabusAssignment::query()->where('live_key', $key)->exists(), __('This class now follows another syllabus for the subject. End that one first.'));
            $assignment->update([
                'status' => 'active', 'ended_on' => null, 'live_key' => $key,
                'version_id' => $assignment->syllabus->versions()->where('status', 'published')->value('id') ?? $assignment->version_id,
            ]);
            $this->history->record('reopened', $assignment, $this->nameOf($assignment), $by);
        });
    }

    /* ---------------------------------------------------------- helpers */

    private function classFor(Syllabus $syllabus, int $classId, User $by): MadrasaClass
    {
        $class = $this->classes->query($by)->whereNull('archived_at')->with('academicSessions:id')->find($classId);
        if (! $class instanceof MadrasaClass) {
            throw ValidationException::withMessages(['class_id' => __('Choose a class you may work in.')]);
        }
        $this->refuseIf($syllabus->branch_id !== null && $class->branch_id !== $syllabus->branch_id, __('This syllabus belongs to another branch than the class.'), 'class_id');
        $this->refuseIf(! in_array($syllabus->academic_session_id, $this->options->sessionIds($class), true), __('This class is not in the session of the syllabus.'), 'class_id');
        $this->refuseIf($syllabus->session?->closed_at !== null || $syllabus->session?->archived_at !== null, __('This session is closed.'), 'class_id');

        return $class;
    }

    private function nameOf(SyllabusAssignment $assignment): string
    {
        $section = $assignment->section_id === null ? '' : ' ('.StudentSection::query()->whereKey($assignment->section_id)->value('name').')';

        return $assignment->class->name.$section.' · '.$assignment->subject->name;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function details(array $data): array
    {
        return [
            'title' => $data['title'] ?? null, 'description' => $data['description'] ?? null,
            'academic_session_id' => $data['academic_session_id'] ?? null, 'department_id' => $data['department_id'] ?? null, 'branch_id' => $data['branch_id'] ?? null,
            'program' => $data['program'] ?? 'general', 'program_id' => $data['program_id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function period(array $data): array
    {
        return ['starts_on' => $data['starts_on'] ?? null, 'target_on' => $data['target_on'] ?? null, 'revision_counts' => (bool) ($data['revision_counts'] ?? false)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemFields(array $data): array
    {
        $fields = array_intersect_key($data, array_flip(['title', 'description', 'objectives', 'measure', 'unit_label', 'quantity', 'first_unit', 'planned_from', 'planned_to', 'periods', 'prerequisite_id']));
        if (($fields['measure'] ?? 'custom') !== 'custom') {
            $fields['unit_label'] = null;
        }

        return $fields;
    }

    /** A topic can only go under one of the same version, not under itself, and not too deep. */
    private function parent(SyllabusVersion $version, mixed $parentId, ?SyllabusItem $moving = null): ?SyllabusItem
    {
        if (empty($parentId)) {
            return null;
        }
        $outline = new Outline($version->items()->get());
        $parent = $outline->find((int) $parentId);
        if ($parent === null) {
            throw ValidationException::withMessages(['parent_id' => __('Choose a unit of this syllabus.')]);
        }

        $height = 0;
        if ($moving !== null) {
            $own = $outline->find($moving->id);
            $below = array_filter($outline->nodes, fn (OutlineNode $node): bool => $own !== null && ($node === $own || str_starts_with($node->number, $own->number.'.')));
            $this->refuseIf(in_array($parent, $below, true), __('A topic cannot be placed under itself.'), 'parent_id');
            $height = $own === null || $below === [] ? 0 : max(array_map(fn (OutlineNode $node): int => $node->depth - $own->depth, $below));
        }
        $this->refuseIf($parent->depth + 1 + $height >= Outline::MAX_DEPTH, __('A syllabus can have :count levels at most.', ['count' => Outline::MAX_DEPTH]), 'parent_id');
        // A heading is not taught itself, so its own teaching would stop counting.
        $this->refuseIf($parent->isTopic && TeachingEntry::query()->where('lineage', $parent->item->lineage)->exists(),
            __('Lessons have been taught from ":title" itself, so nothing can be placed under it. Add new topics beside it.', ['title' => $parent->item->title]), 'parent_id');

        return $parent->item;
    }

    private function checkPrerequisite(SyllabusItem $item): void
    {
        $this->refuseIf($item->prerequisite_id !== null && ((int) $item->prerequisite_id === $item->id
            || ! SyllabusItem::query()->where('version_id', $item->version_id)->whereKey($item->prerequisite_id)->exists()),
            __('Choose another topic of this syllabus.'), 'prerequisite_id');
    }

    /** @return Collection<int, SyllabusItem> */
    private function beside(SyllabusVersion $version, ?int $parentId): Collection
    {
        return $version->items()->where('parent_id', $parentId)->get()->toBase();
    }

    private function nextPosition(SyllabusVersion $version, ?int $parentId): int
    {
        return (int) SyllabusItem::query()->where('version_id', $version->id)->where('parent_id', $parentId)->max('position') + 1;
    }

    private function copyItems(SyllabusVersion $from, SyllabusVersion $to, bool $sameTopics, bool $withDates): void
    {
        $nodes = (new Outline($from->items()->get()))->nodes;
        $ids = [];
        foreach ($nodes as $node) {
            $copy = SyllabusItem::create([
                ...$node->item->only(self::CONTENT),
                ...($withDates ? $node->item->only(['planned_from', 'planned_to']) : []),
                'version_id' => $to->id,
                'parent_id' => $node->item->parent_id === null ? null : $ids[$node->item->parent_id],
                'lineage' => $sameTopics ? $node->item->lineage : (string) Str::uuid(),
            ]);
            $ids[$node->item->id] = $copy->id;
        }
        foreach ($nodes as $node) {
            if ($node->item->prerequisite_id !== null && isset($ids[$node->item->prerequisite_id])) {
                SyllabusItem::query()->whereKey($ids[$node->item->id])->update(['prerequisite_id' => $ids[$node->item->prerequisite_id]]);
            }
        }
    }

    /** @param list<array{title: string, measure: string, quantity?: int, children?: list<array{title: string, measure: string, quantity?: int}>}> $topics */
    private function plant(SyllabusVersion $version, ?SyllabusItem $parent, array $topics): void
    {
        foreach ($topics as $index => $topic) {
            $item = SyllabusItem::create([
                'version_id' => $version->id, 'parent_id' => $parent?->id, 'lineage' => (string) Str::uuid(), 'title' => $topic['title'],
                'measure' => $topic['measure'], 'quantity' => $topic['quantity'] ?? 1, 'position' => $index + 1,
            ]);
            $this->plant($version, $item, $topic['children'] ?? []);
        }
    }

    /**
     * Lessons still to come follow the topic into the new version. One whose
     * topic is gone is not held, and says why.
     *
     * @param  Collection<int, SyllabusItem>  $items
     */
    private function movePlans(Syllabus $syllabus, Collection $items): void
    {
        $topics = collect((new Outline($items))->topics())->keyBy(fn (OutlineNode $node): string => $node->item->lineage);
        $plans = LessonPlan::query()->where('status', 'planned')->whereIn('assignment_id', $syllabus->assignments()->select('id'))->get();
        foreach ($plans as $plan) {
            $topic = $topics->get($plan->lineage);
            $plan->update($topic instanceof OutlineNode
                ? ['item_id' => $topic->item->id]
                : ['status' => 'missed', 'missed_reason' => 'other', 'missed_note' => __('The topic is no longer in the syllabus.'), 'live_key' => null]);
        }
    }

    private function mustBeDraft(SyllabusVersion $version): void
    {
        $this->refuseIf(! $version->isDraft(), __('This version is published. Start a revision to change it.'));
        $this->refuseIf($version->syllabus->status === 'archived', __('This syllabus is archived. Restore it first.'));
    }

    /** @param string|array<string>|null $message */
    private function refuseIf(bool $refused, string|array|null $message, string $field = 'message'): void
    {
        if ($refused) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
