<?php

namespace App\Services\Academics;

use App\Models\MadrasaClass;
use App\Models\SectionSubject;
use App\Models\StudentSection;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What single sections do differently with a subject: whether they learn it at
 * all, and who teaches it there. Callers run it inside a transaction and call
 * TeacherAssignments::sync for the class afterwards.
 */
class SectionSubjects
{
    /**
     * The sections of a class that learn the subject. All of them, or none
     * named, means the whole class learns it.
     *
     * @param  list<int>  $sectionIds
     */
    public function limitTo(Subject $subject, MadrasaClass $class, array $sectionIds): void
    {
        $sections = $this->sectionsOf($class);
        $chosen = array_values(array_intersect($sections, $sectionIds));
        $limits = $chosen !== [] && count($chosen) < count($sections);
        // An archived section must not go on limiting a subject that is for everyone again.
        $links = $this->links($subject, $limits ? $sections : $this->sectionsOf($class, inUse: false));

        foreach ($links as $sectionId => $link) {
            if ($limits && ! in_array($sectionId, $chosen, true)) {
                // Not taught here any more, so nobody teaches it here.
                $link->delete();
            } else {
                $this->keep($link, $limits, $link->teacher_id);
            }
        }
        foreach ($limits ? array_diff($chosen, $links->keys()->all()) : [] as $sectionId) {
            SectionSubject::query()->create(['section_id' => $sectionId, 'subject_id' => $subject->id, 'is_limit' => true]);
        }
    }

    /** Another teacher for one section. Null, or the teacher of the subject, takes the difference away. */
    public function setTeacher(Subject $subject, int $sectionId, ?int $teacherId): void
    {
        $teacherId = $teacherId === $subject->teacher_id ? null : $teacherId;
        $link = SectionSubject::query()->firstOrNew(['section_id' => $sectionId, 'subject_id' => $subject->id]);

        $this->keep($link, (bool) $link->is_limit, $teacherId);
    }

    /** The subject has one teacher in this class again. */
    public function clearTeachers(Subject $subject, MadrasaClass $class): void
    {
        foreach ($this->links($subject, $this->sectionsOf($class)) as $link) {
            $this->keep($link, $link->is_limit, null);
        }
    }

    /**
     * Drops what is left of classes that do not learn the subject any more.
     *
     * @param  list<int>  $classIds  The classes that do.
     */
    public function keepOnly(Subject $subject, array $classIds): void
    {
        SectionSubject::query()->where('subject_id', $subject->id)
            ->whereNotIn('section_id', StudentSection::query()->whereIn('class_id', $classIds)->select('id'))->delete();
    }

    /**
     * Gives the copies of a new session the same differences.
     *
     * @param  array<int, int>  $sections  Old section id => new one.
     * @param  array<int, int>  $subjects  Old subject id => new one.
     */
    public function copy(array $sections, array $subjects, bool $teachers): void
    {
        foreach (SectionSubject::query()->whereIn('section_id', array_keys($sections))->whereIn('subject_id', array_keys($subjects))->orderBy('id')->get() as $link) {
            $this->keep(
                new SectionSubject(['section_id' => $sections[$link->section_id], 'subject_id' => $subjects[$link->subject_id]]),
                $link->is_limit, $teachers ? $link->teacher_id : null,
            );
        }
    }

    /** Who teaches the subject in a section now. */
    public function teacherIn(Subject $subject, int $sectionId): ?int
    {
        return SectionSubject::query()->where('subject_id', $subject->id)->where('section_id', $sectionId)->value('teacher_id') ?? $subject->teacher_id;
    }

    /** @return list<int> */
    private function sectionsOf(MadrasaClass $class, bool $inUse = true): array
    {
        return array_values(StudentSection::query()->where('class_id', $class->id)->when($inUse, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('id')->pluck('id')->map(intval(...))->all());
    }

    /**
     * @param  list<int>  $sectionIds
     * @return Collection<int, SectionSubject> By section.
     */
    private function links(Subject $subject, array $sectionIds): Collection
    {
        return SectionSubject::query()->where('subject_id', $subject->id)->whereIn('section_id', $sectionIds)->get()->keyBy('section_id')->toBase();
    }

    /** A row that says nothing is not kept. */
    private function keep(SectionSubject $link, bool $limit, ?int $teacherId): void
    {
        if ($limit || $teacherId !== null) {
            $link->fill(['is_limit' => $limit, 'teacher_id' => $teacherId])->save();
        } elseif ($link->exists) {
            $link->delete();
        }
    }
}
