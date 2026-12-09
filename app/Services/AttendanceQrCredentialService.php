<?php

namespace App\Services;

use App\Models\AttendanceQrCredential;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

class AttendanceQrCredentialService
{
    public function issue(int $tenantId, string $type, int $subjectId): AttendanceQrCredential
    {
        $credential = AttendanceQrCredential::query()->firstOrNew([
            'tenant_id' => $tenantId,
            'subject_type' => $type,
            'subject_id' => $subjectId,
        ]);

        if (! $credential->exists || ! $credential->is_active) {
            $token = Str::random(64);
            $credential->fill([
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => $token,
                'is_active' => true,
                'issued_at' => now(),
            ])->save();
        }

        return $credential->refresh();
    }

    public function rotate(int $tenantId, string $type, int $subjectId): AttendanceQrCredential
    {
        AttendanceQrCredential::query()->where([
            'tenant_id' => $tenantId, 'subject_type' => $type, 'subject_id' => $subjectId,
        ])->update(['is_active' => false]);

        return $this->issue($tenantId, $type, $subjectId);
    }

    public function token(AttendanceQrCredential $credential): string
    {
        return (string) $credential->token_encrypted;
    }

    public function svg(string $token): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd()));

        return $writer->writeString($token);
    }
}
