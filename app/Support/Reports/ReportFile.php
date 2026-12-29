<?php

namespace App\Support\Reports;

use App\Support\SafeSpreadsheet;
use Illuminate\Http\Exceptions\HttpResponseException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sends a report as a PDF, Excel or CSV file.
 */
final class ReportFile
{
    public const array FORMATS = ['pdf', 'xlsx', 'csv'];

    private const array CONTENT_TYPES = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
    ];

    /**
     * @param  'pdf'|'xlsx'|'csv'  $format
     * @param  string  $name  File name without the extension
     * @param  list<string>  $details  Lines under the title of the PDF, such as the period
     * @param  bool  $showNumbers  Write government numbers in full
     */
    public static function download(
        ReportTable $table, string $format, string $company, string $title, array $details, string $name, bool $showNumbers = false,
    ): BinaryFileResponse {
        if ($format === 'pdf' && count($table->rows) > ReportPdf::MAX_ROWS) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('This list is too long for a PDF. Choose a shorter period, or export it to Excel.'),
            ]);

            throw new HttpResponseException(back());
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'rep');

        if ($format === 'pdf') {
            if (array_filter($table->columns, fn (ReportColumn $column) => $column->type === 'money') !== []) {
                $details[] = 'Amounts are in Philippine pesos (₱).';
            }

            file_put_contents($path, ReportPdf::render($table, $company, $title, $details, $showNumbers));
        } else {
            SafeSpreadsheet::write(
                $path, $format, mb_substr($title, 0, 31),
                array_map(fn (ReportColumn $column) => $column->label, $table->columns),
                $table->forSpreadsheet($showNumbers), $table->totalsForSpreadsheet(),
            );
        }

        return response()->download($path, "{$name}.{$format}", [
            'Content-Type' => self::CONTENT_TYPES[$format],
            'Cache-Control' => 'no-store, private',
        ])->setPrivate()->deleteFileAfterSend();
    }
}
