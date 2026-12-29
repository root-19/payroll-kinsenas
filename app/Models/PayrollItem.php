<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\SalaryType;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One employee in one payroll, as it was when the payroll was worked out.
 *
 * @property int $id
 * @property int $payroll_run_id
 * @property int|null $employee_id
 * @property string $employee_number
 * @property string $employee_name
 * @property string $list_name
 * @property int|null $department_id
 * @property string|null $department
 * @property string|null $position
 * @property SalaryType $salary_type
 * @property numeric-string $monthly_rate
 * @property numeric-string $daily_rate
 * @property numeric-string $hourly_rate
 * @property numeric-string $work_days_per_year
 * @property bool $is_minimum_wage_earner
 * @property array<string, string|null>|null $masked_numbers
 * @property numeric-string $basic_earned
 * @property numeric-string $gross
 * @property numeric-string $benefits
 * @property numeric-string $taxable
 * @property numeric-string $deductions
 * @property numeric-string $net
 * @property numeric-string $sss_employee
 * @property numeric-string $sss_employer
 * @property numeric-string $sss_ec
 * @property numeric-string $mpf_employee
 * @property numeric-string $mpf_employer
 * @property numeric-string $philhealth_employee
 * @property numeric-string $philhealth_employer
 * @property numeric-string $pagibig_employee
 * @property numeric-string $pagibig_employer
 * @property numeric-string $withholding_tax
 * @property int $unrecorded_days
 * @property list<array<string, mixed>>|null $days
 * @property list<string>|null $warnings
 * @property array<string, numeric-string>|null $year_to_date
 * @property-read PayrollRun $run
 * @property-read Employee|null $employee
 */
#[Hidden(['masked_numbers', 'days'])]
class PayrollItem extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'salary_type' => SalaryType::class, 'is_minimum_wage_earner' => 'boolean', 'masked_numbers' => 'array',
            'days' => 'array', 'warnings' => 'array', 'year_to_date' => 'array',
            'monthly_rate' => 'decimal:2', 'daily_rate' => 'decimal:2', 'hourly_rate' => 'decimal:2', 'work_days_per_year' => 'decimal:1',
            'basic_earned' => 'decimal:2', 'gross' => 'decimal:2', 'benefits' => 'decimal:2', 'taxable' => 'decimal:2',
            'deductions' => 'decimal:2', 'net' => 'decimal:2', 'sss_employee' => 'decimal:2', 'sss_employer' => 'decimal:2',
            'sss_ec' => 'decimal:2', 'mpf_employee' => 'decimal:2', 'mpf_employer' => 'decimal:2',
            'philhealth_employee' => 'decimal:2', 'philhealth_employer' => 'decimal:2', 'pagibig_employee' => 'decimal:2',
            'pagibig_employer' => 'decimal:2', 'withholding_tax' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * @return HasMany<PayrollLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('sort')->orderBy('id');
    }
}
