<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Tenant;
use App\Services\Attendance\ParentReports;
use App\Support\Homepage\PublicTenant;
use App\Support\PdfWriter;
use App\Tenancy\MadrasaHost;
use App\Tenancy\PlatformDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The report a parent opens from a message, without an account. The signature of
 * the link is the key: it names one student and one period, and it expires.
 */
class SharedAttendanceReportController extends Controller
{
    public function __invoke(Request $request, int $student, string $kind, string $from): Response
    {
        // The madrasa is part of the signed link. Links from before that are all of students in the shared database.
        $madrasa = $request->integer('madrasa') ?: PlatformDatabase::table('students')->where('id', $student)->value('tenant_id');
        $tenant = $madrasa === null ? null : Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->find((int) $madrasa);
        abort_if($tenant === null || ! MadrasaHost::allows($tenant->id), 404);

        return PublicTenant::run($tenant, function () use ($request, $student, $tenant, $kind, $from): Response {
            $record = Student::query()->where('status', 'active')->findOrFail($student);
            app()->setLocale((string) ($tenant->default_locale ?: app()->getLocale()));
            $reports = app(ParentReports::class);
            $record->load(['class:id,name,tenant_id', 'section:id,name,tenant_id']);
            // Both days of a time of its own are part of the signed link.
            $period = $reports->period($kind, $from, $request->string('to', $from)->toString());
            $answer = $request->input('format') === 'pdf'
                ? PdfWriter::answer($reports->file($record, $period), ParentReports::fileName($record, $period))
                : $reports->print(collect([$record]), $period);
            // Not for search engines, and the address is not passed on to other sites.
            $answer->headers->add(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);

            return $answer;
        });
    }
}
