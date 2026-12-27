<?php

namespace App\Models\Concerns;

use App\Tenancy\PlatformDatabase;
use Illuminate\Database\Eloquent\Model;

/**
 * For records of the platform: accounts, madrasas, plans. They stay in the
 * platform's database while a madrasa with a database of its own is active.
 */
trait OnPlatform
{
    public function initializeOnPlatform(): void
    {
        $this->connection ??= PlatformDatabase::name();
    }

    /**
     * Laravel would look for the branch of an account where the account is. It is
     * where the active madrasa has its records.
     *
     * @template TRelatedModel of Model
     *
     * @param  class-string<TRelatedModel>  $class
     * @return TRelatedModel
     */
    protected function newRelatedInstance($class)
    {
        return new $class;
    }
}
