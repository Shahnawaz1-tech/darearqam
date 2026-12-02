<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerPolicies();
    }

    /**
     * Register authorization policies.
     */
    protected function registerPolicies(): void
    {
        // Existing policies
        Gate::policy(\App\Models\Student::class, \App\Policies\StudentPolicy::class);
        Gate::policy(\App\Models\Attendance::class, \App\Policies\AttendancePolicy::class);
        Gate::policy(\App\Models\Homework::class, \App\Policies\HomeworkPolicy::class);

        // New policies for Phase 3
        Gate::policy(\App\Models\MadrasaClass::class, \App\Policies\ClassPolicy::class);
        Gate::policy(\App\Models\User::class, \App\Policies\StaffPolicy::class);
        Gate::policy(\App\Models\Exam::class, \App\Policies\ExamPolicy::class);
        Gate::policy(\App\Models\Fee::class, \App\Policies\FeePolicy::class);
        Gate::policy(\App\Models\Notice::class, \App\Policies\NoticePolicy::class);
        Gate::policy(\App\Models\Branch::class, \App\Policies\BranchPolicy::class);
        Gate::policy(\App\Models\StaffAttendance::class, \App\Policies\StaffAttendancePolicy::class);
        Gate::policy(\App\Models\Tenant::class, \App\Policies\TenantPolicy::class);
        Gate::policy(\App\Models\Subject::class, \App\Policies\SubjectPolicy::class);
        Gate::policy(\App\Models\AcademicSession::class, \App\Policies\AcademicSessionPolicy::class);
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
