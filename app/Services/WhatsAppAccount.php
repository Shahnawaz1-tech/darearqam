<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The WhatsApp Business account the open madrasa sends with: its own, entered in
 * the settings, or else the one of the server. Only the official Cloud API of
 * Meta is used, which delivers nothing but templates Meta has approved.
 *
 * @phpstan-type Account array{enabled: bool, phone_number_id: string, access_token: string, app_secret: string, verify_token: string, alert_template: string, alert_language: string, notice_template: string, notice_language: string, report_template: string, report_language: string, report_document: bool, checked: array{ok: bool, detail: string, number: string|null, name: string|null, at: string}|null}
 */
class WhatsAppAccount
{
    private const EMPTY = [
        'enabled' => false, 'phone_number_id' => '', 'access_token' => '', 'app_secret' => '', 'verify_token' => '',
        'alert_template' => '', 'alert_language' => 'en', 'notice_template' => '', 'notice_language' => 'en',
        'report_template' => '', 'report_language' => 'en', 'report_document' => false, 'checked' => null,
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return Account What this madrasa entered, with its secrets. Never give it to a page. */
    public function saved(): array
    {
        /** @var Account */
        return [...self::EMPTY, ...array_intersect_key($this->context->current()->whatsapp_settings ?? [], self::EMPTY)];
    }

    /** Whether messages go out with the number of the madrasa and not with that of the server. */
    public function isOwn(): bool
    {
        return $this->saved()['enabled'];
    }

    /** @return array{phone_number_id: string, access_token: string}|null */
    public function credentials(): ?array
    {
        $from = $this->isOwn() ? $this->saved() : (array) config('services.whatsapp_cloud');
        $number = (string) ($from['phone_number_id'] ?? '');
        $token = (string) ($from['access_token'] ?? '');

        return $number === '' || $token === '' ? null : ['phone_number_id' => $number, 'access_token' => $token];
    }

    /**
     * The approved template for a kind of message. "alert" has places for each
     * detail; all others have two, the name of the madrasa and the message, so a
     * madrasa with its own number needs only one of that kind.
     *
     * @param  'alert'|'report'|'notice'|'admission'|'syllabus'  $purpose
     * @return array{name: string, language: string}
     */
    public function template(string $purpose): array
    {
        if ($this->isOwn()) {
            $saved = $this->saved();
            $kind = in_array($purpose, ['alert', 'report'], true) ? $purpose : 'notice';

            return ['name' => (string) $saved["{$kind}_template"], 'language' => (string) $saved["{$kind}_language"]];
        }
        $prefix = $purpose === 'alert' ? '' : $purpose.'_';

        return [
            'name' => (string) config("services.whatsapp_cloud.{$prefix}template"),
            'language' => (string) (config("services.whatsapp_cloud.{$prefix}language") ?: 'en'),
        ];
    }

    /** @param  'alert'|'report'|'notice'|'admission'|'syllabus'  $purpose */
    public function ready(string $purpose): bool
    {
        return $this->credentials() !== null && $this->template($purpose)['name'] !== '';
    }

    /** Whether the report template has room for a file on top. */
    public function sendsDocument(): bool
    {
        return $this->isOwn() && $this->saved()['report_document'];
    }

    /** @param  array<string, mixed>  $settings  Empty secrets keep the saved ones. */
    public function save(Tenant $tenant, array $settings): void
    {
        $before = $this->saved();
        foreach (['access_token', 'app_secret'] as $secret) {
            if (blank($settings[$secret] ?? null)) {
                unset($settings[$secret]);
            }
        }
        $now = [...$before, ...array_intersect_key($settings, self::EMPTY)];
        $now['verify_token'] = $before['verify_token'] !== '' ? $before['verify_token'] : Str::random(40);
        if ($now['phone_number_id'] !== $before['phone_number_id'] || $now['access_token'] !== $before['access_token']) {
            // What was checked was another account.
            $now['checked'] = null;
        }
        $tenant->forceFill(['whatsapp_settings' => $now])->save();
    }

    public function forget(Tenant $tenant): void
    {
        $tenant->forceFill(['whatsapp_settings' => null])->save();
    }

    /**
     * Asks Meta whether the number and the token belong together. Sends no message.
     *
     * @return array{ok: bool, detail: string, number: string|null, name: string|null, at: string}
     */
    public function check(Tenant $tenant): array
    {
        $account = $this->credentials();
        $result = ['ok' => false, 'detail' => 'not_set_up', 'number' => null, 'name' => null, 'at' => now()->toIso8601String()];
        if ($account !== null) {
            try {
                $answer = Http::withToken($account['access_token'])->acceptJson()->timeout(15)
                    ->get(self::address($account['phone_number_id']), ['fields' => 'display_phone_number,verified_name']);
                $result = [
                    ...$result, 'ok' => $answer->successful(), 'detail' => $answer->successful() ? 'connected' : 'HTTP '.$answer->status(),
                    'number' => is_string($answer->json('display_phone_number')) ? $answer->json('display_phone_number') : null,
                    'name' => is_string($answer->json('verified_name')) ? $answer->json('verified_name') : null,
                ];
            } catch (ConnectionException) {
                $result['detail'] = 'not_reached';
            }
        }
        if ($this->isOwn()) {
            $tenant->forceFill(['whatsapp_settings' => [...$this->saved(), 'checked' => $result]])->save();
        }

        return $result;
    }

    public static function address(string $path): string
    {
        return 'https://graph.facebook.com/'.config('services.whatsapp_cloud.api_version').'/'.$path;
    }
}
