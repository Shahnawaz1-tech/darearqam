<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Tenancy\MadrasaHost;
use Illuminate\Http\JsonResponse;

/** What a phone calls the installed app. At a madrasa's own address: that madrasa. */
class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $madrasa = MadrasaHost::current() ?? abort(404);
        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        return response()->json([
            ...$manifest,
            'name' => $madrasa->name,
            'short_name' => mb_substr($madrasa->name, 0, 20),
            // Include raster icons for mobile browsers that require PNG sizes.
            'icons' => [
                ['src' => '/images/madrasa.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                ...$manifest['icons'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
