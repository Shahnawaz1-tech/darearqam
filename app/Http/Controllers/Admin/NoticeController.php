<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NoticeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Notice::class);

        $notices = Notice::latest('published_at')
            ->get(['id', 'title', 'body', 'type', 'is_published', 'published_at'])
            ->map(fn ($n) => [
                'id'           => $n->id,
                'title'        => $n->title,
                'body'         => $n->body,
                'type'         => $n->type,
                'is_published' => $n->is_published,
                'published_at' => $n->published_at?->toDateString(),
            ]);

        return Inertia::render('admin/notices', ['notices' => $notices]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', Notice::class);

        $validated = $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['nullable', 'string', 'max:5000'],
            'type'         => ['required', 'in:general,exam,holiday,fee,admission,urgent,news,event'],
            'is_published' => ['boolean'],
            'published_at' => ['nullable', 'date'],
        ]);

        Notice::create($validated + ['created_by' => $request->user()->id]);

        return back()->with('success', __('Notice published.'));
    }

    public function update(Request $request, Notice $notice): RedirectResponse
    {
        Gate::authorize('update', $notice);

        $validated = $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['nullable', 'string', 'max:5000'],
            'type'         => ['required', 'in:general,exam,holiday,fee,admission,urgent,news,event'],
            'is_published' => ['boolean'],
            'published_at' => ['nullable', 'date'],
        ]);

        $notice->update($validated);
        return back()->with('success', __('Notice updated.'));
    }

    public function destroy(Notice $notice): RedirectResponse
    {
        Gate::authorize('delete', $notice);

        $notice->delete();
        return back()->with('success', __('Notice deleted.'));
    }
}