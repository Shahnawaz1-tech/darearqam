<?php

namespace App\Http\Controllers\Platform;

use App\Enums\OnlineGateway;
use App\Http\Controllers\Concerns\BeginsOnlinePayment;
use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Gateways\SendsNews;
use App\Services\OnlinePayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The platform owner's payment gateways. Whoever changes the keys decides where
 * the money goes, so it asks for the password again and every change is recorded.
 * The keys themselves are never recorded and never sent back to a page.
 */
class PaymentGatewayController extends Controller
{
    use BeginsOnlinePayment;

    /** @return list<array<string, mixed>> for the page "Payment accounts" */
    public static function rows(): array
    {
        return array_map(function (OnlineGateway $which): array {
            $account = PaymentGateway::named($which);
            $driver = $which->driver();

            return [
                'id' => $which->value,
                'name' => $which->label(),
                'phone' => $which->needsPhone(),
                'guided' => $which->hasGuide(),
                'live' => (bool) $account?->live,
                'enabled' => (bool) $account?->enabled,
                'open' => (bool) $account?->isOpen(),
                'tested' => $account?->tested_at !== null,
                'keys' => array_map(fn (string $key, bool $needed): array => [
                    'name' => $key, 'needed' => $needed, 'saved' => ($account?->key($key) ?? '') !== '',
                ], array_keys($driver->keys()), $driver->keys()),
                'newsUrl' => $driver instanceof SendsNews ? route('gateways.news', $which->value) : null,
                'by' => $account?->updated_by_name,
                'changedOn' => $account?->keys_saved_at?->toImmutable()->setTimezone(OverviewController::TIMEZONE)->toDateString(),
            ];
        }, OnlineGateway::cases());
    }

    /** New keys switch the gateway off until a test payment came through with them. */
    public function update(Request $request, OnlineGateway $gateway): RedirectResponse
    {
        $names = $gateway->driver()->keys();
        $data = $request->validate([
            'password' => ['required', 'string', 'current_password'],
            'live' => ['required', 'boolean'],
            'keys' => ['required', 'array:'.implode(',', array_keys($names))],
            'keys.*' => ['nullable', 'string', 'max:500'],
        ]);
        $this->mustBeReady();

        DB::transaction(function () use ($request, $gateway, $names, $data): void {
            $account = PaymentGateway::query()->where('name', $gateway->value)->lockForUpdate()->first() ?? new PaymentGateway(['name' => $gateway]);
            $live = (bool) $data['live'];
            // An empty field keeps the saved key, but never one from test payments for real ones.
            $saved = $account->live === $live ? $account->keys() : [];
            $keys = array_filter([...$saved, ...array_filter(array_map(fn (mixed $key): string => trim((string) $key), $data['keys']))]);
            foreach ($names as $name => $needed) {
                if ($needed && ! isset($keys[$name])) {
                    throw ValidationException::withMessages(["keys.{$name}" => __('This key is needed.')]);
                }
            }
            $before = $account->exists ? $account->live : null;
            $account->fill([
                'live' => $live, 'credentials' => $keys, 'keys_saved_at' => now(), 'enabled' => false, 'tested_at' => null,
                'updated_by_name' => $this->actor($request)->name,
            ])->save();
            PlatformAuditLog::record($this->actor($request), 'gateway_saved', $gateway->label(), $before === $live ? [] : ['live' => [$before, $live]]);
        });

        return back()->with('success', __('The keys are saved. Make a test payment before you switch :gateway on.', ['gateway' => $gateway->label()]));
    }

    /** On only with real keys that a test payment came through with. Off is always possible. */
    public function toggle(Request $request, OnlineGateway $gateway): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'current_password'], 'enabled' => ['required', 'boolean']]);
        $this->mustBeReady();
        $enabled = (bool) $data['enabled'];

        DB::transaction(function () use ($request, $gateway, $enabled): void {
            $account = PaymentGateway::query()->where('name', $gateway->value)->lockForUpdate()->firstOrFail();
            if ($enabled && ! ($account->live && $account->tested_at !== null && $account->hasKeys())) {
                throw ValidationException::withMessages(['enabled' => __('Save the keys for real payments and make a test payment with them first.')]);
            }
            if ($account->enabled !== $enabled) {
                $account->forceFill(['enabled' => $enabled, 'updated_by_name' => $this->actor($request)->name])->save();
                PlatformAuditLog::record($this->actor($request), $enabled ? 'gateway_on' : 'gateway_off', $gateway->label());
            }
        });

        return back()->with('success', $enabled
            ? __('Madrasas can now pay with :gateway.', ['gateway' => $gateway->label()])
            : __('Madrasas can no longer pay with :gateway.', ['gateway' => $gateway->label()]));
    }

    public function test(Request $request, OnlineGateway $gateway, OnlinePayments $online): Response
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:1000']]);
        $account = PaymentGateway::named($gateway);
        if ($account === null || ! $account->hasKeys()) {
            throw ValidationException::withMessages(['gateway' => __('Save the keys first.')]);
        }

        return $this->toGateway('platform.accounts', ...$online->test($account, $this->actor($request), (int) $data['amount'], $this->wallet($request, $gateway)));
    }

    public function open(string $reference, OnlinePayments $online): HttpResponse
    {
        $this->mustBeReady();

        return $online->form(PlanCheckout::query()->whereNull('tenant_id')->where('reference', $reference)->firstOrFail());
    }

    /** Asks the gateway once more, also about one of a madrasa. */
    public function check(Request $request, string $reference, OnlinePayments $online): RedirectResponse
    {
        $this->mustBeReady();
        $before = PlanCheckout::query()->where('reference', $reference)->firstOrFail();
        $after = $online->check($before);

        // The page asks by itself while it waits, and shows the answer without a message.
        return $request->hasHeader('X-Refresh') ? back() : back()->with('success', $after->state === $before->state
            ? __(':gateway says nothing new about this payment.', ['gateway' => $after->gateway->label()])
            : __('The payment is updated.'));
    }

    private function mustBeReady(): void
    {
        if (! PaymentGateway::ready()) {
            throw ValidationException::withMessages(['gateway' => __('Online payments are not set up on this server yet: its database update is still to be run.')]);
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
