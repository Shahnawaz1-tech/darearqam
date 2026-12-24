<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Services\Finance\FeePrinter;
use App\Support\FinanceAccess;
use App\Support\MoneyList;
use App\Support\MoneyText;
use App\Support\StudentAccess;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Who still owes fees, how much and since when. */
class DefaulterController extends Controller
{
    use WorksWithMoney;

    private const PRINT_LIMIT = 500;

    public function __construct(
        private readonly StudentAccess $students,
        private readonly FinanceAccess $finance,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->viewer($request);
        $filters = $this->filters($request);
        $query = $this->owing($user, $filters);
        $totals = (clone $query)->toBase()
            ->selectRaw('count(*) as students, coalesce(sum(owing.owed), 0) as owed, coalesce(sum(owing.late), 0) as late')->first();
        $limit = $this->finance->limit($user);

        return Inertia::render('admin/fee-defaulters', [
            'rows' => $this->listed($query)->paginate(25)->withQueryString()->through($this->row(...)),
            'totals' => [
                'students' => (int) ($totals->students ?? 0),
                'owed' => (int) ($totals->owed ?? 0),
                'late' => (int) ($totals->late ?? 0),
            ],
            'filters' => $filters,
            'classes' => MadrasaClass::active()->when($limit !== null, fn (Builder $classes) => $classes->where('branch_id', $limit))
                ->orderBy('name')->get(['id', 'name']),
            'branches' => $this->finance->branches($user),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->listed($this->owing($this->viewer($request), $this->filters($request)));
        $rows = (function () use ($query) {
            foreach ($query->lazy(500) as $student) {
                $row = $this->row($student);
                yield [$row['name'], $row['father'], $row['number'], $row['class'], $row['contact'], $row['phone'], $row['bills'], $row['oldest'], $row['late'], $row['owed']];
            }
        })();

        return MoneyList::csv('fees-owed.csv', [
            __('Student'), __('Father name'), __('Roll number'), __('Class'), __('Guardian'), __('Phone'),
            __('Unpaid bills'), __('Oldest due date'), __('Late amount'), __('Left to pay'),
        ], $rows);
    }

    public function print(Request $request, FeePrinter $printer): SymfonyResponse
    {
        $query = $this->owing($this->viewer($request), $filters = $this->filters($request));
        $count = (clone $query)->toBase()->count();
        $rows = [];
        $owed = 0;
        foreach ($this->listed($query)->limit(self::PRINT_LIMIT)->get() as $student) {
            $row = $this->row($student);
            $owed += $row['owed'];
            $rows[] = [$row['name'], $row['father'], $row['class'], $row['phone'], $row['bills'], $row['oldest'] === null ? '—' : MoneyText::day(CarbonImmutable::parse($row['oldest'])), $row['owed']];
        }
        if ($rows !== []) {
            $rows[] = [__('Total'), '', '', '', '', '', $owed];
        }

        return $printer->page('documents.money-table', [
            'title' => __('Fees still to be paid'),
            'subtitle' => $filters['show'] === 'all' ? __('Every student with money left to pay.') : __('Students with a late bill.'),
            'left' => max(0, $count - self::PRINT_LIMIT),
            'tables' => [[
                'headings' => [__('Student'), __('Father name'), __('Class'), __('Phone'), __('Unpaid bills'), __('Oldest due date'), __('Left to pay')],
                'rows' => $rows,
                'amounts' => [6],
                'total' => true,
            ]],
        ]);
    }

    private function viewer(Request $request): User
    {
        Gate::authorize('viewAny', Student::class);

        return $this->user($request);
    }

    /** @return array{search: string, class_id: string, branch_id: string, show: string} */
    private function filters(Request $request): array
    {
        return [
            'search' => $this->text($request, 'search'),
            'class_id' => $this->number($request, 'class_id'),
            'branch_id' => $this->number($request, 'branch_id'),
            'show' => $this->text($request, 'show') === 'all' ? 'all' : '',
        ];
    }

    /**
     * Students with something left to pay, students who have left included.
     *
     * @param  array{search: string, class_id: string, branch_id: string, show: string}  $filters
     * @return Builder<Student>
     */
    private function owing(User $user, array $filters): Builder
    {
        $today = $this->today()->toDateString();
        $money = StudentFeeInvoice::query()->owing()->toBase()
            ->selectRaw('student_id, sum(total - paid_amount) as owed, count(*) as bills, min(due_date) as oldest')
            ->selectRaw('sum(case when due_date < ? then total - paid_amount else 0 end) as late', [$today])
            ->groupBy('student_id');

        return $this->students->scope(Student::withTrashed(), $user)
            ->joinSub($money, 'owing', 'owing.student_id', '=', 'students.id')
            ->when($filters['class_id'] !== '', fn (Builder $query) => $query->where('students.class_id', (int) $filters['class_id']))
            ->when($filters['branch_id'] !== '', fn (Builder $query) => $query->where('students.branch_id', (int) $filters['branch_id']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('students.name', 'like', $like)
                    ->orWhere('students.father_name', 'like', $like)
                    ->orWhere('students.roll_number', 'like', $like)
                    ->orWhere('students.admission_number', 'like', $like));
            })
            ->when($filters['show'] !== 'all', fn (Builder $query) => $query->where('owing.late', '>', 0));
    }

    /**
     * The largest late amounts first.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    private function listed(Builder $query): Builder
    {
        return $query->select([
            'students.id', 'students.name', 'students.father_name', 'students.roll_number', 'students.admission_number',
            'students.class_id', 'students.status', 'students.deleted_at', 'students.guardian_name', 'students.guardian_phone', 'students.phone',
            'owing.owed', 'owing.late', 'owing.bills', 'owing.oldest',
        ])
            ->with(['class:id,name', 'guardians' => fn ($guardians) => $guardians->orderByDesc('is_primary')->orderBy('id')])
            ->orderByDesc('owing.late')->orderByDesc('owing.owed')->orderBy('students.name')->orderBy('students.id');
    }

    /**
     * @return array{id: int, name: string, father: string|null, number: string|null, class: string|null, contact: string|null, phone: string|null, whatsapp: string|null, left: bool, bills: int, oldest: string|null, late: int, owed: int}
     */
    private function row(Student $student): array
    {
        $guardian = $student->guardians->first(fn (StudentGuardian $guardian): bool => filled($guardian->phone));
        $oldest = $student->getAttribute('oldest');

        return [
            'id' => $student->id,
            'name' => (string) $student->name,
            'father' => $student->father_name,
            'number' => $student->roll_number ?: $student->admission_number,
            'class' => $student->class?->name,
            'contact' => $student->guardian_name ?: $guardian?->name,
            'phone' => $student->guardian_phone ?: $guardian?->phone ?: $student->phone,
            'whatsapp' => WhatsApp::forParent($student),
            'left' => $student->trashed() || $student->status !== 'active',
            'bills' => (int) $student->getAttribute('bills'),
            'oldest' => $oldest === null ? null : substr((string) $oldest, 0, 10),
            'late' => (int) $student->getAttribute('late'),
            'owed' => (int) $student->getAttribute('owed'),
        ];
    }
}
