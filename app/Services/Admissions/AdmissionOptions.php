<?php

namespace App\Services\Admissions;

use App\Models\AcademicSession;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDepartment;
use App\Models\Branch;
use App\Models\Tenant;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * The madrasa's own choices about admission. A madrasa that never opened the
 * settings works with the defaults below, which ask for nothing extra.
 *
 * @phpstan-type Texts array{en: string, ur: string, ar: string}
 */
class AdmissionOptions
{
    private const NO_TEXT = ['en' => '', 'ur' => '', 'ar' => ''];

    private const DEFAULTS = [
        'general' => [
            // Empty lists mean "all of them"; no session means the current one.
            'session_ids' => [], 'branch_ids' => [], 'department_ids' => [],
            'min_age' => null, 'max_age' => null,
            'rules' => self::NO_TEXT,
        ],
        'online' => [
            'opens_on' => null, 'closes_on' => null, 'max_applications' => null,
            'documents_required' => false,
            'instructions' => self::NO_TEXT, 'closed_message' => self::NO_TEXT,
            // [{key, text: {en, ur, ar}}]: each must be ticked before sending.
            'declarations' => [],
        ],
        'numbers' => ['application_prefix' => 'A', 'student_prefix' => null, 'student_digits' => 4],
        'steps' => [
            'documents_required' => false, 'assessment_required' => false, 'interview_required' => false, 'fee_required' => false,
        ],
        'assessment' => ['place' => null, 'instructions' => self::NO_TEXT],
        'interview' => ['place' => null, 'instructions' => self::NO_TEXT],
        'messages' => ['channels' => [], 'events' => []],
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** @return array<string, array<string, mixed>> */
    public function all(?Tenant $madrasa = null): array
    {
        $saved = ($madrasa ?? $this->madrasa())->admission_settings ?? [];
        $all = [];
        foreach (self::DEFAULTS as $section => $defaults) {
            $all[$section] = [...$defaults, ...Arr::only((array) ($saved[$section] ?? []), array_keys($defaults))];
        }

        return $all;
    }

    public function get(string $key): mixed
    {
        return Arr::get($this->all(), $key);
    }

    public function on(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /** @return list<string> */
    public static function sections(): array
    {
        return array_keys(self::DEFAULTS);
    }

    /** @param  array<string, mixed>  $values */
    public function save(string $section, array $values): void
    {
        $madrasa = Tenant::query()->findOrFail($this->madrasa()->id);
        $madrasa->forceFill(['admission_settings' => [
            ...($madrasa->admission_settings ?? []),
            $section => Arr::only($values, array_keys(self::DEFAULTS[$section])),
        ]])->save();
        // The rest of this request reads the new choice.
        $this->madrasa()->setRawAttributes([...$this->madrasa()->getAttributes(), 'admission_settings' => $madrasa->getAttributes()['admission_settings']]);
    }

    /**
     * The text in the reader's language, or the nearest one that was written.
     *
     * @param  array<string, string|null>|null  $texts
     */
    public static function text(?array $texts, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $order = match ($locale) {
            'en' => ['en', 'ur', 'ar'],
            'ar' => ['ar', 'ur', 'en'],
            default => ['ur', 'en', 'ar'],
        };
        foreach ($order as $language) {
            if (filled($texts[$language] ?? null)) {
                return (string) $texts[$language];
            }
        }

        return '';
    }

    /**
     * Why families cannot apply on the website today, or null when they can:
     * plan, website, switch, not_yet, over, full or session.
     */
    public function closedBecause(Tenant $madrasa): ?string
    {
        $online = $this->all($madrasa)['online'];
        $today = $this->context->today()->toDateString();

        return match (true) {
            ! $madrasa->isWritable() => 'plan',
            ! PublicTenant::isOpen($madrasa) => 'website',
            ! $madrasa->admissions_open => 'switch',
            $online['opens_on'] !== null && $today < $online['opens_on'] => 'not_yet',
            $online['closes_on'] !== null && $today > $online['closes_on'] => 'over',
            AcademicSession::query()->active()->exists() && $this->sessions()->isEmpty() => 'session',
            $online['max_applications'] !== null && $this->received() >= (int) $online['max_applications'] => 'full',
            default => null,
        };
    }

    /** @return array{open: bool, website_open: bool, url: string|null, reason: string|null} The form on the website, for the office. */
    public function online(Tenant $madrasa): array
    {
        return [
            'open' => $madrasa->admissions_open,
            'website_open' => PublicTenant::isOpen($madrasa),
            'url' => $madrasa->slug === null ? null : route('madrasa-site.apply', ['site' => $madrasa->slug]),
            'reason' => $this->closedBecause($madrasa),
        ];
    }

    /** Applications from the website in the sessions that are open now. */
    public function received(): int
    {
        $sessions = $this->sessions();

        return AdmissionApplication::query()->where('channel', 'online')->whereNotIn('status', ['draft', 'rejected'])
            ->when($sessions->isNotEmpty(), fn ($query) => $query->whereIn('academic_session_id', $sessions->modelKeys()))
            ->count();
    }

    /**
     * Sessions a family can apply for: the chosen ones, else the current one.
     * A session whose own admission days are over is left out.
     *
     * @return Collection<int, AcademicSession>
     */
    public function sessions(bool $office = false): Collection
    {
        $chosen = (array) $this->get('general.session_ids');
        $today = Carbon::parse($this->context->today()->toDateString());

        return AcademicSession::query()->active()
            ->when(! $office, fn ($query) => $chosen === [] ? $query->where('is_current', true) : $query->whereIn('id', $chosen))
            ->orderByDesc('is_current')->orderByDesc('starts_at')->orderBy('id')->get()
            ->filter(fn (AcademicSession $session): bool => $office || $session->admissionsAreOpen($today))->values();
    }

    /** @return Collection<int, Branch> */
    public function branches(bool $office = false): Collection
    {
        $chosen = (array) $this->get('general.branch_ids');

        return Branch::query()->where('is_active', true)
            ->when(! $office && $chosen !== [], fn ($query) => $query->whereIn('id', $chosen))
            ->orderBy('name')->get();
    }

    /** @return Collection<int, AdmissionDepartment> */
    public function departments(bool $office = false): Collection
    {
        $chosen = (array) $this->get('general.department_ids');

        return AdmissionDepartment::query()->where('is_active', true)
            ->when(! $office && $chosen !== [], fn ($query) => $query->whereIn('id', $chosen))
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return list<array{key: string, text: array<string, string>}> */
    public function declarations(): array
    {
        return array_values((array) $this->get('online.declarations'));
    }

    private function madrasa(): Tenant
    {
        return $this->context->current() ?? abort(403);
    }
}
