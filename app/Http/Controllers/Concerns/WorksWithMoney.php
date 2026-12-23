<?php

namespace App\Http\Controllers\Concerns;

use App\Models\StudentFeePayment;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What every finance screen asks for, checked in one way. */
trait WorksWithMoney
{
    private function tenant(): Tenant
    {
        $tenant = app(TenantContext::class)->current();
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function today(): CarbonImmutable
    {
        return app(TenantContext::class)->today();
    }

    /** @return list<mixed> */
    private function amountRule(): array
    {
        return ['required', 'integer', 'min:1', 'max:'.config('madrasa.finance.max_amount')];
    }

    /** @return list<mixed> The day money moved: never in the future. */
    private function dayRule(): array
    {
        return ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$this->today()->toDateString()];
    }

    /** @return list<mixed> */
    private function reasonRule(): array
    {
        return ['required', 'string', 'min:5', 'max:255'];
    }

    /**
     * How the money moved, and the key that makes one form one record.
     *
     * @return array<string, list<mixed>>
     */
    private function paymentRules(string $day = 'paid_at'): array
    {
        return [
            'amount' => $this->amountRule(),
            $day => $this->dayRule(),
            'method' => ['required', Rule::in(StudentFeePayment::METHODS)],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ];
    }

    /**
     * A checked payment form.
     *
     * @return array{amount: int, paid_at: string, method: string, reference: string|null, note: string|null, request_key: string}
     */
    private function payment(Request $request): array
    {
        $data = $request->validate($this->paymentRules());

        return [
            'amount' => (int) $data['amount'],
            'paid_at' => (string) $data['paid_at'],
            'method' => (string) $data['method'],
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
            'request_key' => (string) $data['request_key'],
        ];
    }

    /** A YYYY-MM from the address bar, or the fallback. */
    private function month(Request $request, string $key = 'month', ?string $fallback = null): string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) === 1
            ? $value
            : ($fallback ?? $this->today()->format('Y-m'));
    }

    private function text(Request $request, string $key, int $max = 100): string
    {
        $value = $request->query($key);

        return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : '';
    }

    private function number(Request $request, string $key): string
    {
        $value = $this->text($request, $key, 18);

        return ctype_digit($value) ? $value : '';
    }

    /** For a LIKE search, with % and _ taken as written. */
    private function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }
}
