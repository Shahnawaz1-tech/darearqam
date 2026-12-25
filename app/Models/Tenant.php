<?php

namespace App\Models;

use App\Services\SubscriptionSettings;
use App\Support\Homepage\PublicImage;
use App\Support\Homepage\PublicTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string|null $slug
 * @property string|null $status
 * @property string|null $status_reason
 * @property string|null $city
 * @property string|null $timezone
 * @property int|null $applied_by_id
 * @property Carbon|null $approved_at
 * @property int|null $plan_id
 * @property bool $is_trial
 * @property Carbon|null $access_ends_on
 * @property int|null $student_limit_override
 * @property Carbon|null $setup_dismissed_at
 * @property bool $website_enabled
 * @property bool $admissions_open
 * @property-read Plan|null $plan
 * @property-read User|null $applicant
 * @property string|null $logo_path
 * @property string|null $default_locale
 * @property array{lines_per_page?: int, sabqi_window_days?: int, grade_thresholds?: array{excellent?: int, good?: int}}|null $hifz_settings
 * @property array<string, mixed>|null $result_settings
 * @property array{due_day?: int, challan_note?: string|null}|null $finance_settings
 * @property array<string, mixed>|null $admission_settings Read through AdmissionOptions.
 * @property array<string, mixed>|null $syllabus_settings Read through SyllabusSettings.
 * @property array<string, mixed>|null $attendance_settings Read through AttendanceSettings.
 * @property array<string, mixed>|null $attendance_alert_settings Read through AlertSettings.
 * @property-read TenantMembership $pivot
 */
#[Fillable([
    'name',
    'logo_path',
    'tagline',
    'contact_email',
    'contact_phone',
    'address',
    'timezone',
    'default_locale',
    'hifz_settings',
    'attendance_alert_settings',
    'result_settings',
])]
class Tenant extends Model
{
    protected function casts(): array
    {
        return [
            'hifz_settings' => 'array',
            'attendance_alert_settings' => 'array',
            'result_settings' => 'array',
            'finance_settings' => 'array',
            'admission_settings' => 'array',
            'syllabus_settings' => 'array',
            'attendance_settings' => 'array',
            'approved_at' => 'datetime',
            'is_trial' => 'boolean',
            'access_ends_on' => 'date',
            'student_limit_override' => 'integer',
            'setup_dismissed_at' => 'datetime',
            'website_enabled' => 'boolean',
            'admissions_open' => 'boolean',
        ];
    }

    /** @return ($key is 'due_day' ? int : string|null) */
    public function financeSetting(string $key): int|string|null
    {
        return $key === 'due_day'
            ? (int) ($this->finance_settings['due_day'] ?? config('madrasa.finance.due_day'))
            : ($this->finance_settings[$key] ?? null);
    }

    /**
     * Its own logo. Without one a plain mark, because the seal in
     * /madrasa-logo.png belongs to the madrasa named in the settings.
     */
    public function logoUrl(): string
    {
        return PublicImage::url($this->logo_path)
            ?? (PublicTenant::isConfigured($this) ? '/madrasa-logo.png' : '/images/madrasa.svg');
    }

    /** Applied, waiting for the platform owner. Nobody can use it yet. */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    /** Stopped by the platform owner. Its people see a notice and nothing else. */
    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_REJECTED];

    /** Active, but the trial or plan ended and the grace days are running. */
    public const ACCESS_GRACE = 'grace';

    /** Active, but the grace days are over: records can be read, not changed. */
    public const ACCESS_READ_ONLY = 'read_only';

    public const ROLE_OWNER = 'owner';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MEMBER = 'member';

    public const ROLE_STAFF = 'staff';

    public const ROLE_STUDENT = 'student';

    public const ROLE_PARENT = 'parent';

    public const ROLE_ACCOUNTANT = 'accountant';

    public const ROLE_BRANCH_ADMIN = 'branch_admin';

    public const ROLE_COMPUTER_OPERATOR = 'computer_operator';

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant): void {
            $tenant->status ??= self::STATUS_ACTIVE;
            $tenant->slug ??= self::freeSlug($tenant->name);
        });
    }

    /** A web address part nobody uses yet, made from the name. */
    public static function freeSlug(string $name): string
    {
        $base = mb_substr(Str::slug($name), 0, 60) ?: 'madrasa';
        $slug = $base;

        for ($number = 2; static::query()->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }

    /**
     * What this madrasa's people may do today: "active", "grace" (all of it, with
     * a warning), "read_only", or the status that keeps them out.
     */
    public function accessState(): string
    {
        $status = $this->status ?? self::STATUS_ACTIVE;

        if ($status !== self::STATUS_ACTIVE || $this->access_ends_on === null) {
            return $status;
        }

        $today = $this->today();
        if ($today <= $this->access_ends_on->toDateString()) {
            return self::STATUS_ACTIVE;
        }

        return $today <= $this->graceEndsOn()?->toDateString() ? self::ACCESS_GRACE : self::ACCESS_READ_ONLY;
    }

    /** Whether records may be added or changed. */
    public function isWritable(): bool
    {
        return in_array($this->accessState(), [self::STATUS_ACTIVE, self::ACCESS_GRACE], true);
    }

    /** The last day on which everything still works. */
    public function graceEndsOn(): ?CarbonImmutable
    {
        return $this->access_ends_on?->toImmutable()->addDays(app(SubscriptionSettings::class)->get()['grace_days']);
    }

    /** Days until access ends. Negative once it has ended; null without an end date. */
    public function daysLeft(): ?int
    {
        return $this->access_ends_on === null
            ? null
            : (int) CarbonImmutable::parse($this->today())->diffInDays(CarbonImmutable::parse($this->access_ends_on->toDateString()));
    }

    /** Most active students allowed, or null for no limit. */
    public function studentLimit(): ?int
    {
        return $this->student_limit_override
            ?? ($this->plan_id !== null
                ? $this->plan?->student_limit
                : ($this->is_trial ? app(SubscriptionSettings::class)->get()['trial_student_limit'] : null));
    }

    private function today(): string
    {
        return CarbonImmutable::now($this->timezone ?: 'Asia/Karachi')->toDateString();
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by_id');
    }

    /**
     * @return BelongsToMany<User, $this, TenantMembership, 'pivot'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(TenantMembership::class)
            ->withPivot('role', 'branch_id', 'suspended_at', 'suspension_reason')
            ->withTimestamps()
            ->orderBy('users.name');
    }
}
