<?php

namespace App\Models;

use App\Models\Concerns\OnPlatform;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A domain that belongs to a madrasa, such as jamia-example.edu.pk. It opens the
 * madrasa only once verified. MadrasaDomains is the one place that changes it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $host
 * @property string $token
 * @property Carbon|null $checked_at
 * @property Carbon|null $verified_at
 * @property bool $is_primary
 * @property string|null $added_by_name
 * @property Carbon|null $created_at
 * @property-read Tenant|null $madrasa
 */
class TenantDomain extends Model
{
    use OnPlatform;

    protected $fillable = ['tenant_id', 'host', 'token', 'added_by', 'added_by_name'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'verified_at' => 'datetime', 'is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function madrasa(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** The DNS record that proves control: its name, and what must be in it. */
    public function recordName(): string
    {
        return '_madrasa-verify.'.$this->host;
    }

    public function recordValue(): string
    {
        return 'madrasa-verify='.$this->token;
    }
}
