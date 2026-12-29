<?php

namespace App\Support\Reports;

use App\Support\PayPeriods;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/**
 * Prints a report table, in the style of the pdf.layout view.
 *
 * The lines are drawn one by one. Laying out the same table as HTML runs out
 * of memory at a few hundred rows.
 */
final class ReportPdf
{
    /**
     * Wider tables are printed in landscape.
     */
    private const float PORTRAIT_WIDTH = 7;

    /**
     * Longer lists take too long to print, and nobody reads 300 pages.
     */
    public const int MAX_ROWS = 10_000;

    private const float MARGIN = 36;

    private const float PADDING = 4;

    private const array INK = [0.10, 0.09, 0.07];

    private const array GREY = [0.42, 0.39, 0.34];

    private const array LINE = [0.87, 0.84, 0.78];

    private const array GOLD = [0.72, 0.54, 0.17];

    private readonly CPDF $canvas;

    private readonly FontMetrics $metrics;

    private readonly string $regular;

    private readonly string $bold;

    private readonly float $size;

    /** @var list<float> */
    private array $widths = [];

    private float $y = self::MARGIN;

    /** @var array<string, float> */
    private array $measured = [];

    private function __construct(private readonly ReportTable $table, private readonly bool $showNumbers)
    {
        $fonts = storage_path('framework/cache/pdf-fonts');
        File::ensureDirectoryExists($fonts);

        $units = array_sum(array_map(fn (ReportColumn $column) => $column->width, $table->columns));
        $pdf = new Dompdf(new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'fontCache' => $fonts,
            'tempDir' => $fonts,
        ]));
        $this->canvas = new CPDF('a4', $units > self::PORTRAIT_WIDTH ? 'landscape' : 'portrait', $pdf);
        $this->metrics = new FontMetrics($this->canvas, $pdf->getOptions());
        $this->regular = (string) $this->metrics->getFont('DejaVu Sans');
        $this->bold = (string) $this->metrics->getFont('DejaVu Sans', 'bold');
        $this->size = count($table->columns) > 12 ? 6.5 : 7.5;

        foreach ($table->columns as $column) {
            $this->widths[] = $column->width / $units * ($this->canvas->get_width() - 2 * self::MARGIN);
        }
    }

    /**
     * @param  list<string>  $details
     */
    public static function render(ReportTable $table, string $company, string $title, array $details, bool $showNumbers): string
    {
        return (new self($table, $showNumbers))->draw($company, $title, $details);
    }

    /**
     * @param  list<string>  $details
     */
    private function draw(string $company, string $title, array $details): string
    {
        $width = $this->canvas->get_width() - 2 * self::MARGIN;
        $this->canvas->add_info('Title', "{$title}, {$company}");

        $this->paragraph($company, $this->regular, 9, self::INK, $width);
        $this->paragraph($title, $this->bold, 14, self::INK, $width);
        $this->canvas->filled_rectangle(self::MARGIN, $this->y + 4, $width, 2, self::GOLD);
        $this->y += 14;

        foreach ($details as $detail) {
            $this->paragraph($detail, $this->regular, 8, self::GREY, $width);
        }

        $this->y += 8;

        if ($this->table->rows === []) {
            $this->paragraph('Nothing to list for this period and these filters.', $this->regular, 8.5, self::INK, $width);
        } else {
            $this->rows();
        }

        $bottom = $this->canvas->get_height() - 28;
        $this->canvas->page_text(self::MARGIN, $bottom, 'Made on '.now(PayPeriods::TIMEZONE)->format('j F Y, g:i A'), $this->regular, 7, self::GREY);
        $this->canvas->page_text($this->canvas->get_width() - 100, $bottom, 'Page {PAGE_NUM} of {PAGE_COUNT}', $this->regular, 7, self::GREY);

        return (string) $this->canvas->output();
    }

    private function rows(): void
    {
        $this->header();

        foreach ($this->table->rows as $row) {
            $this->row(array_map(
                fn (ReportColumn $column) => ReportTable::text($column, $row[$column->key] ?? null, $this->showNumbers),
                $this->table->columns,
            ), $this->regular, self::LINE);
        }

        $totals = $this->table->totals();

        if ($totals !== []) {
            $this->row(array_map(
                fn (ReportColumn $column, int $index) => match (true) {
                    $index === 0 => 'Total',
                    isset($totals[$column->key]) => ReportTable::text($column, $totals[$column->key]),
                    default => '',
                },
                $this->table->columns, array_keys($this->table->columns),
            ), $this->bold, self::INK);
        }
    }

    private function header(): void
    {
        $this->row(array_map(fn (ReportColumn $column) => $column->label, $this->table->columns), $this->bold, self::INK, isHeader: true);
    }

    /**
     * @param  list<string>  $cells
     * @param  array{float, float, float}  $line
     */
    private function row(array $cells, string $font, array $line, bool $isHeader = false): void
    {
        $lines = [];
        $sizes = [];

        foreach ($cells as $index => $text) {
            $fits = $this->widths[$index] - 2 * self::PADDING;
            // An amount broken over two lines is easy to misread.
            $isAmount = ! $isHeader && $this->table->columns[$index]->isNumeric();
            $sizes[] = $isAmount ? $this->size * min(1, $fits / max(1, $this->width($text, $font, $this->size))) : $this->size;
            $lines[] = $isAmount ? [$text] : $this->wrap($text, $font, $this->size, $fits);
        }

        $height = max(1, ...array_map(count(...), $lines)) * $this->size * 1.35 + 2 * self::PADDING;

        if (! $isHeader && $this->y + $height > $this->canvas->get_height() - 44) {
            $this->canvas->new_page();
            $this->y = self::MARGIN;
            $this->header();
        }

        $x = self::MARGIN;

        foreach ($lines as $index => $parts) {
            foreach ($parts as $number => $part) {
                $left = $this->table->columns[$index]->isNumeric()
                    ? $x + $this->widths[$index] - self::PADDING - $this->width($part, $font, $sizes[$index])
                    : $x + self::PADDING;
                $this->canvas->text($left, $this->y + self::PADDING + $number * $this->size * 1.35, $part, $font, $sizes[$index], self::INK);
            }

            $x += $this->widths[$index];
        }

        $this->y += $height;
        $this->canvas->line(self::MARGIN, $this->y, $x, $this->y, $line, $isHeader ? 1 : 0.5);
    }

    /**
     * @param  array{float, float, float}  $color
     */
    private function paragraph(string $text, string $font, float $size, array $color, float $width): void
    {
        foreach ($this->wrap($text, $font, $size, $width) as $line) {
            $this->canvas->text(self::MARGIN, $this->y, $line, $font, $size, $color);
            $this->y += $size * 1.4;
        }
    }

    /**
     * Break text into lines that fit. Words wider than a line are cut.
     *
     * @return non-empty-list<string>
     */
    private function wrap(string $text, string $font, float $size, float $width): array
    {
        if ($this->width($text, $font, $size) <= $width) {
            return [$text];
        }

        $lines = [];
        $line = '';

        foreach (preg_split('/\s+|(?<=-)/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $joined = $line === '' || str_ends_with($line, '-') ? $line.$word : "{$line} {$word}";

            if ($this->width($joined, $font, $size) <= $width) {
                $line = $joined;

                continue;
            }

            if ($line !== '') {
                $lines[] = $line;
            }

            $line = '';

            foreach (mb_str_split($word) as $letter) {
                if ($line !== '' && $this->width($line.$letter, $font, $size) > $width) {
                    $lines[] = $line;
                    $line = '';
                }

                $line .= $letter;
            }
        }

        return [...$lines, $line];
    }

    private function width(string $text, string $font, float $size): float
    {
        return $this->measured["{$font}|{$size}|{$text}"] ??= $this->metrics->getTextWidth($text, $font, $size);
    }
}
