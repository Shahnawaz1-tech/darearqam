<?php

namespace App\Models;

use App\Enums\OnlineGateway;
use App\Models\Concerns\OnPlatform;
use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The platform owner's account with a payment gateway. Its keys are stored
 * encrypted, are never sent to a page and are read only to talk to the gateway.
 *
 * @property int $id
 * @property OnlineGateway $name
 * @property bool $live
 * @property bool $enabled
 * @property array<string, string>|null $credentials
 * @property Carbon|null $keys_saved_at
 * @property Carbon|null $tested_at
 * @property string|null $updated_by_name
 * @property Carbon|null $updated_at
 */
class PaymentGateway extends Model
{
    use OnPlatform;

    protected $attributes = ['live' => false, 'enabled' => false];

    protected $fillable = ['name', 'live', 'enabled', 'credentials', 'keys_saved_at', 'tested_at', 'updated_by_name'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'name' => OnlineGateway::class, 'live' => 'boolean', 'enabled' => 'boolean', 'credentials' => 'encrypted:array',
            'keys_saved_at' => 'datetime', 'tested_at' => 'datetime',
        ];
    }

    /** False until the tables of online payments are made. Everything else keeps working without them. */
    public static function ready(): bool
    {
        return once(fn (): bool => PlatformDatabase::connection()->getSchemaBuilder()->hasTable('plan_checkouts'));
    }

    public static function named(OnlineGateway $which): ?self
    {
        return self::ready() ? self::query()->where('name', $which->value)->first() : null;
    }

    /** @return list<self> the ones madrasas can pay with now */
    public static function open(): array
    {
        return self::ready()
            ? array_values(self::query()->where('enabled', true)->orderBy('id')->get()->filter->isOpen()->all())
            : [];
    }

    /** Only real money, and only after a test payment came through with the same keys. */
    public function isOpen(): bool
    {
        return $this->enabled && $this->live && $this->tested_at !== null && $this->hasKeys();
    }

    /** @return array<string, string> empty when none are saved, or when they were encrypted with another application key */
    public function keys(): array
    {
        return rescue(fn (): array => $this->credentials ?? [], [], report: false);
    }

    public function key(string $name): string
    {
        return $this->keys()[$name] ?? '';
    }

    public function hasKeys(): bool
    {
        return $this->keys() !== [];
    }

    /** The gateway's address for real or for test payments. */
    public function url(string $path): string
    {
        return rtrim((string) config("gateways.{$this->name->value}.".($this->live ? 'live' : 'test')), '/').$path;
    }
}
