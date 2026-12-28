<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentSection;
use App\Support\MoneyText;
use App\Support\PdfWriter;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The attendance of a whole class for the teacher and the office: every student
 * beside the others, how it went over time, and who was absent when.
 *
 * @phpstan-import-type Period from ParentReports
 */
class ClassReport
{
    /** The list of absences is for reading. A longer time has the list of all records. */
    private const ABSENCES = 200;

    public function __construct(
        private readonly ParentReports $reports,
        private readonly AttendanceSettings $settings,
        private readonly AlertSettings $alerts,
        private readonly PdfWriter $pdf,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  Period  $period
     * @param  list<int>|null  $sectionIds  The sections this person may see; null for all of them.
     * @return array<string, mixed>
     */
    public function make(MadrasaClass $class, ?StudentSection $section, ?array $sectionIds, array $period): array
    {
        $until = $this->reports->until($period);
        $sectionIds = $section !== null ? [$section->id] : $sectionIds;
        $students = Student::query()->where('status', 'active')->where('class_id', $class->id)->when($sectionIds !== null, fn ($query) => $query->whereIn('section_id', $sectionIds))
            ->with('section:id,name,tenant_id')->orderBy('name')->orderBy('id')->get(['id', 'name', 'roll_number', 'admission_number', 'section_id', 'class_id', 'tenant_id'])
            // Roll numbers are texts: 10 comes after 9.
            ->sortBy(fn (Student $student): string => $student->roll_number === null ? "\u{FFFF}" : $student->roll_number, SORT_NATURAL)->values();
        $records = Days::between(Attendance::query(), 'date', $period['from'], $until)->where('class_id', $class->id)->whereIn('student_id', $students->modelKeys())
            ->toBase()->get(['student_id', 'date', 'session', 'status']);
        $byStudent = $records->groupBy('student_id');
        $limit = $this->alerts->all()['low_percent'];
        $names = $this->settings->names();
        $people = $students->keyBy('id');
        $isLong = CarbonImmutable::parse($period['from'])->diffInDays(CarbonImmutable::parse($until)) > 62;

        $rows = array_values($students->map(function (Student $student) use ($byStudent, $limit): array {
            $counts = $this->counted($byStudent->get($student->id, collect()));

            return [
                'id' => $student->id, 'name' => $student->name, 'roll_number' => $student->roll_number, 'number' => $student->admission_number, 'section' => $student->section?->name,
                ...$counts, 'is_low' => $limit !== null && $counts['rate'] !== null && $counts['rate'] < $limit,
            ];
        })->all());
        $absences = $records->where('status', 'absent')->sortBy([['date', 'desc'], ['session', 'asc']])->values();
        $rated = array_filter($rows, fn (array $row): bool => $row['rate'] !== null);

        return [
            'class' => $class->name, 'section' => $section?->name, 'when' => ParentReports::when($period), 'until' => $until, 'working' => $this->reports->workingDays($period, $class->branch_id),
            'limit' => $limit, 'total' => $this->counted($records), 'rows' => $rows,
            'best' => $rated === [] ? null : max(array_column($rated, 'rate')), 'lowest' => $rated === [] ? null : min(array_column($rated, 'rate')),
            'sessions' => array_values($records->groupBy('session')->map(fn (Collection $own, string $key): array => ['name' => $names[$key] ?? $key, ...$this->counted($own)])->all()),
            'sections' => $section !== null ? [] : array_values($records->groupBy(fn (object $record): string => (string) ($people->get($record->student_id)?->section?->name))
                ->filter(fn (Collection $own, string $name): bool => $name !== '')->map(fn (Collection $own, string $name): array => ['name' => $name, ...$this->counted($own)])->sortBy('name', SORT_NATURAL)->all()),
            'by_month' => $isLong,
            'trend' => array_values($records->groupBy(fn (object $record): string => substr((string) $record->date, 0, $isLong ? 7 : 10))->sortKeys()
                ->map(fn (Collection $own, string $day): array => ['period' => $day, ...$this->counted($own)])->all()),
            'absences' => array_values($absences->take(self::ABSENCES)->map(fn (object $record): array => [
                'date' => substr((string) $record->date, 0, 10), 'session' => $names[$record->session] ?? $record->session,
                'name' => $people->get($record->student_id)->name ?? '', 'roll_number' => $people->get($record->student_id)?->roll_number,
            ])->all()),
            'absences_left' => max(0, $absences->count() - self::ABSENCES),
        ];
    }

    /**
     * Only totals. Such a message is passed on, and no student belongs in it by name.
     *
     * @param  array<string, mixed>  $report
     */
    public function shareText(array $report): ?string
    {
        $total = $report['total'];

        return $total['marked'] === 0 ? null : implode("\n", array_filter([
            '*'.($this->context->current()->name ?? '').' – '.__('Class attendance report').'*', '',
            __('Class: :value', ['value' => $report['class']]),
            $report['section'] === null ? null : __('Section: :value', ['value' => $report['section']]),
            __('Period: :value', ['value' => $report['when']]), '',
            __('Total working days: :value', ['value' => $report['working']]),
            __('Students: :value', ['value' => count($report['rows'])]),
            __('Present: :value', ['value' => $total['counts']['present'] + $total['counts']['half_day']]),
            __('Absent: :value', ['value' => $total['counts']['absent']]),
            __('Leave: :value', ['value' => $total['counts']['leave'] + $total['counts']['excused']]),
            __('Late: :value', ['value' => $total['counts']['late']]),
            __('Attendance percentage: :value', ['value' => $total['rate'] === null ? '—' : $total['rate'].'%']),
        ], is_string(...)));
    }

    /** @param array<string, mixed> $report */
    public function file(array $report): string
    {
        return $this->pdf->make('documents.pdf.class-attendance', [
            ...$report, 'day' => fn (string $date): string => MoneyText::day(CarbonImmutable::parse($date)),
            'period' => fn (string $key): string => strlen($key) === 7 ? MoneyText::month($key) : MoneyText::day(CarbonImmutable::parse($key)),
        ], (string) __('Class attendance report'));
    }

    /**
     * @param  Collection<int, \stdClass>  $records
     * @return array{counts: array<string, int>, marked: int, rate: float|null}
     */
    private function counted(Collection $records): array
    {
        $counts = [...array_fill_keys(AttendanceSettings::STATUSES, 0), ...$records->countBy('status')->all()];

        return ['counts' => $counts, 'marked' => $records->count(), 'rate' => Rate::here(array_filter($counts))];
    }
}
