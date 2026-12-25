<?php

namespace Database\Seeders;

use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The demo login for /platform. It belongs to no madrasa and can be seeded
 * alone, without touching the other demo accounts.
 */
class DemoSuperAdminSeeder extends Seeder
{
    public const EMAIL = 'superadmin@darearqam.test';

    /** This login reaches every madrasa and its password is public, so it stays on a developer's computer. */
    public static function allowed(): bool
    {
        return app()->environment(['local', 'testing']);
    }

    public function run(): void
    {
        if (! self::allowed()) {
            throw new RuntimeException('The demo super admin can only be seeded on a local computer.');
        }

        DB::transaction(function (): void {
            $user = User::query()->firstOrNew(['email' => self::EMAIL]);
            $isNew = ! $user->isPlatformAdmin();
            $user->forceFill([
                'name' => 'Demo Super Admin',
                'password' => DemoAccountsSeeder::PASSWORD,
                'email_verified_at' => now(),
                'is_platform_admin' => true,
            ])->save();

            if ($isNew) {
                PlatformAuditLog::query()->create(['action' => 'owner_added', 'note' => "Account {$user->id}, from the demo seeder"]);
            }
        });

        $this->command?->info('Demo super admin seeded: '.self::EMAIL.', with the password of the other demo accounts.');
    }
}
