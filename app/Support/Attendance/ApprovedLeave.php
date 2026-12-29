<?php

namespace App\Support\Attendance;

use App\Models\Company;
use App\Support\Leave\LeaveDays;
use Illuminate\Support\Facades\Schema;

/**
 * Approved leave, in the form a day's schedule needs.
 */
final readonly class ApprovedLeave
{
    /**
     * @param  array<int, array<string, array{name: string, isHalfDay: bool}>>  $days  By employee ID and date
     */
    private function __construct(private array $days) {}

    /**
     * @param  iterable<int>  $employeeIds
     */
    public static function during(Company $company, iterable $employeeIds, string $start, string $end): self
    {
        // Attendance also works before the leave tables are migrated.
        if (! Schema::hasTable('leave_requests')) {
            return new self([]);
        }

        return new self(array_map(
            fn (array $dates) => array_map(fn (array $entries) => [
                'name' => implode(' and ', array_unique(array_column($entries, 'name'))),
                // Two half days of leave make a whole day.
                'isHalfDay' => count($entries) === 1 && $entries[0]['half_day'] !== null,
            ], $dates),
            LeaveDays::forDates($company, $employeeIds, $start, $end),
        ));
    }

    public function name(int $employeeId, string $date): ?string
    {
        return $this->days[$employeeId][$date]['name'] ?? null;
    }

    public function isHalfDay(int $employeeId, string $date): bool
    {
        return $this->days[$employeeId][$date]['isHalfDay'] ?? false;
    }
}
