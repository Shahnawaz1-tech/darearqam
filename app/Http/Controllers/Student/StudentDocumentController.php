<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Result;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\AttendanceQrCredentialService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentDocumentController extends Controller
{
    public function profile(TenantContext $tenantContext, AttendanceQrCredentialService $credentials): InertiaResponse
    {
        $student = $this->student();
        $tenant = $tenantContext->current();
        abort_unless($tenant instanceof Tenant && (int) $student->tenant_id === (int) $tenant->id, 403);
        $enrollment = $student->enrollments()
            ->where('status', 'active')
            ->with(['class:id,name', 'section:id,name', 'academicSession:id,name'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
        $qrCredential = $credentials->issue((int) $tenant->id, 'student', (int) $student->id);

        return Inertia::render('student/profile', [
            'idCard' => [
                'schoolName' => $tenant->name,
                'studentName' => $student->name,
                'admissionNumber' => $student->admission_number ?? $student->registration_number,
                'rollNumber' => $student->roll_number,
                'className' => $enrollment?->class?->name ?? $student->class?->name,
                'sectionName' => $enrollment?->section?->name ?? $student->section?->name,
                'sessionName' => $enrollment?->academicSession?->name ?? $student->academicSession?->name ?? $student->academic_year ?? $student->session,
                'photoUrl' => $student->photo ? route('student-files.students.photo', $student) : null,
                'downloadUrl' => route('student.id-card'),
                'qrSvg' => $credentials->svg($credentials->token($qrCredential)),
                'checkInUrl' => route('student.attendance.check-in'),
            ],
        ]);
    }

    public function idCard(TenantContext $tenantContext, AttendanceQrCredentialService $credentials): StreamedResponse
    {
        $student = $this->student();
        $tenant = $tenantContext->current();
        abort_unless($tenant instanceof Tenant && (int) $student->tenant_id === (int) $tenant->id, 403);
        $enrollment = $student->enrollments()
            ->where('status', 'active')
            ->with(['class:id,name', 'section:id,name', 'academicSession:id,name'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();

        $credential = $credentials->issue((int) $tenant->id, 'student', (int) $student->id);
        $pdf = $this->buildIdCardPdf([
            'school' => $tenant->name,
            'student' => $student->name,
            'admission' => $student->admission_number ?? $student->registration_number ?? __('Pending', [], 'en'),
            'roll' => $student->roll_number ?? $student->admission_number ?? $student->registration_number ?? __('Pending', [], 'en'),
            'class' => $enrollment?->class?->name ?? $student->class?->name ?? __('Not assigned', [], 'en'),
            'section' => $enrollment?->section?->name ?? $student->section?->name ?? __('Not assigned', [], 'en'),
            'session' => $enrollment?->academicSession?->name ?? $student->academicSession?->name ?? $student->academic_year ?? $student->session ?? __('Not assigned', [], 'en'),
            'photo' => is_string($student->photo) ? $this->studentPhotoJpeg($student->photo, (int) $student->tenant_id) : null,
            'qr_token' => $credentials->token($credential),
        ]);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            'student-id-card.pdf',
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function result(Exam $exam): StreamedResponse
    {
        $student = $this->student();
        abort_unless($exam->is_published && (int) $exam->class_id === (int) $student->class_id, 404);
        $results = Result::query()->with('subject')->where('exam_id', $exam->id)->where('student_id', $student->id)->get();
        abort_if($results->isEmpty(), 404);
        $lines = ['MADRASA DAR-E-ARQAM GURGURI', 'RESULT CARD: '.$exam->title, 'Student: '.$student->name];
        foreach ($results as $result) {
            $lines[] = ($result->subject?->name ?? 'Subject').': '.$result->marks_obtained.' / '.($result->subject?->total_marks ?? 0);
        }
        return $this->pdf($lines, 'result-card-'.$exam->id.'.pdf');
    }

    private function student(): Student
    {
        $student = Student::query()->where('user_id', auth()->id())->first();
        abort_unless($student !== null, 403);
        return $student;
    }

    /** @param array{school:string,student:string,admission:string,roll:string,class:string,section:string,session:string,photo:array{bytes:string,width:int,height:int}|null,qr_token:string} $card */
    private function buildIdCardPdf(array $card): string
    {
        $text = "q\n0.95 0.97 0.95 rg\n0 0 360 216 re f\nQ\n";
        $text .= "q\n1 1 1 rg\n8 8 344 200 re f\nQ\n";
        $text .= "q\n0.04 0.31 0.23 rg\n8 162 344 46 re f\nQ\n";
        $text .= "q\n0.79 0.86 0.81 RG\n20 117 m 340 117 l S\nQ\n";
        $text .= "1 1 1 rg\n";
        $text .= $this->pdfText($card['school'], 14, 24, 188, true, 38);
        $text .= $this->pdfText(__('Student ID Card', [], 'en'), 7, 24, 174, false, 40);
        $text .= "0.07 0.12 0.10 rg\n";
        $text .= $this->pdfText(__('Student Name', [], 'en'), 7, 24, 148, false, 20);
        $text .= $this->pdfText($card['student'], 12, 24, 132, true, 32);
        $text .= $this->pdfText(__('Roll Number', [], 'en'), 6, 24, 102, false, 16);
        $text .= $this->pdfText($card['roll'], 9, 24, 88, true, 22);
        $text .= $this->pdfText(__('Class', [], 'en'), 6, 24, 66, false, 14);
        $text .= $this->pdfText($card['class'], 8, 24, 52, true, 23);
        $text .= $this->pdfText(__('Section', [], 'en'), 6, 190, 66, false, 14);
        $text .= $this->pdfText($card['section'], 8, 190, 52, true, 20);
        $text .= $this->pdfText(__('Academic Session', [], 'en'), 6, 24, 29, false, 20);
        $text .= $this->pdfText($card['session'], 8, 24, 16, true, 22);
        $text .= $this->pdfText(__('Admission Number', [], 'en'), 6, 190, 29, false, 20);
        $text .= $this->pdfText($card['admission'], 8, 190, 16, true, 22);
        if ($card['photo'] !== null) {
            $photoWidth = $card['photo']['width'];
            $photoHeight = $card['photo']['height'];
            $scale = min(48 / $photoWidth, 72 / $photoHeight);
            $drawWidth = $photoWidth * $scale;
            $drawHeight = $photoHeight * $scale;
            $drawX = 288 + (48 - $drawWidth) / 2;
            $drawY = 54 + (72 - $drawHeight) / 2;
            $text .= sprintf("q %.3f 0 0 %.3f %.3f %.3f cm /Im1 Do Q\n", $drawWidth, $drawHeight, $drawX, $drawY);
        } else {
            $text .= "q\n0.90 0.95 0.91 rg\n288 54 48 72 re f\nQ\n";
            $text .= $this->pdfText(__('Photo', [], 'en'), 7, 299, 87, false, 10);
        }
        $qr = \BaconQrCode\Encoder\Encoder::encode($card['qr_token'], \BaconQrCode\Common\ErrorCorrectionLevel::M())->getMatrix();
        $qrSize = 58;
        $module = $qrSize / ($qr->getWidth() + 8);
        $qrX = 281;
        $qrY = 132;
        $text .= sprintf("1 1 1 rg %.3f %.3f %.3f %.3f re f\n0 0 0 rg\n", $qrX - 4, $qrY - 4, $qrSize + 8, $qrSize + 8);
        for ($y = 0; $y < $qr->getHeight(); $y++) {
            for ($x = 0; $x < $qr->getWidth(); $x++) {
                if ($qr->get($x, $y) === 1) {
                    $text .= sprintf("%.3f %.3f %.3f %.3f re f\n", $qrX + ($x + 4) * $module, $qrY + ($qr->getHeight() - $y + 3) * $module, $module + 0.05, $module + 0.05);
                }
            }
        }
        $imageResource = $card['photo'] === null ? '' : ' /XObject << /Im1 7 0 R >>';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 360 216] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>'.$imageResource.' >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            '<< /Length '.strlen($text).">>\nstream\n{$text}\nendstream",
        ];
        if ($card['photo'] !== null) {
            $objects[] = '<< /Type /XObject /Subtype /Image /Width '.$card['photo']['width'].' /Height '.$card['photo']['height'].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($card['photo']['bytes']).">>\nstream\n".$card['photo']['bytes']."\nendstream";
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
        return $pdf;
    }

    /** @return array{bytes:string,width:int,height:int}|null */
    private function studentPhotoJpeg(string $path, int $tenantId): ?array
    {
        $path = str_replace('\\', '/', $path);
        $segments = explode('/', $path);
        if (
            ! str_starts_with($path, "tenants/{$tenantId}/students/photos/")
            || in_array('..', $segments, true)
            || in_array('.', $segments, true)
        ) {
            return null;
        }

        $disk = Storage::disk('private')->exists($path) ? Storage::disk('private') : Storage::disk('public');
        if (! $disk->exists($path)) {
            return null;
        }

        $contents = $disk->get($path);
        $imageInfo = @getimagesizefromstring($contents);
        if ($imageInfo === false || $imageInfo[0] < 1 || $imageInfo[1] < 1 || $imageInfo[0] * $imageInfo[1] > 16_000_000) {
            return null;
        }

        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $resizeScale = min(1, 1200 / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $resizeScale));
        $height = max(1, (int) round($sourceHeight * $resizeScale));
        $jpeg = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($jpeg, 255, 255, 255);
        imagefill($jpeg, 0, 0, $white);
        imagecopyresampled($jpeg, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        ob_start();
        imagejpeg($jpeg, null, 86);
        $bytes = ob_get_clean();
        imagedestroy($source);
        imagedestroy($jpeg);

        return is_string($bytes) ? ['bytes' => $bytes, 'width' => $width, 'height' => $height] : null;
    }

    private function pdfText(string $value, int $size, int $x, int $y, bool $bold = false, int $maxLength = 44): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_substr($value, 0, $maxLength)) ?: ' ';
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
        $font = $bold ? 'F2' : 'F1';

        return "BT /{$font} {$size} Tf {$x} {$y} Td ({$escaped}) Tj ET\n";
    }

    /** @param list<string> $lines */
    private function pdf(array $lines, string $filename): StreamedResponse
    {
        $text = '';
        foreach ($lines as $index => $line) {
            $text .= $this->pdfText($line, $index === 0 ? 16 : 12, 50, 790 - ($index * 28), $index === 0);
        }

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            '<< /Length '.strlen($text).">>\nstream\n{$text}endstream",
        ];
        $document = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($document);
            $document .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $xrefOffset = strlen($document);
        $document .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $document .= sprintf('%010d 00000 n ', $offset)."\n";
        }
        $document .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return response()->streamDownload(
            static function () use ($document): void {
                echo $document;
            },
            $filename,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
