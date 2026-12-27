<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\AttendanceQrCredential;
use App\Models\CertificateVerificationLog;
use App\Models\MadrasaClass;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\Tenant;
use App\Services\MadrasaCodes;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\MadrasaHost;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class DocumentVerificationController extends Controller
{
    public function __construct(private readonly MadrasaCodes $codes) {}

    public function certificate(Request $request, string $token): Response
    {
        $tenant = strlen($token) === 64 && ctype_alnum($token)
            ? $this->codes->madrasa(MadrasaCodes::CERTIFICATE, $token)
            : null;

        // A madrasa's own address answers only for its own papers.
        return $tenant === null || ! MadrasaHost::allows($tenant->id)
            ? $this->unknownCertificate()
            : PublicTenant::run($tenant, fn (): Response => $this->showCertificate($request, $tenant, $token));
    }

    private function showCertificate(Request $request, Tenant $tenant, string $token): Response
    {
        $certificate = StudentCertificate::query()->where('verification_token', $token)->first();
        $student = $certificate === null ? null : Student::query()->find($certificate->student_id);

        if ($certificate === null || $student === null) {
            return $this->unknownCertificate();
        }

        $className = $student->class_id
            ? MadrasaClass::query()->whereKey($student->class_id)->value('name')
            : null;
        $sessionName = $student->academic_session_id
            ? AcademicSession::query()->whereKey($student->academic_session_id)->value('name')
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

    private function unknownCertificate(): Response
    {
        return response()->view('documents.verify-certificate', [
            'status' => 'invalid', 'certificate' => null, 'student' => null,
            'tenant' => null, 'className' => null, 'sessionName' => null,
        ], 404);
    }

    public function idCard(string $token): Response
    {
        $tenant = $this->codes->madrasa(MadrasaCodes::CARD, $token);
        abort_if($tenant === null || ! MadrasaHost::allows($tenant->id), 404);

        return PublicTenant::run($tenant, function () use ($tenant, $token): Response {
            $credential = AttendanceQrCredential::query()->where('tenant_id', $tenant->id)
                ->where('token_hash', hash('sha256', $token))
                ->where('is_active', true)
                ->firstOrFail();
            abort_unless($credential->subject_type === 'student', 404);

            return response()->view('documents.verify-id-card', [
                'student' => Student::query()->with(['class:id,name', 'academicSession:id,name'])
                    ->where('status', 'active')->findOrFail($credential->subject_id),
                'tenantName' => $tenant->name,
            ]);
        });
    }
}
