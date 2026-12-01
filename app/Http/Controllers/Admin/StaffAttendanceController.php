<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StaffAttendance;
use App\Models\Tenant;
use App\Services\AttendanceService;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StaffAttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $service,
        private readonly TenantContext     $tenantContext,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', StaffAttendance::class);

        $tenant = $this->tenantContext->current();
        abort_unless($tenant instanceof Tenant, 403);

        $roles = [Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER];

        $validated = $request->validate([
            'date'       => ['required', 'date_format:Y-m-d'],
            'attendance' => ['required', 'array', 'min:1'],
            'attendance.*.user_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('tenant_user', 'user_id')->where(
                    fn (QueryBuilder $q) => $q
                        ->where('tenant_id', $tenant->id)
                        ->whereIn('role', $roles),
                ),
            ],
            'attendance.*.status' => [
                'nullable',
                Rule::in(['present', 'absent', 'late', 'half_day', 'leave', 'excused']),
            ],
            'attendance.*.note'      => ['nullable', 'string', 'max:200'],
            'attendance.*.check_in'  => ['nullable', 'date_format:H:i'],
            'attendance.*.check_out' => ['nullable', 'date_format:H:i'],
            'attendance.*.role_snapshot' => ['nullable', 'string', 'max:30'],
        ]);

        $entries = array_map(fn ($e) => [
            'user_id'       => $e['user_id'],
            'status'        => $e['status'] ?? null,
            'note'          => $e['note'] ?? null,
            'check_in'      => $e['check_in'] ?? null,
            'check_out'     => $e['check_out'] ?? null,
            'role_snapshot' => $e['role_snapshot'] ?? null,
        ], $validated['attendance']);

        $this->service->saveStaffAttendance(
            $tenant,
            $validated['date'],
            $entries,
            $request->user()->id,
        );

        return back()->with('success', 'Staff attendance saved.');
    }

    public function destroy(StaffAttendance $staffAttendance): RedirectResponse
    {
        Gate::authorize('delete', $staffAttendance);
        $staffAttendance->delete();

        return back()->with('success', 'Staff attendance record deleted.');
    }
}
