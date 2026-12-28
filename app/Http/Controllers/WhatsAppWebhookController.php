<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\WhatsAppAccount;
use App\Services\WhatsAppNews;
use App\Support\Homepage\PublicTenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WhatsApp calls here itself. A madrasa with its own account has its own
 * address and its own secret; without one it is the account of the server.
 */
class WhatsAppWebhookController extends Controller
{
    /** Meta asks once, when the address is entered, whether it is really ours. */
    public function verify(Request $request, ?int $madrasa = null): Response
    {
        $expected = $this->secrets($this->madrasa($madrasa))['verify_token'];
        // PHP turns the dots of hub.mode and the others into underscores.
        $given = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless($request->query('hub_mode') === 'subscribe' && $expected !== '' && is_string($given) && hash_equals($expected, $given)
            && is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{1,200}$/', $challenge) === 1, 403);

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function news(Request $request, WhatsAppNews $news, ?int $madrasa = null): Response
    {
        $tenant = $this->madrasa($madrasa);
        $secret = $this->secrets($tenant)['app_secret'];
        // Without a secret nobody can say who is calling, so nothing is believed.
        abort_unless($secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);
        $body = json_decode($request->getContent(), true);
        $news->take(is_array($body) ? $body : [], $tenant);

        return response()->noContent(200);
    }

    private function madrasa(?int $id): ?Tenant
    {
        if ($id === null) {
            return null;
        }
        $tenant = Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->find($id);
        abort_if($tenant === null || $tenant->waitsForDatabase(), 404);

        return $tenant;
    }

    /** @return array{verify_token: string, app_secret: string} */
    private function secrets(?Tenant $tenant): array
    {
        $from = $tenant === null ? (array) config('services.whatsapp_cloud') : PublicTenant::run($tenant, fn (): array => app(WhatsAppAccount::class)->saved());

        return ['verify_token' => (string) ($from['verify_token'] ?? ''), 'app_secret' => (string) ($from['app_secret'] ?? '')];
    }
}
