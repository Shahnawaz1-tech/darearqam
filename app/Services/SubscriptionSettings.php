<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\User;

/** Trial and grace rules for every madrasa, set by the platform owner. */
class SubscriptionSettings
{
    private const KEY = 'subscription';

    /** @var array{trial_days: int, grace_days: int, trial_student_limit: int|null}|null */
    private ?array $loaded = null;

    /** @return array{trial_days: int, grace_days: int, trial_student_limit: int|null} */
    public function get(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        $stored = SiteSetting::query()->find(self::KEY)?->getAttribute('value') ?? [];
        $limit = $stored['trial_student_limit'] ?? null;

        return $this->loaded = [
            'trial_days' => (int) ($stored['trial_days'] ?? 30),
            'grace_days' => (int) ($stored['grace_days'] ?? 7),
            'trial_student_limit' => $limit === null ? null : (int) $limit,
        ];
    }

    /** @param array{trial_days: int, grace_days: int, trial_student_limit: int|null} $settings */
    public function save(array $settings, User $user): void
    {
        SiteSetting::query()->updateOrCreate(
            ['key' => self::KEY],
            ['value' => $settings, 'updated_by_id' => $user->getKey()],
        );
        $this->loaded = null;
    }
}
