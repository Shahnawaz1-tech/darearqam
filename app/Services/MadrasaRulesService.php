<?php

namespace App\Services;

use App\Models\MadrasaRuleVersion;
use App\Tenancy\PlatformDatabase;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Contracts\View\View;

/** Version lifecycle operations. Callers must establish the permitted context before use. */
class MadrasaRulesService
{
    public function printDocument(MadrasaRuleVersion $version, string $locale, string $institutionName, ?string $logo, array $labels): View
    {
        return view('documents.madrasa-rules', [
            'version' => $version,
            'rules' => $version->rules()->get(),
            'locale' => $locale,
            'institutionName' => $institutionName,
            'logo' => $logo,
            'labels' => $labels,
        ]);
    }

    public function forDisplay(MadrasaRuleVersion $version): array
    {
        $version->loadMissing('rules');

        return [
            'id' => (string) $version->id,
            'title' => $version->title,
            'description' => $version->description ?? '',
            'version_number' => $version->version_number,
            'status' => $version->status,
            'effective_date' => $version->effective_date?->format('Y-m-d') ?? '',
            'created_at' => $version->created_at?->toISOString() ?? '',
            'rules' => $version->rules->map(fn ($rule) => [
                'id' => (string) $rule->id,
                'rule_number' => $rule->rule_number,
                'title' => $rule->title ?? '',
                'content_ur' => $rule->content_ur,
                'content_en' => $rule->content_en ?? '',
                'content_ar' => $rule->content_ar ?? '',
                'is_active' => $rule->is_active,
            ])->values()->all(),
        ];
    }

    public function createDraft(int $tenantId, int $actorId, array $data): MadrasaRuleVersion
    {
        $this->validateDraft($data);

        return DB::transaction(function () use ($tenantId, $actorId, $data) {
            $this->lockTenant($tenantId);
            $number = (int) MadrasaRuleVersion::where('tenant_id', $tenantId)->max('version_number') + 1;
            $version = MadrasaRuleVersion::create([
                'tenant_id' => $tenantId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'effective_date' => $data['effective_date'] ?? null,
                'version_number' => $number,
                'status' => 'draft',
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);
            $version->rules()->createMany($this->ruleRows($data['rules'] ?? []));

            return $version->load('rules');
        });
    }

    public function updateDraft(MadrasaRuleVersion $version, int $actorId, array $data): MadrasaRuleVersion
    {
        $this->validateDraft($data);

        return DB::transaction(function () use ($version, $actorId, $data) {
            $version = MadrasaRuleVersion::lockForUpdate()->findOrFail($version->id);
            $this->requireDraft($version);
            $version->update([
                ...array_intersect_key($data, array_flip(['title', 'description', 'effective_date'])),
                'updated_by' => $actorId,
            ]);
            if (! array_key_exists('rules', $data)) {
                return $version->load('rules');
            }
            $existing = $version->rules()->get()->keyBy('id');
            $rows = $this->ruleRows($data['rules'] ?? []);
            $ids = collect($rows)->pluck('id')->filter()->values();
            if ($ids->duplicates()->isNotEmpty() || $ids->diff($existing->keys())->isNotEmpty()) {
                throw new DomainException('The draft contains invalid rule identifiers.');
            }

            // Move existing numbers aside before applying a reordered set.
            $offset = max((int) $existing->max('rule_number'), (int) collect($rows)->max('rule_number')) + 1;
            $index = 0;
            foreach ($existing as $item) {
                $item->update(['rule_number' => $offset + $index++]);
            }
            foreach ($existing as $id => $item) {
                if (! $ids->contains($id)) {
                    $item->delete();
                }
            }
            foreach ($rows as $row) {
                $id = $row['id'] ?? null;
                unset($row['id']);
                if ($id) {
                    $existing->get($id)->update($row);
                } else {
                    $version->rules()->create($row);
                }
            }

            return $version->load('rules');
        });
    }

    public function copyDraft(MadrasaRuleVersion $source, int $actorId): MadrasaRuleVersion
    {
        return DB::transaction(function () use ($source, $actorId) {
            $this->lockTenant($source->tenant_id);
            $source = MadrasaRuleVersion::lockForUpdate()->findOrFail($source->id);
            $source->load('rules');

            return $this->createDraft($source->tenant_id, $actorId, [
                'title' => $source->title,
                'description' => $source->description,
                'rules' => $source->rules->map(fn ($rule) => $rule->only([
                    'rule_number', 'title', 'content_ur', 'content_en', 'content_ar', 'is_active',
                ]))->all(),
            ]);
        });
    }

    public function publish(MadrasaRuleVersion $version, int $actorId): MadrasaRuleVersion
    {
        return DB::transaction(function () use ($version, $actorId) {
            $this->lockTenant($version->tenant_id);
            $version = MadrasaRuleVersion::lockForUpdate()->findOrFail($version->id);
            $this->requireDraft($version);
            $rules = $version->rules()->get();
            if (! $rules->contains('is_active', true)) {
                throw new DomainException('At least one active rule is required.');
            }
            $this->validateDraft(['title' => $version->title, 'rules' => $rules->toArray()]);
            MadrasaRuleVersion::where('tenant_id', $version->tenant_id)
                ->where('status', 'published')->update(['status' => 'archived', 'updated_by' => $actorId]);
            $version->update([
                'status' => 'published', 'published_at' => now(),
                'published_by' => $actorId, 'updated_by' => $actorId,
            ]);

            return $version->load('rules');
        });
    }

    public function archive(MadrasaRuleVersion $version, int $actorId): MadrasaRuleVersion
    {
        return DB::transaction(function () use ($version, $actorId) {
            $this->lockTenant($version->tenant_id);
            $version = MadrasaRuleVersion::lockForUpdate()->findOrFail($version->id);
            if ($version->status !== 'published') {
                throw new DomainException('Only published versions can be archived.');
            }
            $version->update(['status' => 'archived', 'updated_by' => $actorId]);

            return $version->load('rules');
        });
    }

    private function requireDraft(MadrasaRuleVersion $version): void
    {
        if ($version->status !== 'draft') {
            throw new DomainException('Only drafts can be edited or published.');
        }
    }

    private function lockTenant(int $tenantId): void
    {
        PlatformDatabase::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    private function validateDraft(array $data): void
    {
        Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'effective_date' => ['nullable', 'date_format:Y-m-d'],
            'rules' => ['sometimes', 'array'],
            'rules.*.id' => ['nullable', 'integer'],
            'rules.*.rule_number' => ['required', 'integer', 'min:1', 'max:1000000', 'distinct'],
            'rules.*.title' => ['nullable', 'string', 'max:255'],
            'rules.*.content_ur' => ['required', 'string'],
            'rules.*.content_en' => ['nullable', 'string'],
            'rules.*.content_ar' => ['nullable', 'string'],
            'rules.*.is_active' => ['required', 'boolean'],
        ])->validate();
    }

    private function ruleRows(array $rules): array
    {
        return array_map(fn ($rule) => array_intersect_key($rule, array_flip([
            'id', 'rule_number', 'title', 'content_ur', 'content_en', 'content_ar', 'is_active',
        ])), $rules);
    }
}
