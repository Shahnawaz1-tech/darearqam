<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\DemoRequest;
use App\Models\Student;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/** The platform owner's start page. Counts only: no madrasa's records are shown. */
class OverviewController extends Controller
{
    public function __invoke(): Response
    {
        $counts = Tenant::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $soon = CarbonImmutable::now('Asia/Karachi')->addDays(14)->toDateString();

        return Inertia::render('platform/overview', [
            'counts' => [
                'pending' => (int) ($counts[Tenant::STATUS_PENDING] ?? 0),
                'active' => (int) ($counts[Tenant::STATUS_ACTIVE] ?? 0),
                'suspended' => (int) ($counts[Tenant::STATUS_SUSPENDED] ?? 0),
                'students' => Student::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', 'active')->count(),
                'requests' => DemoRequest::query()->where('status', 'new')->count(),
            ],
            'waiting' => Tenant::query()->where('status', Tenant::STATUS_PENDING)->oldest()->limit(5)->get()
                ->map(fn (Tenant $madrasa): array => [
                    'id' => $madrasa->id, 'name' => $madrasa->name, 'city' => $madrasa->city,
                    'date' => $madrasa->created_at?->toDateString(),
                ]),
            'ending' => Tenant::query()->where('status', Tenant::STATUS_ACTIVE)
                ->whereNotNull('access_ends_on')->whereDate('access_ends_on', '<=', $soon)
                ->orderBy('access_ends_on')->limit(10)->get()
                ->map(fn (Tenant $madrasa): array => [
                    'id' => $madrasa->id, 'name' => $madrasa->name, 'state' => $madrasa->accessState(),
                    'trial' => $madrasa->is_trial, 'date' => $madrasa->access_ends_on?->toDateString(),
                ]),
        ]);
    }
}
