<?php

namespace App\Services;

use App\Models\AttendanceQrCredential;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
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

    /**
     * The working credential of each person, made for those who have none yet.
     *
     * @param  array<int, int>  $subjectIds
     * @return Collection<int, AttendanceQrCredential> by the person's id
     */
    public function issueFor(int $tenantId, string $type, array $subjectIds): Collection
    {
        $credentials = $this->working($tenantId, $type, $subjectIds);

        foreach ($subjectIds as $id) {
            if (! $credentials->has($id)) {
                $credentials->put($id, $this->issue($tenantId, $type, $id));
            }
        }

        return $credentials;
    }

    /**
     * The credentials that work now. Only reads: a person without one is left out.
     *
     * @param  array<int, int>  $subjectIds
     * @return Collection<int, AttendanceQrCredential> by the person's id
     */
    public function working(int $tenantId, string $type, array $subjectIds): Collection
    {
        return AttendanceQrCredential::query()
            ->where(['tenant_id' => $tenantId, 'subject_type' => $type, 'is_active' => true])
            ->whereIn('subject_id', $subjectIds)
            ->get()->keyBy('subject_id')->toBase();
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
