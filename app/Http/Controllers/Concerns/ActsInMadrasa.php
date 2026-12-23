<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The madrasa, the person and the day of a request, and safe reading of list filters. */
trait ActsInMadrasa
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
