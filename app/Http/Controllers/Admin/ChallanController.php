<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Services\Finance\ChallanMaker;
use App\Services\Finance\FeePrinter;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Monthly challans: make them and print many at once. */
class ChallanController extends Controller
{
    use WorksWithMoney;

    /** One print job stays small enough for a browser. */
    private const PRINT_LIMIT = 400;

    public function __construct(
        private readonly ChallanMaker $maker,
        private readonly StudentAccess $students,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $today = $this->today();
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:'.$today->subYear()->format('Y-m'), 'before_or_equal:'.$today->addMonthsNoOverflow(2)->format('Y-m')],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $this->tenant()->id)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $this->tenant()->id)],
        ]);
        $result = $this->maker->make(
            $data['month'],
            $this->maker->students($user, isset($data['class_id']) ? (int) $data['class_id'] : null, isset($data['branch_id']) ? (int) $data['branch_id'] : null),
            $data['due_date'] ?? null,
            $user,
        );

        return back()->with('success', __('Challans made: :made. Already had one: :already. Nothing to charge: :without.', $result));
    }

    public function print(Request $request, FeePrinter $printer): SymfonyResponse
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $month = $this->month($request);
        $classId = (int) $this->number($request, 'class_id');
        $branchId = (int) $this->number($request, 'branch_id');
        $bills = StudentFeeInvoice::query()->live()->where('billing_month', $month)
            ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user)
                ->when($classId !== 0, fn (Builder $query) => $query->where('students.class_id', $classId))
                ->when($branchId !== 0, fn (Builder $query) => $query->where('students.branch_id', $branchId)));
        $all = (clone $bills)->count();
        abort_if($all === 0, 404, __('There are no challans for this month and class.'));

        return $printer->challans(
            $bills->orderBy(Student::query()->select('class_id')->whereColumn('students.id', 'student_fee_invoices.student_id'))
                ->orderBy(Student::query()->select('name')->whereColumn('students.id', 'student_fee_invoices.student_id'))
                ->orderBy('id')->limit(self::PRINT_LIMIT)->get(),
            max(0, $all - self::PRINT_LIMIT),
        );
    }
}
