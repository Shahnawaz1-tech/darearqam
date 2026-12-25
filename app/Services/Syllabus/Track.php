<?php

namespace App\Services\Syllabus;

use App\Models\StudentSection;
use App\Models\SyllabusAssignment;
use Carbon\CarbonImmutable;

/**
 * One line of progress: a class with its subject and syllabus, or one section
 * of it when each section goes at its own pace.
 */
final readonly class Track
{
    public function __construct(public SyllabusAssignment $assignment, public ?StudentSection $section) {}

    public function key(): string
    {
        return $this->assignment->id.':'.($this->section->id ?? 0);
    }

    public function branchId(): ?int
    {
        return $this->section->branch_id ?? $this->assignment->class->branch_id;
    }

    public function startsOn(): ?CarbonImmutable
    {
        return $this->assignment->starts_on ?? $this->assignment->version->starts_on ?? $this->assignment->session->starts_at;
    }

    public function targetOn(): ?CarbonImmutable
    {
        return $this->assignment->target_on ?? $this->assignment->version?->target_on;
    }

    /** Whether lessons can still be recorded and planned for it. */
    public function isOpen(): bool
    {
        return $this->assignment->status === 'active' && $this->assignment->version_id !== null && ($this->section === null || $this->section->is_active)
            && $this->assignment->session->closed_at === null && $this->assignment->session->archived_at === null;
    }

    public function className(): string
    {
        return $this->assignment->class->name;
    }

    /** "Class 1 (A) · Fiqh" */
    public function title(): string
    {
        return $this->placeName().' · '.$this->assignment->subject->name;
    }

    public function placeName(): string
    {
        return $this->section === null ? $this->className() : "{$this->className()} ({$this->section->name})";
    }

    /** @return array<string, mixed> What every page shows about it. */
    public function toArray(): array
    {
        $assignment = $this->assignment;

        return [
            'key' => $this->key(),
            'assignment_id' => $assignment->id,
            'section_id' => $this->section?->id,
            'class_id' => $assignment->class_id,
            'class' => $assignment->class->name,
            'section' => $this->section?->name,
            'subject_id' => $assignment->subject_id,
            'subject' => $assignment->subject->name,
            'syllabus_id' => $assignment->syllabus_id,
            'syllabus' => $assignment->syllabus->title,
            'program' => $assignment->syllabus->program,
            'program_name' => $assignment->syllabus->ownProgram?->name,
            'version' => $assignment->version?->number,
            'session' => $assignment->session->name,
            'is_open' => $this->isOpen(),
        ];
    }
}
