<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\Branch;
use App\Models\ExamSubject;
use App\Models\FeeStructure;
use App\Models\MadrasaClass;
use App\Models\PaymentAccount;
use App\Models\StudentSection;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\Tenant;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Attendance\AlertSettings;
use App\Services\Attendance\AttendanceSettings;
use App\Services\HomepageSettings;
use App\Services\Syllabus\SyllabusSettings;
use App\Services\WhatsAppAccount;
use App\Support\Homepage\PublicTenant;
use App\Support\ResultRules;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of the settings: every setting of the madrasa, and how it stands now. */
class SettingsController extends Controller
{
    public function __invoke(
        TenantContext $context,
        HomepageSettings $website,
        AttendanceSettings $attendance,
        AlertSettings $alerts,
        SyllabusSettings $syllabus,
        WhatsAppAccount $whatsApp,
    ): Response {
        Gate::authorize('update', Tenant::class);
        $madrasa = $context->current();
        abort_unless($madrasa instanceof Tenant, 403);
        $madrasa->loadMissing('plan');
        $notices = $alerts->all();

        return Inertia::render('admin/settings/index', [
            'missing' => $this->missing($madrasa, $website),
            'now' => [
                'city' => $madrasa->city,
                'branches' => Branch::query()->where('is_active', true)->count(),
                'plan' => [
                    'name' => $madrasa->plan?->name,
                    'state' => $madrasa->accessState(),
                    'trial' => (bool) $madrasa->is_trial,
                    'ends_on' => $madrasa->access_ends_on?->toDateString(),
                ],
                'website' => PublicTenant::isOpen($madrasa),
                'users' => $madrasa->users()->count(),
                'waiting' => User::query()->where('registration_tenant_id', $madrasa->id)->where('registration_status', 'pending')->count(),
                'session' => AcademicSession::query()->current()->value('name'),
                'departments' => AdmissionDepartment::query()->where('is_active', true)->count(),
                'classes' => MadrasaClass::query()->active()->count(),
                'sections' => StudentSection::query()->where('is_active', true)->whereHas('class', fn (Builder $class) => $class->where('is_active', true))->count(),
                'subjects' => Subject::query()->active()->count(),
                'teachers' => TeacherAssignment::query()->whereNull('ended_on')->distinct()->count('user_id'),
                'lessons' => TimetableSlot::query()->count(),
                'papers' => ExamSubject::query()->whereDate('date', '>=', $context->today()->toDateString())->count(),
                'admissions' => (bool) $madrasa->admissions_open,
                'grades' => count(ResultRules::from($madrasa->result_settings)['grades']),
                'times' => count($attendance->sessions()),
                'alerts' => $notices['enabled'] ? count($alerts->channels()) : 0,
                'whatsapp' => $whatsApp->ready('alert'),
                'working_days' => count($syllabus->all()['working_days']),
                'fees' => FeeStructure::query()->where('is_active', true)->count(),
                'accounts' => PaymentAccount::query()->count(),
                'due_day' => $madrasa->financeSetting('due_day'),
            ],
        ]);
    }

    /** @return list<string> What parents and staff would look for and is not filled in. */
    private function missing(Tenant $madrasa, HomepageSettings $website): array
    {
        $prayer = $website->get()['prayer'];

        return array_keys(array_filter([
            'logo' => $madrasa->logo_path === null,
            'phone' => blank($madrasa->contact_phone),
            'address' => blank($madrasa->address),
            'city' => blank($madrasa->city),
            'prayer' => $prayer['latitude'] === null || $prayer['longitude'] === null,
        ]));
    }
}
