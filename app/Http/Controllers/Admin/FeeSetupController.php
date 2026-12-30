<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\FeeStructure;
use App\Models\MadrasaClass;
use App\Models\PaymentAccount;
use App\Models\Student;
use App\Models\StudentFeeConcession;
use App\Models\StudentFeeInvoice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Finance\FinanceAudit;
use App\Services\Finance\HijriBillingPeriods;
use App\Support\FinanceAccess;
use App\Support\StudentAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What is charged and who pays less. The office reads it; the owner, an admin
 * or a branch admin (for their branch) changes it.
 */
class FeeSetupController extends Controller
{
    use WorksWithMoney;

    public function __construct(
        private readonly FinanceAccess $finance,
        private readonly StudentAccess $students,
        private readonly FinanceAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);
        $user = $this->user($request);
        $limit = $this->finance->limit($user);
        $canApprove = $this->finance->canApprove($user);
        $search = $this->text($request, 'search');

        $structures = FeeStructure::query()->with(['class:id,name', 'branch:id,name'])->withExists('items')
            ->when($limit !== null, fn (Builder $query) => $query->where(fn (Builder $own) => $own->whereNull('branch_id')->orWhere('branch_id', $limit)))
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get()
            ->map(fn (FeeStructure $structure): array => [
                'id' => $structure->id,
                'name' => $structure->name,
                'frequency' => $structure->frequency,
                'amount' => $structure->amount,
                'classId' => $structure->class_id,
                'className' => $structure->class?->name,
                'branchId' => $structure->branch_id,
                'branchName' => $structure->branch?->name,
                'startsOn' => $structure->starts_on->toDateString(),
                'endsOn' => $structure->ends_on?->toDateString(),
                'newStudentsOnly' => $structure->new_students_only,
                'hostelOnly' => $structure->hostel_only,
                'active' => $structure->is_active,
                'used' => (bool) $structure->getAttribute('items_exists'),
                'canEdit' => $canApprove && $this->finance->reaches($user, $structure->branch_id),
            ]);

        $concessions = StudentFeeConcession::query()
            ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user)
                ->when($search !== '', fn (Builder $query) => $query->where('students.name', 'like', $this->like($search))))
            ->with(['student:id,name,father_name,class_id', 'student.class:id,name'])
            ->orderByRaw('case when ended_at is null then 0 else 1 end')->latest('id')
            ->paginate(20)->withQueryString()
            ->through(fn (StudentFeeConcession $concession): array => [
                'id' => $concession->id,
                'student' => $concession->student?->name,
                'father' => $concession->student?->father_name,
                'class' => $concession->student?->class?->name,
                'kind' => $concession->kind,
                'value' => $concession->value,
                'appliesTo' => $concession->applies_to,
                'reason' => $concession->reason,
                'startsOn' => $concession->starts_on->toDateString(),
                'endsOn' => $concession->ends_on?->toDateString(),
                'approvedBy' => $concession->approved_by_name,
                'canEdit' => $canApprove && $concession->ended_at === null,
                'ended' => $concession->ended_at !== null
                    || ($concession->ends_on !== null && $concession->ends_on->toDateString() < $this->today()->toDateString()),
                'endedBy' => $concession->ended_by_name,
                'endReason' => $concession->end_reason,
            ]);

        $tenant = $this->tenant();

        return Inertia::render('admin/fee-setup', [
            'structures' => $structures,
            'concessions' => $concessions,
            'standing' => $this->standing($user),
            // Whether this month already has challans, for the first steps on the page.
            'billed' => StudentFeeInvoice::query()->live()->where('billing_month', $this->today()->format('Y-m'))
                ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user))->exists(),
            'filters' => ['search' => $search],
            'classes' => MadrasaClass::active()->when($limit !== null, fn (Builder $query) => $query->where('branch_id', $limit))
                ->withCount(['students' => fn (Builder $students) => $students->where('status', 'active')])
                ->orderBy('name')->get()
                ->map(fn (MadrasaClass $class): array => [
                    'id' => $class->id, 'name' => $class->name, 'branchId' => $class->branch_id,
                    'students' => (int) $class->getAttribute('students_count'),
                ]),
            'branches' => $this->finance->branches($user),
            'canApprove' => $canApprove,
            'canSettings' => $user->isMadrasaAdmin(),
            'settings' => [
                'dueDay' => $tenant->financeSetting('due_day'),
                'note' => $tenant->financeSetting('challan_note'),
            ],
            'hijriPreview' => app(HijriBillingPeriods::class)->preview($this->today()->toDateString()),
            'payment' => [
                'canEdit' => $user->isMadrasaAdmin(),
                'accounts' => PaymentAccount::query()->with('branch:id,name')
                    ->when($limit !== null, fn (Builder $query) => $query->whereIn('branch_key', [0, $limit]))
                    ->orderBy('branch_key')->get()
                    ->map(fn (PaymentAccount $account): array => [
                        'id' => $account->id,
                        'branchId' => $account->branch_id,
                        'branchName' => $account->branch?->name,
                        ...$account->forPayer(),
                        'changedBy' => $account->updated_by_name,
                        'changedOn' => $account->updated_at?->toDateString(),
                    ]),
            ],
            'students' => Inertia::optional(fn (): Collection => $this->students->scope(Student::active(), $user)
                ->where('class_id', $request->integer('for_class'))->orderBy('name')->get(['id', 'name', 'roll_number', 'admission_number'])
                ->map(fn (Student $student): array => [
                    'id' => $student->id, 'name' => $student->name,
                    'number' => $student->roll_number ?: $student->admission_number, 'hasParent' => false,
                ])->toBase()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $this->structure($request, $user);
        $structure = FeeStructure::create([...$data, 'created_by' => $user->id, 'created_by_name' => $user->name]);
        $this->audit->record('fee.added', $structure, $user, $structure->amount);

        return back()->with('success', __('Fee added.'));
    }

    public function update(Request $request, FeeStructure $structure): RedirectResponse
    {
        $user = $this->user($request);
        $this->finance->authorizeApprove($user, $structure->branch_id);
        $data = $this->structure($request, $user);
        // Changing how often a charged fee comes would charge it again.
        if ($data['frequency'] !== $structure->frequency && $structure->items()->exists()) {
            throw ValidationException::withMessages(['frequency' => __('This fee is already on challans. Stop it and add a new one instead.')]);
        }
        $before = $structure->only(['name', 'amount', 'is_active']);
        $structure->update($data);
        $this->audit->record('fee.changed', $structure, $user, $structure->amount, ['before' => $before]);

        return back()->with('success', __('Fee updated.'));
    }

    public function destroy(Request $request, FeeStructure $structure): RedirectResponse
    {
        $user = $this->user($request);
        $this->finance->authorizeApprove($user, $structure->branch_id);
        if ($structure->items()->exists()) {
            throw ValidationException::withMessages(['message' => __('This fee is already on challans, so it stays. Switch it off instead.')]);
        }
        DB::transaction(function () use ($structure, $user): void {
            $this->audit->record('fee.removed', $structure, $user, $structure->amount, ['name' => $structure->name]);
            $structure->delete();
        });

        return back()->with('success', __('Fee removed.'));
    }

    public function storeConcession(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $chosen = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('tenant_id', $this->tenant()->id)->whereNull('deleted_at')],
        ]);
        $data = $this->concession($request);
        $student = Student::query()->findOrFail((int) $chosen['student_id']);
        Gate::authorize('approveFees', $student);

        DB::transaction(function () use ($data, $student, $user): void {
            $this->mustBeAlone($student->id, $data);
            $concession = StudentFeeConcession::create([
                ...$data,
                'student_id' => $student->id,
                'approved_by' => $user->id,
                'approved_by_name' => $user->name,
            ]);
            $this->audit->record('concession.given', $concession, $user, null, ['reason' => $data['reason']], $student->branch_id);
        });

        return back()->with('success', __('Concession saved. It comes off challans made from now on.'));
    }

    /** Challans already made keep what came off them; only the next ones follow the change. */
    public function updateConcession(Request $request, StudentFeeConcession $concession): RedirectResponse
    {
        $user = $this->user($request);
        Gate::authorize('approveFees', $concession->student);
        $data = $this->concession($request);

        DB::transaction(function () use ($concession, $data, $user): void {
            $concession = StudentFeeConcession::query()->whereKey($concession->id)->lockForUpdate()->firstOrFail();
            if ($concession->ended_at !== null) {
                throw ValidationException::withMessages(['message' => __('This concession has ended. Give a new one instead.')]);
            }
            $this->mustBeAlone($concession->student_id, $data, $concession->id);
            $before = [
                ...$concession->only(['kind', 'value', 'applies_to', 'reason']),
                'starts_on' => $concession->starts_on->toDateString(),
                'ends_on' => $concession->ends_on?->toDateString(),
            ];
            $concession->update([...$data, 'approved_by' => $user->id, 'approved_by_name' => $user->name]);
            $this->audit->record('concession.changed', $concession, $user, null, ['reason' => $data['reason'], 'before' => $before], $concession->student?->branch_id);
        });

        return back()->with('success', __('Concession updated. Bills already made are not changed.'));
    }

    public function endConcession(Request $request, StudentFeeConcession $concession): RedirectResponse
    {
        $user = $this->user($request);
        Gate::authorize('approveFees', $concession->student);
        $data = $request->validate(['reason' => $this->reasonRule()]);

        DB::transaction(function () use ($concession, $data, $user): void {
            $concession = StudentFeeConcession::query()->whereKey($concession->id)->lockForUpdate()->firstOrFail();
            if ($concession->ended_at !== null) {
                return;
            }
            $concession->forceFill(['ended_at' => now(), 'ended_by_name' => $user->name, 'end_reason' => $data['reason']])->save();
            $this->audit->record('concession.ended', $concession, $user, null, ['reason' => $data['reason']], $concession->student?->branch_id);
        });

        return back()->with('success', __('Concession ended. Bills already made are not changed.'));
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($this->user($request)->isMadrasaAdmin(), 403);
        $data = $request->validate([
            'due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'challan_note' => ['nullable', 'string', 'max:500'],
        ]);
        Tenant::query()->findOrFail($this->tenant()->id)->forceFill(['finance_settings' => [
            'due_day' => (int) $data['due_day'],
            'challan_note' => $data['challan_note'] ?? null,
        ]])->save();

        return back()->with('success', __('Fee settings saved.'));
    }

    /** How many students pay less today. */
    private function standing(User $user): int
    {
        $today = $this->today()->toDateString();

        return StudentFeeConcession::query()->standing()->whereDate('starts_on', '<=', $today)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today))
            ->whereHas('student', fn (Builder $student) => $this->students->scope($student, $user))
            ->distinct()->count('student_id');
    }

    /** @return array{kind: string, value: int, applies_to: string, reason: string, starts_on: string, ends_on: string|null} */
    private function concession(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(StudentFeeConcession::KINDS)],
            'value' => $request->input('kind') === 'full'
                ? ['nullable']
                : ($request->input('kind') === 'percent' ? ['required', 'integer', 'min:1', 'max:100'] : $this->amountRule()),
            'applies_to' => ['required', Rule::in(['monthly', 'all'])],
            'reason' => $this->reasonRule(),
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:2100-01-01'],
        ]);

        return [
            'kind' => (string) $data['kind'],
            'value' => $data['kind'] === 'full' ? 0 : (int) $data['value'],
            'applies_to' => (string) $data['applies_to'],
            'reason' => (string) $data['reason'],
            'starts_on' => (string) $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
        ];
    }

    /**
     * One concession at a time, so it is clear what comes off.
     *
     * @param  array{starts_on: string, ends_on: string|null, ...}  $data
     */
    private function mustBeAlone(int $studentId, array $data, ?int $except = null): void
    {
        $overlap = StudentFeeConcession::query()->standing()->where('student_id', $studentId)->lockForUpdate()
            ->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))
            ->when($data['ends_on'], fn (Builder $query, string $end) => $query->whereDate('starts_on', '<=', $end))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $data['starts_on']))
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages([
                $except === null ? 'student_id' : 'starts_on' => __('This student already has a concession for this time. End that one first.'),
            ]);
        }
    }

    /**
     * @return array{branch_id: int|null, class_id: int|null, name: string, frequency: string, amount: int, starts_on: string, ends_on: string|null, new_students_only: bool, hostel_only: bool, is_active: bool}
     */
    private function structure(Request $request, User $user): array
    {
        $tenantId = $this->tenant()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'frequency' => ['required', Rule::in(FeeStructure::FREQUENCIES)],
            'amount' => $this->amountRule(),
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')->where('tenant_id', $tenantId)],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:2100-01-01'],
            'new_students_only' => ['boolean'],
            'hostel_only' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $classId = isset($data['class_id']) ? (int) $data['class_id'] : null;
        $classBranch = $classId === null ? null : MadrasaClass::query()->findOrFail($classId)->branch_id;
        $chosen = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        if ($chosen !== null && $classBranch !== null && $chosen !== (int) $classBranch) {
            throw ValidationException::withMessages(['class_id' => __('This class belongs to another branch.')]);
        }
        $branchId = $this->finance->branchFor($user, $chosen ?? ($classBranch === null ? null : (int) $classBranch));
        $this->finance->authorizeApprove($user, $branchId);
        // A branch admin cannot set a fee for a class outside their branch.
        abort_unless($classId === null || $this->finance->limit($user) === null || (int) $classBranch === $branchId, 403);

        return [
            'branch_id' => $branchId,
            'class_id' => $classId,
            'name' => $data['name'],
            'frequency' => $data['frequency'],
            'amount' => (int) $data['amount'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'new_students_only' => $data['frequency'] === 'once' && ($data['new_students_only'] ?? false),
            'hostel_only' => (bool) ($data['hostel_only'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
