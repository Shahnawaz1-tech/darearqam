<?php

use App\Models\AdmissionApplication;
use App\Models\AdmissionInterview;
use App\Models\Branch;
use App\Models\Hostel;
use App\Models\HostelResidency;
use App\Models\HostelRoom;
use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Models\LibraryLibrarian;
use App\Models\LibraryLoan;
use App\Models\SalaryPerson;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\Tenant;
use App\Models\User;
use App\Support\NavigationPermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;

/*
 * The menu in resources/js/lib/navigation.ts shows a link when the user has
 * its permission. These tests open each link as each role, so a permission can
 * never drift away from what its page allows.
 */

/** Permission => the pages the menu links to with it. */
const MENU = [
    'admin.dashboard' => ['/admin/dashboard', '/admin/reports', '/admin/documents/result-cards', '/admin/documents/fee-vouchers', '/admin/documents/fee-receipts', '/admin/documents/student-reports', '/admin/documents/certificates'],
    'staff.dashboard' => ['/staff/dashboard', '/teacher/attendance', '/staff/attendance', '/teacher/timetable', '/teacher/homework', '/teacher/leave-requests', '/teacher/messages', '/teacher/discussions', '/teacher/class-diary', '/teacher/remarks', '/teacher/classes', '/teacher/subjects', '/teacher/performance', '/teacher/notices', '/teacher/miqdar/teach', '/teacher/hifz', '/staff/id-card'],
    'student.portal' => ['/student/dashboard', '/student/courses', '/student/timetable', '/student/homework', '/student/attendance', '/student/leave-requests', '/student/discussions', '/student/class-diary', '/student/remarks', '/student/id-card', '/student/results', '/student/fees', '/student/notices', '/student/profile'],
    'parent.dashboard' => ['/parent/dashboard'],
    'admission.manage' => ['/admin/admission', '/admin/hifz', '/admin/admissions', '/admin/admissions/reports', '/admin/admission-applications'],
    'admission.examine' => ['/admission-meetings'],
    'students.view' => ['/admin/students'],
    'sessions.view' => ['/admin/academic-sessions'],
    'classes.view' => ['/admin/academics', '/admin/academics/reports', '/admin/departments', '/admin/classes', '/admin/sections', '/admin/subjects', '/admin/teacher-assignments', '/admin/enrollments', '/admin/promotions', '/admin/timetable', '/admin/homework', '/admin/leave-requests', '/admin/messages', '/admin/discussions', '/admin/class-diary', '/admin/remarks'],
    'syllabus.admin' => ['/admin/syllabus', '/admin/miqdar/dashboard'],
    'syllabus.teacher' => ['/teacher/syllabus'],
    'syllabus.operator' => ['/operator/syllabus'],
    'miqdar.read' => ['/operator/miqdar/dashboard'],
    'attendance.view' => ['/admin/attendance', '/admin/attendance/dashboard', '/admin/attendance/parent-reports', '/admin/attendance/id-cards'],
    'attendance.scan' => ['/attendance/scan'],
    'exams.manage' => ['/admin/exams', '/admin/exam-timetable', '/admin/rechecks', '/admin/wifaq'],
    'exams.teach' => ['/teacher/exams', '/teacher/rechecks'],
    'fees.view' => ['/admin/fees', '/admin/fees/setup', '/admin/fees/defaulters'],
    'money.record' => ['/admin/expenses', '/admin/salaries', '/admin/donations', '/admin/cash-book'],
    'salary.own' => ['/my/salary'],
    'staff.view' => ['/admin/staff'],
    'notices.manage' => ['/admin/notices', '/admin/contact-inquiries'],
    'homepage.manage' => ['/admin/homepage'],
    'branding.update' => ['/admin/settings', '/admin/settings/madrasa', '/admin/settings/attendance-alerts'],
    'branches.manage' => ['/admin/branches'],
    'plan.view' => ['/admin/plan'],
    'users.manage' => ['/admin/users'],
    'registrations.review' => ['/admin/user-approvals'],
    'offline.prepare' => ['/offline/setup'],
    'hostel.work' => ['/hostel'],
    'hostel.own' => ['/my/hostel'],
    'library.work' => ['/library', '/library/loans'],
    'library.own' => ['/my/library'],
];

/**
 * What each role may do and the menu it sees. The frontend tests build the
 * menu from the same file, so the two sides cannot drift apart.
 *
 * @return array{can: list<string>, menu: array<string, list<string>>}
 */
function menuOf(string $role): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/navigation.json')), true, flags: JSON_THROW_ON_ERROR)[$role];
}

/** @return array{0: User, 1: Tenant} */
function menuUser(string $role): array
{
    $madrasa = Tenant::create(['name' => 'Menu Madrasa']);
    $user = User::factory()->create();
    $madrasa->users()->attach($user, ['role' => $role]);
    $branch = Branch::query()->create(['tenant_id' => $madrasa->id, 'name' => 'City']);

    if ($role === Tenant::ROLE_BRANCH_ADMIN) {
        giveBranch($user, $branch);
    }
    if ($role === Tenant::ROLE_STUDENT) {
        app(TenantContext::class)->initialize($user->tenants()->get(), $madrasa);
        $student = new Student(['name' => 'Bilal', 'status' => 'active']);
        $student->forceFill(['tenant_id' => $madrasa->id, 'user_id' => $user->id])->save();
    }

    if (! in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true)) {
        app(TenantContext::class)->initialize($user->tenants()->get(), $madrasa);
        (new SalaryPerson(['name' => 'Paid here', 'monthly_amount' => 100]))->forceFill(['tenant_id' => $madrasa->id, 'user_id' => $user->id])->save();
    }

    giveSomethingToShow($user, $madrasa, $role);

    return [$user->fresh(), $madrasa];
}

/** A hostel stay, a lent book and a planned interview, so the pages that show only then are checked too. */
function giveSomethingToShow(User $user, Tenant $madrasa, string $role): void
{
    app(TenantContext::class)->initialize($user->tenants()->get(), $madrasa);
    $staffSide = ! in_array($role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true);
    $student = $role === Tenant::ROLE_STUDENT
        ? Student::query()->where('user_id', $user->id)->firstOrFail()
        : Student::create(['name' => 'Resident', 'status' => 'active']);
    if ($role === Tenant::ROLE_PARENT) {
        StudentGuardian::create(['student_id' => $student->id, 'user_id' => $user->id, 'name' => 'Father', 'relationship' => 'father']);
    }
    $hostel = Hostel::create(['name' => 'Boys', 'gender' => 'male', 'warden_id' => $staffSide ? $user->id : null]);
    $room = HostelRoom::create(['hostel_id' => $hostel->id, 'name' => '1', 'beds' => 2]);
    HostelResidency::create(['hostel_id' => $hostel->id, 'room_id' => $room->id, 'student_id' => $student->id, 'joined_on' => '2026-01-01', 'current_key' => $student->id]);

    $book = LibraryBook::create(['title' => 'Nahw Meer']);
    $copy = LibraryCopy::create(['book_id' => $book->id, 'number' => 'K-1', 'status' => 'available']);
    LibraryLoan::create([
        'copy_id' => $copy->id, 'open_key' => $copy->id, 'borrower_name' => $user->name, 'borrowed_on' => '2026-01-01', 'due_on' => '2026-01-15',
        'user_id' => $staffSide ? $user->id : null, 'student_id' => $staffSide ? null : $student->id,
    ]);
    if ($staffSide) {
        LibraryLibrarian::create(['user_id' => $user->id]);
        $application = (new AdmissionApplication)->forceFill(['tenant_id' => $madrasa->id, 'admission_number' => 'A-1', 'status' => 'interview_scheduled', 'student_name' => 'New child']);
        $application->save();
        (new AdmissionInterview)->forceFill(['tenant_id' => $madrasa->id, 'admission_application_id' => $application->id, 'interviewer_id' => $user->id, 'scheduled_on' => '2026-01-01'])->save();
    }
}

test('every menu link opens for the roles that see it', function (string $role) {
    [$user, $madrasa] = menuUser($role);
    $memberships = $user->tenants()->get();
    app(TenantContext::class)->initialize($memberships, $memberships->first());
    $can = app(NavigationPermissions::class)->for($user);

    expect(array_keys(array_filter($can)))->toEqualCanonicalizing(menuOf($role)['can']);

    $pages = collect(MENU)->filter(fn (array $pages, string $permission) => $can[$permission] ?? false)->flatten()
        ->merge(collect(menuOf($role)['menu'])->flatten()->map(fn (string $link) => Str::before($link, '#')))
        ->unique();
    $refused = [];
    foreach ($pages as $page) {
        $status = $this->actingAs($user)->withSession(['current_tenant_id' => $madrasa->id])->get($page)->baseResponse->getStatusCode();
        if ($status !== 200) {
            $refused[] = "{$page} ({$status})";
        }
    }

    expect($refused)->toBe([]);
})->with([
    Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_BRANCH_ADMIN, Tenant::ROLE_ACCOUNTANT,
    Tenant::ROLE_COMPUTER_OPERATOR, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER, Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT,
]);

test('the menu file only uses links that are checked here', function () {
    $menu = file_get_contents(resource_path('js/lib/navigation.ts'));
    preg_match_all("/requires: \[([^\]]*)\]/", $menu, $matches);
    preg_match_all("/'([^']+)'/", implode(',', $matches[1]), $permissions);

    expect(array_values(array_diff(array_unique($permissions[1]), array_keys(MENU), ['platform.view', 'platform.manage', 'platform.money', 'platform.help', 'madrasa.member'])))->toBe([]);
});

test('a branch admin is not offered registrations, and nobody of a madrasa gets the platform menu', function () {
    [$branchAdmin] = menuUser(Tenant::ROLE_BRANCH_ADMIN);
    $memberships = $branchAdmin->tenants()->get();
    app(TenantContext::class)->initialize($memberships, $memberships->first());
    $can = app(NavigationPermissions::class)->for($branchAdmin);

    expect($can['registrations.review'])->toBeFalse()
        ->and($can['branches.manage'])->toBeFalse()
        ->and($can['madrasa.member'])->toBeTrue()
        ->and($can)->not->toHaveKeys(['platform.view', 'platform.manage']);
});
