<?php

namespace App\Support\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a Blade view into a PDF. Views extend pdf.layout, which sets a font
 * that has the peso sign.
 *
 * Nothing is fetched while rendering: no web addresses, scripts or PHP in the
 * document. Pass images as data URIs.
 */
final class PdfDocument
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function render(string $view, array $data = [], bool $landscape = false): string
    {
        $fonts = storage_path('framework/cache/pdf-fonts');
        File::ensureDirectoryExists($fonts);

        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'defaultPaperSize' => 'a4',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'allowedProtocols' => ['data://' => ['rules' => []]],
            'fontCache' => $fonts,
            'tempDir' => $fonts,
        ]);

        $pdf = new Dompdf($options);
        $pdf->setPaper('a4', $landscape ? 'landscape' : 'portrait');
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return (string) $pdf->output();
    }

    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $filename, bool $landscape = false): Response
    {
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename), '-');

        return response(self::render($view, $data, $landscape), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
            // Pay is private: no copy in shared or browser caches.
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
