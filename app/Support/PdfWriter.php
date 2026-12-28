<?php

namespace App\Support;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Turns a page into a PDF file on the server, for reports that are downloaded
 * or sent. Pictures are handed over as bytes: the writer never opens an address.
 */
class PdfWriter
{
    private const RTL = ['ur', 'ar'];

    /** In pixels, sharp enough for print. */
    private const LONGEST_SIDE = 360;

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  view-string  $view  Tables only; the writer knows no flex or grid.
     * @param  array<string, mixed>  $data
     * @param  array<string, string|null>  $pictures  Name => bytes, used as <img src="var:name">.
     */
    public function make(string $view, array $data, string $title, array $pictures = []): string
    {
        $rtl = in_array(app()->getLocale(), self::RTL, true);
        $folder = storage_path('framework/cache/pdf');
        File::ensureDirectoryExists($folder);
        $pdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $folder,
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14, 'margin_footer' => 6,
            'default_font' => $rtl ? 'xbriyaz' : 'dejavusanscondensed',
            // Names in Urdu inside an English report, and the other way round.
            'useSubstitutions' => true, 'backupSubsFont' => ['dejavusanscondensed', 'xbriyaz'],
            'autoScriptToLang' => true, 'autoArabic' => true, 'autoLangToFont' => true,
            // Nothing is fetched from anywhere while a report is made.
            'whitelistStreamWrappers' => [],
        ]);
        $pdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        $pdf->SetTitle($title);
        $pdf->SetCreator((string) config('app.name'));
        $pdf->setFooter('{PAGENO} / {nbpg}');
        $pictures = array_filter(['logo' => $this->logo(), ...$pictures], self::isPicture(...));
        foreach ($pictures as $name => $bytes) {
            $pdf->imageVars[$name] = self::small($bytes);
        }
        $pdf->WriteHTML(view($view, [...$data, 'rtl' => $rtl, 'tenant' => $this->context->current(), 'title' => $title, 'pictures' => array_fill_keys(array_keys($pictures), true)])->render());

        return (string) $pdf->Output('', Destination::STRING_RETURN);
    }

    public static function answer(string $pdf, string $name): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.self::fileName($name).'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Safe in a header and on every phone. */
    public static function fileName(string $name): string
    {
        return (str($name)->chopEnd('.pdf')->ascii()->replaceMatches('/[^A-Za-z0-9]+/', '-')->trim('-')->lower()->limit(80, '')->toString() ?: 'report').'.pdf';
    }

    private function logo(): ?string
    {
        $path = $this->context->current() instanceof Tenant ? (string) $this->context->current()->logo_path : '';
        $disk = Storage::disk('public');

        return $path !== '' && ! str_contains($path, '..') && $disk->exists($path) ? $disk->get($path)
            : (is_file(public_path('madrasa-logo.png')) ? (string) file_get_contents(public_path('madrasa-logo.png')) : null);
    }

    /** A logo of a megabyte would make every report as heavy. On paper it is three centimetres wide. */
    private static function small(string $bytes): string
    {
        $picture = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bytes) : false;
        if ($picture === false) {
            return $bytes;
        }
        [$width, $height] = [imagesx($picture), imagesy($picture)];
        $scale = self::LONGEST_SIDE / max($width, $height);
        if ($scale >= 1) {
            return $bytes;
        }
        $copy = imagecreatetruecolor(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)));
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $picture, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height);
        ob_start();
        imagepng($copy, null, 9);

        return (string) ob_get_clean();
    }

    /** Only kinds the writer can draw, and none so large that it takes the server's memory. */
    private static function isPicture(?string $bytes): bool
    {
        if ($bytes === null || $bytes === '' || strlen($bytes) > 4 * 1024 * 1024) {
            return false;
        }
        $size = @getimagesizefromstring($bytes);

        return $size !== false && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true) && $size[0] * $size[1] <= 16_000_000;
    }
}
