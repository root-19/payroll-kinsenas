<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Models\Company;
use App\Models\Employee;

/**
 * This month's payroll, estimated from the basic pay of active employees.
 */
final readonly class PayrollEstimate
{
    /**
     * @param  numeric-string  $gross
     * @param  numeric-string  $deductions
     * @param  numeric-string  $net
     * @param  list<array<string, mixed>>  $employees  The first few, by last name
     */
    private function __construct(
        public int $headcount,
        public string $gross,
        public string $deductions,
        public string $net,
        public array $employees,
    ) {}

    public static function for(?Company $company, int $listed = 5): self
    {
        $gross = $deductions = $net = '0.00';
        $rows = [];

        // Only the columns shown or needed to work out the pay.
        $employees = $company?->employees()
            ->where('status', EmployeeStatus::Active)
            ->with('position:id,title')
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'company_id', 'position_id', 'first_name', 'last_name', 'suffix', 'photo_path', 'salary_type', 'basic_pay', 'work_days_per_year']) ?? [];

        foreach ($employees as $employee) {
            // The rates need the company's days per year.
            $employee->setRelation('company', $company);

            $pay = MonthlyPay::from($employee->rates()->monthly);
            $gross = bcadd($gross, $pay->gross, 2);
            $deductions = bcadd($deductions, $pay->deductions, 2);
            $net = bcadd($net, $pay->net, 2);

            if (count($rows) < $listed) {
                $rows[] = self::row($employee, $pay);
            }
        }

        return new self(count($employees), $gross, $deductions, $net, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(Employee $employee, MonthlyPay $pay): array
    {
        return [
            'id' => $employee->id,
            'name' => $employee->fullName(),
            'initials' => mb_strtoupper(mb_substr($employee->first_name, 0, 1).mb_substr($employee->last_name, 0, 1)),
            'photo' => $employee->photoUrl(),
            'position' => $employee->position?->title,
            'pay' => $pay->toArray(),
        ];
    }
}
