<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Everything the platform's people did, for the owner. It only reads: entries are never changed. */
class ActivityController extends Controller
{
    use WorksWithMoney;

    public function __invoke(Request $request): Response
    {
        $group = $this->text($request, 'group');
        $filters = [
            'search' => $this->text($request, 'search'),
            'group' => array_key_exists($group, PlatformAuditLog::GROUPS) ? $group : '',
            'from' => $this->day($request, 'from'),
            'to' => $this->day($request, 'to'),
        ];

        $actions = PlatformAuditLog::GROUPS[$group] ?? [];

        $rows = PlatformAuditLog::query()
            ->when($actions !== [], fn (Builder $query) => $query->whereIn('action', $actions))
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where('created_at', '>=', $this->startOf($filters['from'])))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where('created_at', '<', $this->startOf($filters['to'])->addDay()))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $like = $this->like($filters['search']);
                $query->where(fn (Builder $match) => $match->where('note', 'like', $like)
                    ->orWhereHas('actor', fn (Builder $actor) => $actor->where('name', 'like', $like))
                    ->orWhereHas('madrasa', fn (Builder $madrasa) => $madrasa->where('name', 'like', $like)));
            })
            ->with(['actor:id,name', 'madrasa:id,name'])->latest('id')->paginate(30)->withQueryString();

        return Inertia::render('platform/activity', [
            'rows' => $rows->through(fn (PlatformAuditLog $entry): array => self::row($entry)),
            'groups' => array_keys(PlatformAuditLog::GROUPS),
            'filters' => $filters,
        ]);
    }

    /** @return array<string, mixed> */
    public static function row(PlatformAuditLog $entry): array
    {
        return [
            ...$entry->toRow(),
            'madrasa' => $entry->madrasa === null ? null : $entry->madrasa->only(['id', 'name']),
        ];
    }

    /** A YYYY-MM-DD from the address bar, or nothing. */
    private function day(Request $request, string $key): string
    {
        $value = $this->text($request, $key, 10);

        return preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
    }

    /** Where that day begins on the owner's calendar, in the time zone the entries are saved in. */
    private function startOf(string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, OverviewController::TIMEZONE)->setTimezone((string) config('app.timezone'));
    }
}
