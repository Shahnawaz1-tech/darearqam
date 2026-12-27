<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Platform administrators only; see the route group in routes/web.php. */
class DemoRequestController extends Controller
{
    use WorksWithMoney;

    public function index(Request $request): Response
    {
        $status = $this->text($request, 'status');
        $filters = [
            'search' => $this->text($request, 'search'),
            'status' => in_array($status, DemoRequest::STATUSES, true) ? $status : '',
        ];
        $requests = DemoRequest::query()
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('madrasa_name', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('city', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->latest()->latest('id')
            ->paginate(25)->withQueryString()
            ->through(fn (DemoRequest $item): array => [
                ...$item->only(['id', 'type', 'madrasa_name', 'contact_name', 'email', 'phone', 'city', 'branches', 'message', 'status']),
                'created_at' => $item->created_at?->toIso8601String(),
            ]);

        return Inertia::render('platform/demo-requests', [
            'requests' => $requests,
            'filters' => $filters,
            'counts' => DemoRequest::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
                ->map(fn (mixed $total): int => (int) $total),
        ]);
    }

    public function update(Request $request, DemoRequest $demoRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(DemoRequest::STATUSES)],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($demoRequest, $validated, $actor): void {
            $demoRequest = DemoRequest::query()->whereKey($demoRequest->id)->lockForUpdate()->firstOrFail();
            $before = $demoRequest->status;
            if ($before === $validated['status']) {
                return;
            }

            $handled = $validated['status'] !== 'new';
            $demoRequest->update([
                'status' => $validated['status'],
                'handled_by_id' => $handled ? $actor->id : null,
                'handled_at' => $handled ? now() : null,
            ]);
            PlatformAuditLog::record($actor, 'demo_request_changed', $demoRequest->madrasa_name, [
                'demo_status' => [$before, $validated['status']],
            ]);
        });

        return back()->with('success', __('The request is updated.'));
    }
}
