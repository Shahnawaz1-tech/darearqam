<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AttendanceQrCredential;
use App\Models\CertificateVerificationLog;
use App\Models\MadrasaClass;
use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\Tenant;
use App\Tenancy\MadrasaHost;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DocumentVerificationController extends Controller
{
    public function certificate(Request $request, string $token): Response
    {
        $certificate = strlen($token) === 64 && ctype_alnum($token)
            ? StudentCertificate::withoutGlobalScope(TenantScope::class)->where('verification_token', $token)->first()
            : null;

        // A madrasa's own address answers only for its own papers.
        if (! $certificate instanceof StudentCertificate || ! MadrasaHost::allows((int) $certificate->tenant_id)) {
            return response()->view('documents.verify-certificate', [
                'status' => 'invalid', 'certificate' => null, 'student' => null,
                'tenant' => null, 'className' => null, 'sessionName' => null,
            ], 404);
        }

        $tenant = Tenant::query()->find($certificate->tenant_id);
        $student = Student::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $certificate->tenant_id)
            ->whereKey($certificate->student_id)
            ->first();

        if ($tenant === null || $student === null) {
            return response()->view('documents.verify-certificate', [
                'status' => 'invalid', 'certificate' => null, 'student' => null,
                'tenant' => null, 'className' => null, 'sessionName' => null,
            ], 404);
        }

        $className = $student->class_id
            ? MadrasaClass::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->whereKey($student->class_id)->value('name')
            : null;
        $sessionName = $student->academic_session_id
            ? AcademicSession::withoutGlobalScope(TenantScope::class)->where('tenant_id', $tenant->id)->whereKey($student->academic_session_id)->value('name')
            : ($student->academic_year ?: $student->session);

        try {
            DB::table((new CertificateVerificationLog)->getTable())->insert([
                'tenant_id' => $tenant->id,
                'certificate_id' => $certificate->id,
                'ip_hash' => hash('sha256', (string) $request->ip()),
                'user_agent_hash' => hash('sha256', (string) $request->userAgent()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            report($exception);
        }

        return response()->view('documents.verify-certificate', [
            'status' => 'valid',
            'certificate' => $certificate,
            'student' => $student,
            'tenant' => $tenant,
            'className' => $className,
            'sessionName' => $sessionName,
        ]);
    }

    public function idCard(Request $request, string $token): View
    {
        $credential = AttendanceQrCredential::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->firstOrFail();

        abort_unless($credential->subject_type === 'student' && MadrasaHost::allows((int) $credential->tenant_id), 404);
        // The visitor has no active madrasa, so the card's own madrasa is applied by hand.
        $inCardTenant = fn ($query) => $query->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $credential->tenant_id);
        $student = Student::withoutGlobalScope(TenantScope::class)
            ->with([
                'class' => fn ($query) => $inCardTenant($query)->select('id', 'name'),
                'academicSession' => fn ($query) => $inCardTenant($query)->select('id', 'name'),
            ])
            ->where('tenant_id', $credential->tenant_id)
            ->whereKey($credential->subject_id)
            ->where('status', 'active')
            ->firstOrFail();

        return view('documents.verify-id-card', [
            'student' => $student,
            'tenantName' => Tenant::find($credential->tenant_id)?->name,
        ]);
    }
}
