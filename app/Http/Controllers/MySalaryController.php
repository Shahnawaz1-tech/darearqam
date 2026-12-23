<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Models\SalarySlip;
use App\Services\Finance\FeePrinter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** A person's own paid salary slips. Nobody else's. */
class MySalaryController extends Controller
{
    use WorksWithMoney;

    public function index(Request $request): Response
    {
        return Inertia::render('my-salary', [
            'slips' => $this->own($request)->latest('month')->latest('id')->limit(60)->get()
                ->map(fn (SalarySlip $slip): array => [
                    'id' => $slip->id,
                    'number' => $slip->number,
                    'month' => $slip->month,
                    'basic' => $slip->basic,
                    'additions' => $slip->additions,
                    'deductions' => $slip->deductions,
                    'net' => $slip->net,
                    'paidOn' => $slip->paid_on?->toDateString(),
                ]),
        ]);
    }

    public function print(Request $request, int $slip, FeePrinter $printer): SymfonyResponse
    {
        $slip = $this->own($request)->with(['person', 'fund'])->findOrFail($slip);

        return $printer->page('documents.salary-slip', ['slips' => new Collection([$slip])]);
    }

    /** @return Builder<SalarySlip> */
    private function own(Request $request): Builder
    {
        $userId = $this->user($request)->id;

        return SalarySlip::query()->paid()->whereHas('person', fn (Builder $person) => $person->where('user_id', $userId));
    }
}
