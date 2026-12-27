<?php

namespace App\Services;

use App\Models\User;
use App\Support\PhotoName;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** The photo a person puts on their own account. */
class ProfilePhoto
{
    /** The longest side that is kept. */
    private const SIDE = 800;

    /** A picture is opened in memory, so a small file must not hold a huge one. */
    private const MAX_PIXELS = 16_000_000;

    /** @param  string  $field  The form field that a refusal is shown under. */
    public function replace(User $user, UploadedFile $file, string $field): void
    {
        $path = 'avatars/'.PhotoName::make('jpg');

        if (! Storage::disk('public')->put($path, $this->jpeg($file, $field))) {
            throw new RuntimeException('Unable to store the profile photo.');
        }

        try {
            $this->point($user, $path);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($path);

            throw $exception;
        }
    }

    public function remove(User $user): void
    {
        $this->point($user, null);
    }

    /** The old file goes only after the account no longer names it. */
    private function point(User $user, ?string $path): void
    {
        $previous = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($previous && $previous !== $path && ! Storage::disk('public')->delete($previous)) {
            Log::warning('Failed to remove a replaced profile photo.', ['user_id' => $user->id]);
        }
    }

    /**
     * Saved again as a new, smaller JPG. That drops the place where a phone took
     * the photo, and anything else carried in the file.
     */
    private function jpeg(UploadedFile $file, string $field): string
    {
        $contents = (string) $file->get();
        $size = @getimagesizefromstring($contents);
        $image = $size !== false && $size[0] * $size[1] <= self::MAX_PIXELS
            ? @imagecreatefromstring($contents)
            : false;

        if ($image === false) {
            throw ValidationException::withMessages([
                $field => __('This photo could not be opened. Choose a smaller JPG, PNG or WebP photo.'),
            ]);
        }

        $image = $this->upright($image, $file);
        $scale = min(1, self::SIDE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        // A JPG has no see-through parts: they become white, not black.
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, 88);

        return (string) ob_get_clean();
    }

    /** Phones store a photo lying down with a note on how to turn it; the note is dropped here. */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $note = @exif_read_data($file->getPathname());
        $degrees = match ((int) (is_array($note) ? ($note['Orientation'] ?? 1) : 1)) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $degrees === 0 ? $image : (imagerotate($image, $degrees, 0) ?: $image);
    }
}
