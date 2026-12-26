<?php

namespace App\Services;

use App\Models\Tenant;
use App\Tenancy\PlatformDatabase;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FileAttributes;

/**
 * How much room the files of a madrasa take, and whether more fit into its plan. Every upload is
 * added to a running total, because looking through all the files each time would be too slow. The
 * files themselves are counted at night, and again before an upload is refused. No file is ever
 * removed because of a limit. EnsureStorageRoom asks here before anything is saved.
 */
class MadrasaStorage
{
    public const MB = 1024 * 1024;

    private const DISKS = ['private', 'public'];

    /** Proofs of payment, sent to the platform. They are not the madrasa's own files. */
    private const NOT_ITS_OWN = 'plan-payments';

    /** In bytes, or null for no limit. */
    public function limit(Tenant $madrasa): ?int
    {
        $limit = $madrasa->planLimit(PlanLimits::STORAGE);

        return $limit === null ? null : $limit * self::MB;
    }

    /** In bytes. Counted now if that was never done. */
    public function used(Tenant $madrasa): int
    {
        return $madrasa->storage_bytes ?? $this->count($madrasa);
    }

    /** Looks at the files themselves, and writes down what they take. */
    public function count(Tenant $madrasa): int
    {
        $own = "tenants/{$madrasa->id}";
        $bytes = 0;
        foreach (self::DISKS as $disk) {
            foreach (Storage::disk($disk)->getDriver()->listContents($own, true) as $file) {
                if ($file instanceof FileAttributes && ! str_starts_with($file->path(), "{$own}/".self::NOT_ITS_OWN.'/')) {
                    $bytes += (int) $file->fileSize();
                }
            }
        }

        // Not through the model: nobody changed the madrasa.
        PlatformDatabase::table('tenants')->where('id', $madrasa->id)->update(['storage_bytes' => $bytes, 'storage_counted_at' => now()]);
        $madrasa->setAttribute('storage_bytes', $bytes)->syncOriginalAttribute('storage_bytes');

        return $bytes;
    }

    /** Takes room for new files, or says that there is not enough. */
    public function take(Tenant $madrasa, int $bytes): bool
    {
        $limit = $this->limit($madrasa);
        if ($limit === null || $bytes === 0) {
            $this->add($madrasa, $bytes);

            return true;
        }
        if ($this->fits($madrasa, $bytes, $limit)) {
            return true;
        }

        // Files may have been deleted since they were last counted.
        $this->count($madrasa);

        return $this->fits($madrasa, $bytes, $limit);
    }

    /** Without asking whether it fits. */
    public function add(Tenant $madrasa, int $bytes): void
    {
        // Not counted yet stays not counted, or the files from before would be forgotten.
        PlatformDatabase::table('tenants')->where('id', $madrasa->id)->whereNotNull('storage_bytes')->increment('storage_bytes', $bytes);
    }

    /** The files were not saved after all. */
    public function giveBack(Tenant $madrasa, int $bytes): void
    {
        PlatformDatabase::table('tenants')->where('id', $madrasa->id)->where('storage_bytes', '>=', $bytes)->decrement('storage_bytes', $bytes);
    }

    /** For people: "4.6", in GB. */
    public static function gigabytes(int $bytes): string
    {
        return (string) round($bytes / self::MB / 1024, 1);
    }

    /** Asked and written in one step, so that two uploads cannot both take the last room. */
    private function fits(Tenant $madrasa, int $bytes, int $limit): bool
    {
        return PlatformDatabase::table('tenants')->where('id', $madrasa->id)
            ->where('storage_bytes', '<=', $limit - $bytes)->increment('storage_bytes', $bytes) === 1;
    }
}
