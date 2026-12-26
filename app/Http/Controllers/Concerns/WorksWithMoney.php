<?php

namespace App\Http\Controllers\Concerns;

use App\Models\StudentFeePayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What every finance screen asks for, checked in one way. */
trait WorksWithMoney
{
    use ActsInMadrasa;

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

    /**
     * This month beside the one before, whatever the list below is showing.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return array{current: int, previous: int}
     */
    private function months(Builder $query, string $day): array
    {
        $first = $this->today()->startOfMonth();
        $sum = fn (CarbonImmutable $from): int => (int) (clone $query)
            ->whereDate($day, '>=', $from->toDateString())->whereDate($day, '<=', $from->endOfMonth()->toDateString())->sum('amount');

        return ['current' => $sum($first), 'previous' => $sum($first->subMonth())];
    }

    /** A YYYY-MM from the address bar, or the fallback. */
    private function month(Request $request, string $key = 'month', ?string $fallback = null): string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) === 1
            ? $value
            : ($fallback ?? $this->today()->format('Y-m'));
    }
}
