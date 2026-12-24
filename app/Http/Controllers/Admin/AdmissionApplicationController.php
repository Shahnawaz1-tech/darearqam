<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdmissionStatus;
use App\Http\Controllers\Concerns\ActsInMadrasa;
use App\Http\Controllers\Controller;
use App\Jobs\DeliverAdmissionMessage;
use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\AdmissionMessage;
use App\Models\Branch;
use App\Models\ContactInquiry;
use App\Models\Student;
use App\Models\User;
use App\Services\AdmissionApplicationListing;
use App\Services\Admissions\AdmissionConversion;
use App\Services\Admissions\AdmissionDocuments;
use App\Services\Admissions\AdmissionForm;
use App\Services\Admissions\AdmissionIntake;
use App\Services\Admissions\AdmissionOptions;
use App\Services\Admissions\AdmissionPresenter;
use App\Services\Admissions\AdmissionWorkflow;
use App\Support\Admissions\FormFields;
use App\Support\Homepage\PublicTenant;
use App\Support\StudentAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The office writes, reads, corrects, accepts and refuses admission applications. */
class AdmissionApplicationController extends Controller
{
    use ActsInMadrasa;

    private const FILTERS = ['search', 'status', 'channel', 'department_id', 'branch_id', 'academic_session_id', 'from', 'to'];

    public function __construct(
        private readonly AdmissionIntake $intake,
        private readonly AdmissionForm $form,
        private readonly AdmissionOptions $options,
        private readonly AdmissionDocuments $documents,
        private readonly AdmissionWorkflow $workflow,
        private readonly StudentAccess $access,
    ) {}

    public function index(Request $request, AdmissionApplicationListing $listing): Response
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $user = $this->user($request);

        return Inertia::render('admin/admission-applications', [
            'applications' => $listing->paginate($this->visible($user)->with(['department', 'branch']), $request->only([...self::FILTERS, 'page']))
                ->withQueryString()
                ->through(fn (AdmissionApplication $application): array => AdmissionPresenter::row($application)),
            'counts' => $this->visible($user)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'statuses' => AdmissionStatus::values(),
            'filters' => array_combine(self::FILTERS, array_map(fn (string $key): string => $this->text($request, $key, 150), self::FILTERS)),
            'departments' => $this->departments(),
            'branches' => $this->branches($user),
            'sessions' => AcademicSession::query()->orderByDesc('is_current')->orderByDesc('starts_at')->limit(20)->get(['id', 'name']),
            'online' => $user->isMadrasaAdmin() ? $this->online() : null,
        ]);
    }

    public function show(Request $request, AdmissionApplication $application, AdmissionPresenter $presenter): Response
    {
        Gate::authorize('view', $application);

        return Inertia::render('admin/admission-application', $presenter->page($application, $this->user($request)));
    }

    /** A paper form, a visit or a phone call becomes an application. */
    public function create(Request $request): Response
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $inquiry = ctype_digit($this->text($request, 'inquiry', 18)) ? ContactInquiry::query()->find((int) $this->text($request, 'inquiry', 18)) : null;

        return $this->formPage($request, null, $inquiry === null ? [] : [
            'father_name' => $inquiry->getAttribute('name'),
            'father_mobile' => $inquiry->getAttribute('phone'),
            'father_email' => $inquiry->getAttribute('email'),
        ], $inquiry);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', AdmissionApplication::class);
        $user = $this->user($request);
        $draft = $request->boolean('draft');
        $limit = $this->branchOfWriter($user);
        $data = $request->validate([
            ...$this->form->rules($this->tenant()->id, AdmissionForm::OFFICE, draft: $draft, branchId: $limit),
            ...$this->documents->rules(AdmissionForm::OFFICE),
            'contact_inquiry_id' => ['nullable', 'integer', Rule::exists('contact_inquiries', 'id')->where('tenant_id', $this->tenant()->id)],
        ], [], $this->documents->names(AdmissionForm::OFFICE));
        $inquiry = $data['contact_inquiry_id'] ?? null;
        $application = $this->intake->create($data, $this->files($request), $user, $draft, array_filter([
            'branch_id' => $limit, 'contact_inquiry_id' => $inquiry,
        ]));
        if ($inquiry !== null) {
            ContactInquiry::query()->whereKey($inquiry)->where('status', '!=', 'resolved')
                ->update(['status' => 'resolved', 'handled_by_id' => $user->id, 'handled_at' => now()]);
        }

        return to_route('admin.admission-applications.show', $application)
            ->with('success', $draft ? __('Saved as a draft. Finish it when the details are complete.') : __('The application is recorded.'));
    }

    public function edit(Request $request, AdmissionApplication $application): Response|RedirectResponse
    {
        Gate::authorize('update', $application);
        if (! $application->stage()->isOpen() && $application->stage() !== AdmissionStatus::Draft) {
            return to_route('admin.admission-applications.show', $application);
        }
        $values = [];
        foreach (FormFields::all() as $key => $field) {
            $value = $application->getAttribute($key);
            $values[$key] = $field['type'] === 'date' ? $value?->toDateString() : $value;
        }

        return $this->formPage($request, $application, $values);
    }

    public function update(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        $user = $this->user($request);
        $isDraft = $application->stage() === AdmissionStatus::Draft;
        $send = $isDraft && ! $request->boolean('draft');
        // A branch admin cannot hand an application to another branch.
        $rules = $this->form->rules(
            $this->tenant()->id, AdmissionForm::OFFICE, draft: $isDraft && ! $send, fixing: ! $isDraft, branchId: $this->access->branchLimit($user),
        );
        $this->intake->correct($application, $request->validate($rules, [], $this->form->names(AdmissionForm::OFFICE)), $user, $send);

        return to_route('admin.admission-applications.show', $application)
            ->with('success', $send ? __('The application is recorded.') : __('The application was corrected.'));
    }

    public function status(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_map(fn (AdmissionStatus $to): string => $to->value, AdmissionWorkflow::MOVES))],
            'message' => ['nullable', 'required_unless:status,under_review', 'string', 'min:5', 'max:500'],
        ]);
        $to = AdmissionStatus::from($data['status']);
        $this->workflow->move($application, $to, $to === AdmissionStatus::UnderReview ? null : $data['message'], $this->user($request));

        return back()->with('success', __('The family sees this when they check their application.'));
    }

    public function accept(Request $request, AdmissionApplication $application, AdmissionConversion $conversion): RedirectResponse
    {
        Gate::authorize('update', $application);
        Gate::authorize('create', Student::class);
        $data = $request->validate(['student_id' => ['nullable', 'integer'], 'different' => ['nullable', 'boolean']]);
        $student = $conversion->accept($application, $this->user($request), isset($data['student_id']) ? (int) $data['student_id'] : null, (bool) ($data['different'] ?? false));
        abort_if($student->trashed(), 404);

        return $student->status === 'pending_admission'
            ? to_route('admin.admission.create', ['student_id' => $student->id])->with('success', __('Accepted. Choose the class and finish the admission here.'))
            : to_route('admin.admission-applications.show', $application);
    }

    public function confirm(Request $request, AdmissionApplication $application): RedirectResponse
    {
        Gate::authorize('update', $application);
        $this->workflow->confirm($application, $this->user($request));

        return back()->with('success', __('The admission is confirmed.'));
    }

    /** Sends a message that failed, or that was skipped before the channel was set up. */
    public function resend(AdmissionApplication $application, AdmissionMessage $message): RedirectResponse
    {
        Gate::authorize('update', $application);
        abort_unless($message->admission_application_id === $application->id, 404);
        if (! DeliverAdmissionMessage::ready($message->channel)) {
            throw ValidationException::withMessages(['message' => __('This channel is not set up on the server yet.')]);
        }
        // Only one of two clicks finds it unsent.
        $changed = AdmissionMessage::query()->whereKey($message->id)->whereIn('status', ['failed', 'skipped'])->whereNotNull('recipient')
            ->update(['status' => 'queued', 'error' => null]);
        if ($changed === 1) {
            DeliverAdmissionMessage::dispatch((int) $message->tenant_id, $message->id);
        } elseif ($message->fresh()?->status !== 'queued') {
            throw ValidationException::withMessages(['message' => __('This message cannot be sent again.')]);
        }

        return back()->with('success', __('The message is being sent again.'));
    }

    public function print(AdmissionApplication $application): View
    {
        Gate::authorize('view', $application);

        return view('documents.admission-application', [
            'locale' => app()->getLocale(),
            'institutionName' => $this->tenant()->name,
            'application' => $application->loadMissing(['academicSession', 'department']),
            'sections' => $this->form->read($application),
        ]);
    }

    /** Opens or closes the form on the website. */
    public function toggle(Request $request): RedirectResponse
    {
        $open = $request->validate(['open' => ['required', 'boolean']])['open'];
        $this->tenant()->forceFill(['admissions_open' => $open])->save();

        return back()->with('success', $open ? __('Families can now apply online.') : __('Online admission is closed.'));
    }

    /** @param  array<string, mixed>  $values */
    private function formPage(Request $request, ?AdmissionApplication $application, array $values, ?ContactInquiry $inquiry = null): Response
    {
        $user = $this->user($request);

        return Inertia::render('admin/admission-application-form', [
            'application' => $application === null ? null : [
                'id' => $application->id, 'number' => $application->admission_number, 'draft' => $application->stage() === AdmissionStatus::Draft,
            ],
            'sections' => $this->form->present(AdmissionForm::OFFICE, $user),
            // Papers of a saved application are added on its own page.
            'documents' => $application !== null ? [] : $this->documents->offered(),
            'values' => $values,
            'custom' => (object) ($application->custom_fields ?? []),
            'inquiry' => $inquiry === null ? null : ['id' => $inquiry->id, 'name' => $inquiry->getAttribute('name'), 'message' => $inquiry->getAttribute('message')],
        ]);
    }

    /** @return array{documents: array<int|string, mixed>, files: array<string, mixed>} */
    private function files(Request $request): array
    {
        return ['documents' => (array) $request->file('documents', []), 'files' => (array) $request->file('files', [])];
    }

    /** The branch every application of this person belongs to, or null for one who works for all. */
    private function branchOfWriter(User $user): ?int
    {
        $limit = $this->access->branchLimit($user);
        abort_if($limit === 0, 403);

        return $limit;
    }

    /** @return array{open: bool, website_open: bool, url: string|null, reason: string|null} */
    private function online(): array
    {
        $madrasa = $this->tenant();

        return [
            'open' => $madrasa->admissions_open,
            'website_open' => PublicTenant::isOpen($madrasa),
            'url' => $madrasa->slug === null ? null : route('madrasa-site.apply', ['site' => $madrasa->slug]),
            'reason' => $this->options->closedBecause($madrasa),
        ];
    }

    /** @return Builder<AdmissionApplication> */
    private function visible(User $user): Builder
    {
        $branch = $this->access->branchLimit($user);

        return AdmissionApplication::query()->when($branch !== null, fn (Builder $query) => $query->where('admission_applications.branch_id', $branch));
    }

    /** @return list<array{id: int, name: string}> */
    private function departments(): array
    {
        return array_values($this->options->departments(office: true)
            ->map(fn (AdmissionDepartment $item): array => ['id' => $item->id, 'name' => $item->localName()])->all());
    }

    /** @return list<array{id: int, name: string}> Empty for someone who works in one branch. */
    private function branches(User $user): array
    {
        return $this->access->branchLimit($user) !== null ? [] : array_values($this->options->branches(office: true)
            ->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all());
    }
}
