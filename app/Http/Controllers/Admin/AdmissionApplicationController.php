<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationAuditLog;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionDocument;
use App\Models\Branch;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AdmissionApplicationListing;
use App\Services\OnlineAdmissions;
use App\Support\Admissions\ApplicationRules;
use App\Support\Homepage\PublicTenant;
use App\Support\StudentAccess;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** The office reads, corrects, accepts and refuses applications from the website. */
class AdmissionApplicationController extends Controller
{
    public function __construct(
        private readonly OnlineAdmissions $admissions,
        private readonly StudentAccess $access,
        private readonly TenantContext $context,
    ) {}

    public function index(Request $request, AdmissionApplicationListing $listing): Response
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        /** @var User $user */
        $user = $request->user();
        $filters = $request->only(['search', 'status', 'department_id', 'branch_id', 'page']);

        return Inertia::render('admin/admission-applications', [
            'applications' => $listing->paginate($this->visible($user)->with(['department', 'branch']), $filters)
                ->withQueryString()
                ->through(fn (AdmissionApplication $application): array => $this->row($application)),
            'counts' => $this->visible($user)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'filters' => [
                'search' => (string) $request->string('search'),
                'status' => (string) $request->string('status'),
                'department_id' => (string) $request->string('department_id'),
                'branch_id' => (string) $request->string('branch_id'),
            ],
            'departments' => $this->departments(),
            'branches' => $this->branches($user),
            'online' => $user->isMadrasaAdmin() ? $this->online() : null,
        ]);
    }

    public function show(Request $request, AdmissionApplication $application): Response
    {
        Gate::authorize('view', $application);
        /** @var User $user */
        $user = $request->user();
        $application->load(['department', 'branch', 'academicSession', 'documents.documentType', 'auditLogs' => fn ($logs) => $logs->latest('id')]);
        $actors = User::query()->whereKey($application->auditLogs->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return Inertia::render('admin/admission-application', [
            'application' => [
                ...$this->row($application),
                'fields' => [
                    ...$application->only([
                        'student_name', 'father_name', 'gender', 'department_id', 'branch_id', 'father_mobile', 'guardian_whatsapp', 'guardian_name',
                        'guardian_relationship', 'current_address', 'previous_school', 'previous_class', 'hifz_status', 'current_para',
                    ]),
                    'date_of_birth' => $application->date_of_birth?->toDateString(),
                ],
                'session' => $application->academicSession?->name,
                'message' => $application->family_message,
                'documents' => $application->documents->map(fn (AdmissionDocument $document): array => [
                    'id' => $document->id,
                    'name' => $document->documentType?->localName() ?? $document->original_filename,
                    'file' => $document->original_filename,
                    'size_kb' => (int) ceil($document->size_bytes / 1024),
                ])->values(),
                'history' => $application->auditLogs->map(fn (AdmissionApplicationAuditLog $log): array => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'by' => $actors[$log->actor_id] ?? null,
                    'remarks' => $log->remarks,
                    'at' => $log->created_at?->toIso8601String(),
                ])->values(),
                'student' => $this->student($application),
            ],
            'departments' => $this->departments(),
            'branches' => $this->branches($user),
        ]);
    }

    public function update(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        /** @var User $user */
        $user = $request->user();
        $rules = ApplicationRules::fields((int) $application->tenant_id);
        // A branch admin cannot hand an application to another branch.
        if ($this->access->branchLimit($user) === null) {
            $rules['branch_id'] = ApplicationRules::branch((int) $application->tenant_id, required: false);
        }

        $this->admissions->correct($application, $request->validate($rules), $user);

        return back()->with('success', __('The application was corrected.'));
    }

    public function status(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        $data = $request->validate([
            'status' => ['required', Rule::in(['under_review', 'correction_requested', 'rejected'])],
            'message' => ['nullable', 'required_unless:status,under_review', 'string', 'min:5', 'max:500'],
        ]);
        $this->admissions->move($application, $data['status'], $data['status'] === 'under_review' ? null : $data['message'], $request->user());

        return back()->with('success', __('The family sees this when they check their application.'));
    }

    public function accept(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        Gate::authorize('create', Student::class);
        $student = $this->admissions->accept($application, $request->user());
        abort_if($student->trashed(), 404);

        return $student->status === 'pending_admission'
            ? to_route('admin.admission.create', ['student_id' => $student->id])->with('success', __('Accepted. Choose the class and finish the admission here.'))
            : to_route('admin.admission-applications.show', $application);
    }

    public function document(AdmissionApplication $application, AdmissionDocument $document): SymfonyResponse
    {
        Gate::authorize('view', $application);
        abort_unless((int) $document->admission_application_id === (int) $application->id, 404);
        $folder = "tenants/{$application->tenant_id}/admissions/{$application->id}/";
        abort_unless(str_starts_with($document->path, $folder) && ! str_contains($document->path, '..'), 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($document->path), 404);
        $inline = in_array(strtolower((string) $disk->mimeType($document->path)), ['application/pdf', 'image/jpeg', 'image/png'], true);

        return $disk->response($document->path, "application-{$application->id}-{$document->id}.".pathinfo($document->path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $inline ? 'inline' : 'attachment');
    }

    public function print(AdmissionApplication $application): View
    {
        Gate::authorize('view', $application);
        $application->load(['department', 'academicSession']);

        return view('documents.admission-application', [
            'locale' => app()->getLocale(),
            'institutionName' => $this->madrasa()->name,
            'application' => [
                ...$application->only([
                    'admission_number', 'student_name', 'father_name', 'father_mobile', 'guardian_name', 'guardian_relationship',
                    'guardian_whatsapp', 'current_address', 'previous_school', 'previous_class',
                ]),
                'date_of_birth' => $application->date_of_birth?->format('d-m-Y'),
                'gender' => match ($application->gender) {
                    'male' => __('Boy'), 'female' => __('Girl'), default => null
                },
                'academic_session' => $application->academicSession?->name,
                'department' => $application->department?->localName(),
            ],
        ]);
    }

    /** @return array{open: bool, website_open: bool, url: string|null} */
    private function online(): array
    {
        $madrasa = $this->madrasa();

        return [
            'open' => $madrasa->admissions_open,
            'website_open' => PublicTenant::isOpen($madrasa),
            'url' => $madrasa->slug === null ? null : route('madrasa-site.apply', ['site' => $madrasa->slug]),
        ];
    }

    /** Opens or closes the form on the website. */
    public function toggle(Request $request): RedirectResponse
    {
        $open = $request->validate(['open' => ['required', 'boolean']])['open'];
        $this->madrasa()->forceFill(['admissions_open' => $open])->save();

        return back()->with('success', $open ? __('Families can now apply online.') : __('Online admission is closed.'));
    }

    /** @return Builder<AdmissionApplication> */
    private function visible(User $user): Builder
    {
        $branch = $this->access->branchLimit($user);

        return AdmissionApplication::query()->when($branch !== null, fn (Builder $query) => $query->where('admission_applications.branch_id', $branch));
    }

    /** @return array<string, mixed> */
    private function row(AdmissionApplication $application): array
    {
        return [
            'id' => $application->id,
            'number' => $application->admission_number,
            'student' => $application->student_name,
            'father' => $application->father_name,
            'phone' => $application->father_mobile,
            'department' => $application->department?->localName(),
            'branch' => $application->branch?->name,
            'status' => $application->status,
            'sent_at' => $application->submitted_at?->toIso8601String(),
        ];
    }

    /** @return array{id: int, waiting: bool, archived: bool}|null */
    private function student(AdmissionApplication $application): ?array
    {
        $student = $application->student_id === null ? null : Student::query()->withTrashed()->find($application->student_id);

        return $student === null ? null : ['id' => $student->id, 'waiting' => $student->status === 'pending_admission', 'archived' => $student->trashed()];
    }

    /** @return list<array{id: int, name: string}> */
    private function departments(): array
    {
        return array_values(AdmissionDepartment::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (AdmissionDepartment $item): array => ['id' => $item->id, 'name' => $item->localName()])->all());
    }

    /** @return list<array{id: int, name: string}> Empty for someone who works in one branch. */
    private function branches(User $user): array
    {
        return $this->access->branchLimit($user) !== null ? [] : array_values($this->admissions->branches()
            ->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all());
    }

    private function madrasa(): Tenant
    {
        return $this->context->current() ?? abort(403);
    }
}
