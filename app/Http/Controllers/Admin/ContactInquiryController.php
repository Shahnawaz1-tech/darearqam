<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\ContactInquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactInquiryController extends Controller
{
    public function index(): Response
    {
        $page = ContactInquiry::query()->latest()->paginate(25);
        $applications = AdmissionApplication::query()->whereIn('contact_inquiry_id', $page->pluck('id'))->pluck('id', 'contact_inquiry_id');
        $inquiries = $page
            ->through(fn (ContactInquiry $inquiry): array => [
                'id' => $inquiry->id,
                'name' => $inquiry->name,
                'phone' => $inquiry->phone,
                'email' => $inquiry->email,
                'topic' => $inquiry->topic,
                'message' => $inquiry->message,
                'status' => $inquiry->status,
                // Whether an application was made from it.
                'application_id' => $applications[$inquiry->id] ?? null,
                'created_at' => $inquiry->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/contact-inquiries', ['inquiries' => $inquiries]);
    }

    public function update(Request $request, ContactInquiry $inquiry): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:new,in_progress,resolved'],
        ]);

        $inquiry->update([
            'status' => $validated['status'],
            'handled_by_id' => $validated['status'] === 'new' ? null : $request->user()->id,
            'handled_at' => $validated['status'] === 'new' ? null : now(),
        ]);

        return back()->with('success', __('Contact inquiry updated.'));
    }
}
