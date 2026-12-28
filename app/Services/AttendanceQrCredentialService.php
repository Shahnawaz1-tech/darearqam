<?php

namespace App\Services;

use App\Models\AttendanceQrCredential;
use App\Services\Attendance\AttendanceSettings;
use App\Services\Attendance\SessionClock;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AttendanceQrCredentialService
{
    /** Digits of the number under the barcode. Digits print narrower than letters, and so many cannot be guessed. */
    public const BARCODE = 20;

    public function __construct(private readonly AttendanceSettings $settings, private readonly SessionClock $clock) {}

    public function issue(int $tenantId, string $type, int $subjectId): AttendanceQrCredential
    {
        $credential = AttendanceQrCredential::query()->firstOrNew([
            'tenant_id' => $tenantId,
            'subject_type' => $type,
            'subject_id' => $subjectId,
        ]);

        // A blocked card stays blocked, however often the list of cards is opened.
        if (! $credential->exists || (! $credential->is_active && $credential->blocked_at === null)) {
            $token = Str::random(64);
            $credential->fill([
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => $token,
                'is_active' => true,
                'issued_at' => now(),
                'barcode' => self::number(),
                'expires_on' => ($months = $this->settings->all()['card_months']) === null ? null : CarbonImmutable::parse($this->clock->today())->addMonths($months),
            ])->save();
        } elseif ($credential->barcode === null) {
            // A card from before there were barcodes keeps working and gets one.
            $credential->update(['barcode' => self::number()]);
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
            if (($credentials->get($id)?->barcode) === null) {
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
        ])->update(['is_active' => false, 'blocked_at' => null]);

        return $this->issue($tenantId, $type, $subjectId);
    }

    /** For a card that was lost, or found again. */
    public function block(int $tenantId, string $type, int $subjectId, bool $blocked): void
    {
        $this->issue($tenantId, $type, $subjectId)->update(['is_active' => ! $blocked, 'blocked_at' => $blocked ? now() : null]);
    }

    private static function number(): string
    {
        $number = '';
        while (strlen($number) < self::BARCODE) {
            $number .= random_int(0, 9);
        }

        return $number;
    }

    public function token(AttendanceQrCredential $credential): string
    {
        return (string) $credential->token_encrypted;
    }

    public function svg(string $token): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd));

        return $writer->writeString($token);
    }
}
