<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Http\Requests\Student\ProfilePhotoRequest;
use App\Models\Branch;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Services\IdCards;
use App\Services\ProfilePhoto;
use App\Services\StudentAccountProvisioner;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A student's own profile. The record is kept by the office and only shown
 * here; the student changes their login account and its photo.
 */
class ProfileController extends Controller
{
    public function __construct(
        private readonly StudentAccountProvisioner $accounts,
        private readonly IdCards $cards,
    ) {}

    public function show(Request $request, TenantContext $context): Response
    {
        return $this->page($request, $context, $request->query('view') === 'account' ? 'account' : 'details');
    }

    /** The ID card has its own address, because it has its own place in the menu. */
    public function idCard(Request $request, TenantContext $context): Response
    {
        return $this->page($request, $context, 'card');
    }

    /** @param  'details'|'card'|'account'  $view */
    private function page(Request $request, TenantContext $context, string $view): Response
    {
        $tenant = $context->current();
        abort_unless($tenant instanceof Tenant, 403);
        $student = $this->accounts->ensureStudentRecord($request->user(), $tenant, $context);

        return Inertia::render('student/profile', [
            'view' => $view,
            'student' => fn (): array => $this->record($student),
            'guardians' => fn (): array => $view === 'details' ? $this->guardians($student) : [],
            'classes' => fn (): array => $view === 'details' ? $this->classes($student) : [],
            'card' => fn (): ?array => $view === 'card' ? $this->cards->forStudent($tenant, $student) : null,
            'school' => [...$this->cards->school($tenant), 'email' => $tenant->contact_email],
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->saveDetails();

        return to_route('student.profile', ['view' => 'account'])->with('success', __('Profile updated.'));
    }

    public function storePhoto(ProfilePhotoRequest $request, ProfilePhoto $photo): RedirectResponse
    {
        $photo->replace($request->user(), $request->file('photo'), 'photo');

        return back()->with('success', __('Your photo was saved.'));
    }

    public function destroyPhoto(Request $request, ProfilePhoto $photo): RedirectResponse
    {
        $photo->remove($request->user());

        return back()->with('success', __('Your photo was removed.'));
    }

    /** @return array<string, string|null> */
    private function record(Student $student): array
    {
        return [
            'name' => $student->name,
            'status' => $student->status,
            'photo' => $student->photoUrl(),
            'admissionNumber' => $student->admission_number ?? $student->registration_number,
            'rollNumber' => $student->roll_number,
            'admissionDate' => $student->admission_date?->toDateString(),
            'className' => $student->class?->name,
            'sectionName' => $student->section?->name,
            'sessionName' => $student->academicSession?->name ?? $student->academic_year ?? $student->session,
            'branchName' => $student->branch_id === null ? null : Branch::query()
                ->where('tenant_id', $student->tenant_id)->whereKey($student->branch_id)->value('name'),
            'fatherName' => $student->father_name,
            'dateOfBirth' => $student->date_of_birth?->toDateString(),
            'gender' => $student->gender,
            'bloodGroup' => $student->blood_group,
            'phone' => $student->phone,
            'address' => $student->address,
            'city' => $student->city,
            'emergencyContact' => $student->emergency_contact,
        ];
    }

    /** @return list<array<string, mixed>> How to reach them. Identity card numbers and work stay with the office. */
    private function guardians(Student $student): array
    {
        return array_values($student->guardians()->orderByDesc('is_primary')->orderBy('id')->get()
            ->map(fn (StudentGuardian $guardian): array => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'relationship' => $guardian->relationship,
                'phone' => $guardian->phone,
                'isPrimary' => $guardian->is_primary,
            ])->all());
    }

    /** @return list<array<string, mixed>> The classes so far, the latest first. */
    private function classes(Student $student): array
    {
        return array_values($student->enrollments()->with(['class:id,name', 'section:id,name', 'academicSession:id,name'])
            ->orderByDesc('started_at')->orderByDesc('id')->get()
            ->map(fn (StudentEnrollment $enrollment): array => [
                'id' => $enrollment->id,
                'session' => $enrollment->academicSession->name ?? $enrollment->academic_year,
                'class' => $enrollment->class?->name,
                'section' => $enrollment->section?->name,
                'status' => $enrollment->status,
                'from' => $enrollment->started_at->toDateString(),
                'to' => $enrollment->ended_at?->toDateString(),
            ])->all());
    }
}
