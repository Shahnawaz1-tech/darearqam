<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Platform administrators only; see the route group in routes/web.php. */
class DemoRequestController extends Controller
{
    public function index(): Response
    {
        $requests = DemoRequest::query()
            ->latest()
            ->paginate(25)
            ->through(fn (DemoRequest $item): array => [
                ...$item->only(['id', 'type', 'madrasa_name', 'contact_name', 'email', 'phone', 'city', 'branches', 'message', 'status']),
                'created_at' => $item->created_at?->toIso8601String(),
            ]);

        return Inertia::render('platform/demo-requests', ['requests' => $requests]);
    }

    public function update(Request $request, DemoRequest $demoRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(DemoRequest::STATUSES)],
        ]);

        $handled = $validated['status'] !== 'new';
        $demoRequest->update([
            'status' => $validated['status'],
            'handled_by_id' => $handled ? $request->user()->id : null,
            'handled_at' => $handled ? now() : null,
        ]);

        return back();
    }
}
