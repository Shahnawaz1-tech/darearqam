<?php

namespace App\Services;

use App\Models\AttendanceAlertLog;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceNews;
use App\Support\Homepage\PublicTenant;

/**
 * What WhatsApp reports after it took a message: sent, delivered, read or
 * failed. Each message carries which one it is, so nothing has to be searched
 * across madrasas.
 */
class WhatsAppNews
{
    private const ABOUT = 'attendance';

    /** Reports can arrive in any order, and a message that was read is not unread later. */
    private const ORDER = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

    public static function about(int $tenantId, int $logId): string
    {
        return implode(':', [self::ABOUT, $tenantId, $logId]);
    }

    /**
     * @param  array<array-key, mixed>  $news  What was signed with the secret of the account.
     * @param  Tenant|null  $only  The madrasa the account belongs to, or null for the account of the server.
     */
    public function take(array $news, ?Tenant $only): void
    {
        foreach (self::listOf($news, 'entry') as $entry) {
            foreach (self::listOf($entry, 'changes') as $change) {
                foreach (self::listOf(is_array($change['value'] ?? null) ? $change['value'] : [], 'statuses') as $status) {
                    $this->one($status, $only);
                }
            }
        }
    }

    /** @param array<array-key, mixed> $status */
    private function one(array $status, ?Tenant $only): void
    {
        $now = $status['status'] ?? null;
        $id = $status['id'] ?? null;
        $about = $status['biz_opaque_callback_data'] ?? null;
        if (! is_string($id) || ! is_string($now) || ! isset(self::ORDER[$now]) || ! is_string($about)
            || preg_match('/^'.self::ABOUT.':(\d{1,18}):(\d{1,18})$/', $about, $parts) !== 1) {
            return;
        }
        $tenant = Tenant::query()->find((int) $parts[1]);
        // An account speaks only for the madrasa it belongs to.
        if ($tenant === null || $tenant->status !== Tenant::STATUS_ACTIVE || $tenant->waitsForDatabase() || ($only !== null && ! $only->is($tenant))) {
            return;
        }
        PublicTenant::run($tenant, function () use ($tenant, $parts, $id, $now, $status, $only): void {
            if (app(WhatsAppAccount::class)->isOwn() !== ($only !== null)) {
                return;
            }
            $log = AttendanceAlertLog::query()->whereKey((int) $parts[2])->where('whatsapp_id', $id)->first();
            if ($log === null || self::ORDER[$now] <= (self::ORDER[$log->whatsapp_status] ?? 0) || ($now === 'failed' && $log->whatsapp_status === 'read')) {
                return;
            }
            $changes = ['whatsapp_status' => $now, 'whatsapp_at' => now()];
            if ($now === 'failed') {
                $code = $status['errors'][0]['code'] ?? null;
                $results = $log->delivery_results ?? [];
                $results['whatsapp'] = ['ok' => false, 'detail' => 'not_delivered'.(is_int($code) ? " (code {$code})" : ''), 'at' => now()->toIso8601String()];
                $others = array_filter($results, fn (mixed $result): bool => is_array($result) && ($result['ok'] ?? false));
                // Now it can be tried again, and only by WhatsApp.
                $changes += ['delivery_results' => $results, 'status' => $others === [] ? 'failed' : 'partial'];
            }
            $log->update($changes);
            if ($now === 'failed') {
                app(AttendanceNews::class)->whatsAppFailed($tenant);
            }
        });
    }

    /**
     * @param  array<array-key, mixed>  $from
     * @return list<array<array-key, mixed>>
     */
    private static function listOf(array $from, string $key): array
    {
        return array_values(array_filter(is_array($from[$key] ?? null) ? $from[$key] : [], is_array(...)));
    }
}
