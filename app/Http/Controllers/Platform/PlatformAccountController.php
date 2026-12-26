<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Models\PlanCheckout;
use App\Models\PlatformAccount;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Support\BankNumber;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where madrasas pay for their plans. Whoever changes this decides where their
 * money goes, so it asks for the password again and every change is recorded.
 */
class PlatformAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $came = $request->query('online');

        return Inertia::render('platform/accounts', [
            'gateways' => PaymentGatewayController::rows(),
            // The last attempts to pay online. The one that was just made comes with its number.
            'online' => PaymentGateway::ready()
                ? PlanCheckout::query()->with(['madrasa:id,name', 'invoice'])->latest('id')->limit(10)->get()->map(fn (PlanCheckout $checkout): array => [
                    ...$checkout->toRow(),
                    'live' => $checkout->live,
                    'madrasa' => $checkout->madrasa?->only(['id', 'name']),
                    'by' => $checkout->started_by_name,
                    'problem' => $checkout->problem,
                    'on' => $checkout->created_at->toImmutable()->setTimezone(OverviewController::TIMEZONE)->toDateString(),
                    'now' => $checkout->reference === $came,
                ])->all()
                : [],
            'ready' => PaymentGateway::ready(),
            'accounts' => PlatformAccount::query()->orderBy('id')->get()->map(fn (PlatformAccount $account): array => [
                ...$account->only(['id', ...PlatformAccount::DETAILS]),
                'by' => $account->updated_by_name,
                'changedOn' => $account->updated_at?->toImmutable()->setTimezone(OverviewController::TIMEZONE)->toDateString(),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new PlatformAccount);
    }

    public function update(Request $request, PlatformAccount $platformAccount): RedirectResponse
    {
        return $this->save($request, $platformAccount);
    }

    public function destroy(Request $request, PlatformAccount $platformAccount): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password']]);
        DB::transaction(function () use ($request, $platformAccount): void {
            $changes = $this->changes($platformAccount->only(PlatformAccount::DETAILS), array_fill_keys(PlatformAccount::DETAILS, null));
            PlatformAuditLog::record($this->actor($request), 'account_removed', $platformAccount->name, $changes);
            $platformAccount->delete();
        });

        return back()->with('success', __('The account is removed.'));
    }

    private function save(Request $request, PlatformAccount $account): RedirectResponse
    {
        $request->merge([
            'account_number' => BankNumber::clean($request->input('account_number')),
            'iban' => BankNumber::iban($request->input('iban')),
        ]);
        $data = $request->validate([
            'password' => ['required', 'string', 'current_password'],
            'name' => ['required', 'string', 'max:100'],
            'account_title' => ['required', 'string', 'max:100'],
            'account_number' => ['nullable', 'required_without:iban', 'string', 'max:40', 'regex:/^[0-9][0-9 \-]{4,39}$/'],
            'iban' => ['nullable', 'string', 'max:34', function (string $attribute, mixed $value, Closure $fail): void {
                if (! BankNumber::validIban((string) $value)) {
                    $fail(__('This IBAN is not right. Check it against your bank statement.'));
                }
            }],
        ], ['account_number.required_without' => __('Enter an account number or an IBAN.')]);

        DB::transaction(function () use ($request, $account, $data): void {
            $before = $account->only(PlatformAccount::DETAILS);
            $account->fill(array_map(fn (string $field): ?string => $data[$field] ?? null, array_combine(PlatformAccount::DETAILS, PlatformAccount::DETAILS)));
            $account->fill(['updated_by_name' => $this->actor($request)->name])->save();
            PlatformAuditLog::record($this->actor($request), 'account_saved', $account->name, $this->changes($before, $account->only(PlatformAccount::DETAILS)));
        });

        return back()->with('success', __('The account is saved. Check every digit once more against your bank statement.'));
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $value) {
            if ($before[$field] !== $value) {
                $changes[$field] = [$before[$field], $value];
            }
        }

        return $changes;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
