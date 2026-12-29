<?php

namespace App\Support\Reports;

use App\Models\Company;

/**
 * What the owner asked to see. The controller has checked every value.
 */
final readonly class ReportQuery
{
    /**
     * @param  string  $start  Y-m-d. For a yearly or monthly view, the first day of it
     * @param  string  $status  current, any, or an employee status
     */
    public function __construct(
        public Company $company,
        public string $view,
        public string $start,
        public string $end,
        public ?string $search = null,
        public ?int $department = null,
        public string $status = 'current',
        public ?int $leaveType = null,
        public ?int $run = null,
    ) {}
}
