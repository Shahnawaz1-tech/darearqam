<?php

namespace App\Http\Controllers;

use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\Attendance\ParentReports;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report a parent opens from a message, without an account. The signature of
 * the link is the key: it names one student and one period, and it expires.
 */
class SharedAttendanceReportController extends Controller
{
    public function __invoke(int $student, string $kind, string $from): Response
    {
        $record = Student::withoutGlobalScope(TenantScope::class)->where('status', 'active')->find($student);
        $tenant = $record === null ? null : Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->find($record->tenant_id);
        abort_if($record === null || $tenant === null || ! MadrasaHost::allows($tenant->id), 404);

        return PublicTenant::run($tenant, function () use ($record, $tenant, $kind, $from): Response {
            app()->setLocale((string) ($tenant->default_locale ?: app()->getLocale()));
            $reports = app(ParentReports::class);
            $record->load(['class:id,name,tenant_id', 'section:id,name,tenant_id']);
            $answer = $reports->print(collect([$record]), $reports->period($kind, $from));
            // Not for search engines, and the address is not passed on to other sites.
            $answer->headers->add(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);

            return $answer;
        });
    }
}
