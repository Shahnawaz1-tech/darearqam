<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Where the logo files of the madrasas are kept. */
class MadrasaLogo
{
    /** @return list<string> */
    public static function rules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
    }

    /** Saves the file only. The caller writes the path to the madrasa. */
    public function store(Tenant $madrasa, UploadedFile $file): string
    {
        $path = $file->store("tenants/{$madrasa->id}/branding", 'public');

        if (! is_string($path)) {
            throw new RuntimeException('The tenant logo could not be stored.');
        }

        return $path;
    }

    /** A file that stays behind is only noted: the new logo is already saved. */
    public function delete(Tenant $madrasa, ?string $path): void
    {
        if ($path !== null && ! Storage::disk('public')->delete($path)) {
            logger()->warning('Unable to remove a tenant logo.', ['tenant_id' => $madrasa->id, 'path' => $path]);
        }
    }
}
