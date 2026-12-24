<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Services\Admissions\AdmissionDocuments;
use App\Services\Admissions\AdmissionForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The office opens, adds and checks the papers of an application. */
class AdmissionDocumentController extends Controller
{
    use ActsInMadrasa;

    public function __construct(private readonly AdmissionDocuments $documents) {}

    public function show(Request $request, AdmissionApplication $application, AdmissionDocument $document): SymfonyResponse
    {
        Gate::authorize('view', $application);
        abort_unless((int) $document->admission_application_id === (int) $application->id, 404);
        $folder = "tenants/{$application->tenant_id}/admissions/{$application->id}/";
        abort_unless(str_starts_with($document->path, $folder) && ! str_contains($document->path, '..'), 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($document->path), 404);
        $inline = ! $request->boolean('download')
            && in_array(strtolower((string) $disk->mimeType($document->path)), ['application/pdf', 'image/jpeg', 'image/png'], true);

        return $disk->response($document->path, "application-{$application->id}-{$document->id}.".pathinfo($document->path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $inline ? 'inline' : 'attachment');
    }

    public function store(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        $request->validate($this->documents->rules(AdmissionForm::OFFICE), [], $this->documents->names(AdmissionForm::OFFICE));
        $this->documents->add($application, (array) $request->file('documents', []), (array) $request->file('files', []), $this->user($request));

        return back()->with('success', __('The paper is saved.'));
    }

    public function update(Request $request, AdmissionApplication $application, AdmissionDocument $document): RedirectResponse
    {
        Gate::authorize('update', $application);
        abort_unless((int) $document->admission_application_id === (int) $application->id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['under_verification', 'verified', ...AdmissionDocument::REFUSED])],
            // The family reads this: they must know what is wrong.
            'remarks' => ['nullable', Rule::requiredIf(in_array($request->input('status'), AdmissionDocument::REFUSED, true)), 'string', 'min:5', 'max:500'],
        ]);
        $this->documents->check($application, $document, $data['status'], $data['remarks'] ?? null, $this->user($request));

        return back()->with('success', __('The paper’s status is saved.'));
    }
}
