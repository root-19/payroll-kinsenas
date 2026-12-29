<?php

namespace App\Support\Reports;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What the reports on approved payrolls share.
 */
trait ReadsPayroll
{
    /**
     * The payroll tables come with a later migration than the reports.
     */
    private static function hasPayroll(): bool
    {
        return Schema::hasTable('payroll_items') && Schema::hasTable('payroll_lines');
    }

    private static function centavos(mixed $amount): int
    {
        return is_numeric($amount) ? (int) round((float) $amount * 100) : 0;
    }

    /**
     * Match every word of the search with the name or employee ID.
     */
    private static function matches(?string $search, string $name, string $number): bool
    {
        $text = Str::ascii("{$name} {$number}");

        foreach (preg_split('/[\s,]+/u', Str::ascii((string) $search), flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (mb_stripos($text, $word) === false) {
                return false;
            }
        }

        return true;
    }
}
