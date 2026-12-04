<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class AdminBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $email = Str::lower(trim((string) env('BOOTSTRAP_ADMIN_EMAIL', '')));
        $password = (string) env('BOOTSTRAP_ADMIN_PASSWORD', '');

        if ($email === '' && $password === '') {
            return;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 14) {
            throw new RuntimeException('Set a valid BOOTSTRAP_ADMIN_EMAIL and a BOOTSTRAP_ADMIN_PASSWORD of at least 14 characters.');
        }
        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $tenantName = trim((string) env('BOOTSTRAP_TENANT_NAME', '')) ?: 'Madrasa Dar-e-Arqam';
        $tenant = Tenant::query()->firstOrCreate(['name' => $tenantName]);
        $user = User::create([
            'name' => trim((string) env('BOOTSTRAP_ADMIN_NAME', '')) ?: 'Madrasa Administrator',
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $user->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
        $tenant->users()->attach($user->id, ['role' => Tenant::ROLE_OWNER]);
    }
}
