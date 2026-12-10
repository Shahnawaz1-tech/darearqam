<?php

namespace App\Http\Controllers;

use App\Models\CertificateVerificationLog;
use App\Models\AttendanceQrCredential;
use App\Models\Student;
use App\Models\StudentCertificate;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentVerificationController extends Controller
{
    public function certificate(Request $request, string $token): View
    {
        $certificate = StudentCertificate::with(['student.class', 'student.academicSession'])
            ->where('verification_token', $token)
            ->firstOrFail();

        CertificateVerificationLog::create([
            'tenant_id' => $certificate->tenant_id,
            'certificate_id' => $certificate->id,
            'ip_hash' => hash('sha256', $request->ip()),
            'user_agent_hash' => hash('sha256', (string) $request->userAgent()),
        ]);

        return view('documents.verify-certificate', [
            'certificate' => $certificate,
        ]);
    }

    public function idCard(Request $request, string $token): View
    {
        $credential = AttendanceQrCredential::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->firstOrFail();

        abort_unless($credential->subject_type === 'student', 404);
        $student = Student::query()
            ->with(['class:id,name', 'academicSession:id,name'])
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
