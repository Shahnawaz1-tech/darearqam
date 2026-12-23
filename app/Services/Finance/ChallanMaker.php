<?php

namespace App\Services\Finance;

use App\Models\FeeStructure;
use App\Models\HostelResidency;
use App\Models\Student;
use App\Models\StudentFeeConcession;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentFeeInvoiceItem;
use App\Models\User;
use App\Support\MoneyText;
use App\Support\StudentAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Makes the challans of one month. A student who already has one is skipped,
 * so running it again adds only who is missing. Every fee that matches a
 * student is added together, less the student's concession.
 *
 * - monthly: each month from its start date.
 * - yearly: in the first challan of each fee year, counted from its start month.
 * - once: in the first challan from its start month, one time only.
 *
 * A fee for hostel residents joins the challan of a student who lived in a
 * hostel during that month. A stay that ends on the day it began was entered by
 * mistake, and is not charged.
 *
 * @phpstan-type Line array{structure: FeeStructure, key: string}
 * @phpstan-type Row array{student: Student, lines: list<Line>, concession: StudentFeeConcession|null, subtotal: int, off: int}
 * @phpstan-type Plan array{rows: list<Row>, already: int, without: list<string>}
 */
class ChallanMaker
{
    public function __construct(
        private readonly FinanceNumbers $numbers,
        private readonly FinanceAudit $audit,
        private readonly StudentAccess $access,
    ) {}

    /**
     * The students this person may bill, narrowed to a class or branch.
     *
     * @return Builder<Student>
     */
    public function students(User $user, ?int $classId, ?int $branchId): Builder
    {
        return $this->access->scope(Student::query(), $user)
            ->when($classId !== null, fn (Builder $query) => $query->where('students.class_id', $classId))
            ->when($branchId !== null, fn (Builder $query) => $query->where('students.branch_id', $branchId));
    }

    /**
     * The plan as figures for the screen.
     *
     * @param  Builder<Student>  $students
     * @return array{students: int, total: int, off: int, already: int, without: int, withoutNames: list<string>, heads: list<array{name: string, students: int, amount: int}>}
     */
    public function summary(string $month, Builder $students): array
    {
        $plan = $this->plan($month, $students);
        $heads = [];
        $total = 0;
        $off = 0;
        foreach ($plan['rows'] as $row) {
            $total += $row['subtotal'] - $row['off'];
            $off += $row['off'];
            foreach ($row['lines'] as $line) {
                $id = $line['structure']->id;
                $heads[$id] ??= ['name' => $line['structure']->name, 'students' => 0, 'amount' => 0];
                $heads[$id]['students']++;
                $heads[$id]['amount'] += $line['structure']->amount;
            }
        }

        return [
            'students' => count($plan['rows']),
            'total' => $total,
            'off' => $off,
            'already' => $plan['already'],
            'without' => count($plan['without']),
            'withoutNames' => array_slice($plan['without'], 0, 10),
            'heads' => array_values($heads),
        ];
    }

    /**
     * What making would do, without doing it.
     *
     * @param  Builder<Student>  $students  Already limited to what the user may bill.
     * @return Plan
     */
    public function plan(string $month, Builder $students): array
    {
        $first = CarbonImmutable::parse("{$month}-01");
        $last = $first->endOfMonth()->toDateString();
        $structures = FeeStructure::query()->where('is_active', true)
            ->whereDate('starts_on', '<=', $last)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $first->toDateString()))
            ->orderBy('id')->get();
        $concessions = StudentFeeConcession::query()->standing()
            ->whereDate('starts_on', '<=', $last)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $first->toDateString()))
            ->get()->keyBy('student_id');
        $billed = StudentFeeInvoice::query()->live()->where('billing_month', $month)->pluck('student_id')->flip();
        $charged = StudentFeeInvoiceItem::query()->whereNotNull('charge_key')
            ->whereIn('fee_structure_id', $structures->where('frequency', '!=', 'monthly')->modelKeys())
            ->get(['student_id', 'charge_key'])->mapWithKeys(fn (StudentFeeInvoiceItem $item): array => [$item->getAttribute('student_id').'|'.$item->charge_key => true]);

        $residents = $structures->contains('hostel_only', true) ? $this->residents($first->toDateString(), $last) : [];

        $plan = ['rows' => [], 'already' => 0, 'without' => []];
        $active = (clone $students)->where('students.status', 'active')
            ->where(fn (Builder $query) => $query->whereNull('students.admission_date')->orWhereDate('students.admission_date', '<=', $last))
            ->orderBy('students.class_id')->orderBy('students.name')->orderBy('students.id')
            ->get(['students.id', 'students.name', 'students.class_id', 'students.branch_id', 'students.admission_date']);

        foreach ($active as $student) {
            if ($billed->has($student->id)) {
                $plan['already']++;

                continue;
            }
            $lines = $this->lines($student, $structures, $first, $charged->all(), isset($residents[$student->id]));
            if ($lines === []) {
                $plan['without'][] = (string) $student->name;

                continue;
            }
            $concession = $concessions->get($student->id);
            $subtotal = 0;
            $reducible = 0;
            foreach ($lines as $line) {
                $subtotal += $line['structure']->amount;
                if ($concession?->applies_to === 'all' || $line['structure']->frequency === 'monthly') {
                    $reducible += $line['structure']->amount;
                }
            }
            $plan['rows'][] = [
                'student' => $student, 'lines' => $lines, 'concession' => $concession,
                'subtotal' => $subtotal, 'off' => $concession?->off($reducible) ?? 0,
            ];
        }

        return $plan;
    }

    /**
     * @param  Builder<Student>  $students
     * @return array{made: int, already: int, without: int}
     */
    public function make(string $month, Builder $students, ?string $dueDate, User $by): array
    {
        try {
            return DB::transaction(function () use ($month, $students, $dueDate, $by): array {
                $plan = $this->plan($month, $students);
                $numbers = $plan['rows'] === [] ? [] : $this->numbers->take(FinanceNumbers::CHALLAN, count($plan['rows']));
                $title = __('Fee for :month', ['month' => MoneyText::month($month)]);
                foreach ($plan['rows'] as $position => $row) {
                    $this->write($row, $month, $numbers[$position], $title, $dueDate, $by);
                }

                return ['made' => count($plan['rows']), 'already' => $plan['already'], 'without' => count($plan['without'])];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['month' => __('Challans were being made at the same moment. Check the list, then try again.')]);
        }
    }

    /** @return array<int, int> Students who lived in a hostel between these days, as keys. */
    private function residents(string $first, string $last): array
    {
        return HostelResidency::query()->whereDate('joined_on', '<=', $last)
            ->where(fn (Builder $query) => $query->whereNull('left_on')
                ->orWhere(fn (Builder $ended) => $ended->whereDate('left_on', '>', $first)->whereColumn('left_on', '>', 'joined_on')))
            ->pluck('student_id')->flip()->all();
    }

    /** @param Row $row */
    private function write(array $row, string $month, string $number, string $title, ?string $dueDate, User $by): void
    {
        ['student' => $student, 'lines' => $lines, 'concession' => $concession, 'subtotal' => $subtotal, 'off' => $off] = $row;
        $invoice = StudentFeeInvoice::create([
            'student_id' => $student->id,
            'branch_id' => $student->branch_id,
            'invoice_number' => $number,
            'title' => $title,
            'subtotal' => $subtotal,
            'discount_amount' => $off,
            'total' => $subtotal - $off,
            'status' => $subtotal === $off ? 'waived' : 'pending',
            'due_date' => $dueDate,
            'billing_month' => $month,
            'charge_key' => FeeLedger::monthKey($month),
            'created_by' => $by->id,
            'created_by_name' => $by->name,
        ]);
        foreach ($lines as $line) {
            StudentFeeInvoiceItem::create([
                'invoice_id' => $invoice->id,
                'student_id' => $student->id,
                'fee_structure_id' => $line['structure']->id,
                'name' => $line['structure']->name,
                'amount' => $line['structure']->amount,
                'charge_key' => $line['key'],
            ]);
        }
        if ($concession !== null && $off > 0) {
            StudentFeeDiscount::create([
                'student_id' => $student->id,
                'invoice_id' => $invoice->id,
                'concession_id' => $concession->id,
                'reason' => $concession->reason,
                'amount' => $off,
                'authorized_by_name' => $concession->approved_by_name,
            ]);
        }
        $this->audit->record('bill.created', $invoice, $by, $invoice->total);
    }

    /**
     * @param  Collection<int, FeeStructure>  $structures
     * @param  array<string, bool>  $charged
     * @return list<Line>
     */
    private function lines(Student $student, Collection $structures, CarbonImmutable $month, array $charged, bool $resident): array
    {
        $lines = [];
        foreach ($structures as $structure) {
            if (($structure->class_id !== null && $structure->class_id !== (int) $student->class_id)
                || ($structure->branch_id !== null && $structure->branch_id !== (int) $student->branch_id)) {
                continue;
            }
            if ($structure->hostel_only && ! $resident) {
                continue;
            }
            $start = CarbonImmutable::parse($structure->starts_on->format('Y-m').'-01');
            if ($structure->new_students_only
                && ($student->admission_date === null || substr((string) $student->admission_date, 0, 10) < $structure->starts_on->toDateString())) {
                continue;
            }
            $key = "s{$structure->id}:".match ($structure->frequency) {
                'monthly' => $month->format('Y-m'),
                'yearly' => 'y'.intdiv((int) $start->diffInMonths($month), 12),
                default => 'once',
            };
            if (! isset($charged["{$student->id}|{$key}"])) {
                $lines[] = ['structure' => $structure, 'key' => $key];
            }
        }

        return $lines;
    }
}
