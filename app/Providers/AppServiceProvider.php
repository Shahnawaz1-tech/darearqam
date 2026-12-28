<?php

namespace App\Providers;

use App\Models\AcademicSession;
use App\Models\AdmissionDepartment;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Exam;
use App\Models\HifzLog;
use App\Models\Homework;
use App\Models\MadrasaClass;
use App\Models\Notice;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\StudentFeeInvoice;
use App\Models\Subject;
use App\Models\Syllabus;
use App\Models\SyllabusTarget;
use App\Models\TeachingHoliday;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\AcademicSessionPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\BranchPolicy;
use App\Policies\ClassPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\ExamPolicy;
use App\Policies\FeePolicy;
use App\Policies\HifzPolicy;
use App\Policies\HomeworkPolicy;
use App\Policies\NoticePolicy;
use App\Policies\StaffAttendancePolicy;
use App\Policies\StaffPolicy;
use App\Policies\StudentPolicy;
use App\Policies\SubjectPolicy;
use App\Policies\SyllabusPlanPolicy;
use App\Policies\SyllabusPolicy;
use App\Policies\TeachingHolidayPolicy;
use App\Policies\TenantPolicy;
use App\Services\ServerWatch;
use App\Services\SubscriptionSettings;
use App\Support\Admissions\ApplicationRules;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(SubscriptionSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerPolicies();
        // The address /up is for a service outside, which notices when this whole server is gone.
        Event::listen(DiagnosingHealth::class, fn () => app(ServerWatch::class)->mustBeWell());
        Gate::define('review-registrations', function (User $user): bool {
            $tenant = app(TenantContext::class)->current();

            return $tenant !== null && $user->tenants()
                ->whereKey($tenant->getKey())
                // A registration has no branch yet, so branch admins do not review it.
                ->wherePivotIn('role', [Tenant::ROLE_OWNER, Tenant::ROLE_ADMIN, Tenant::ROLE_STAFF, Tenant::ROLE_MEMBER])
                ->exists();
        });
        // Many families share one mobile-network address, so the number itself is limited too.
        RateLimiter::for('admission-apply', fn (Request $request): Limit => Limit::perHour(30)->by('apply|'.$request->ip()));
        RateLimiter::for('admission-status', fn (Request $request): array => [
            Limit::perMinute(10)->by('status|'.$request->ip()),
            Limit::perHour(10)->by('status|'.hash('sha256', ApplicationRules::plainNumber((string) $request->input('number', '')).'|'.$request->route('site'))),
        ]);
        // All phones of a madrasa can share one address in the morning, so every device has a limit of its own.
        RateLimiter::for('offline-sync', fn (Request $request): array => [
            Limit::perMinute(30)->by('offline|'.hash('sha256', json_encode($request->input('device_token')) ?: '')),
            Limit::perMinute(300)->by('offline|'.$request->ip()),
        ]);
        RateLimiter::for('result-roll', function (Request $request): array {
            $roll = mb_strtolower(trim((string) $request->input('roll', '')));
            // Two madrasas can use the same roll number.
            $key = hash('sha256', $roll.'|'.$request->route('site'));

            return [Limit::perMinute(10)->by($key)];
        });
    }

    /**
     * Register authorization policies.
     */
    protected function registerPolicies(): void
    {
        // Existing policies
        Gate::policy(Student::class, StudentPolicy::class);
        Gate::policy(HifzLog::class, HifzPolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(Homework::class, HomeworkPolicy::class);

        // New policies for Phase 3
        Gate::policy(MadrasaClass::class, ClassPolicy::class);
        Gate::policy(User::class, StaffPolicy::class);
        Gate::policy(Exam::class, ExamPolicy::class);
        Gate::policy(StudentFeeInvoice::class, FeePolicy::class);
        Gate::policy(Notice::class, NoticePolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(StaffAttendance::class, StaffAttendancePolicy::class);
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(AcademicSession::class, AcademicSessionPolicy::class);
        Gate::policy(AdmissionDepartment::class, DepartmentPolicy::class);
        Gate::policy(SyllabusTarget::class, SyllabusPolicy::class);
        Gate::policy(Syllabus::class, SyllabusPlanPolicy::class);
        Gate::policy(TeachingHoliday::class, TeachingHolidayPolicy::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
