<?php

namespace App\Support\Payroll;

use App\Enums\TaxTreatment;

/**
 * The lines and totals of one payslip while it is worked out.
 *
 * @phpstan-type Line array{section: string, code: string, label: string, detail: string|null, amount: numeric-string, tax_treatment: string|null, payroll_loan_id: int|null, leave_year_closing_line_id: int|null, payroll_adjustment_id: int|null}
 */
final class PayResult
{
    public const array CONTRIBUTIONS = [
        'sss_employee', 'sss_employer', 'sss_ec', 'mpf_employee', 'mpf_employer',
        'philhealth_employee', 'philhealth_employer', 'pagibig_employee', 'pagibig_employer',
    ];

    /** @var list<Line> */
    public array $lines = [];

    /** @var numeric-string */
    public string $basicEarned = '0.00';

    /** @var numeric-string */
    public string $taxable = '0.00';

    /** @var array<string, numeric-string> */
    public array $contributions = [];

    /** @var numeric-string */
    public string $withholdingTax = '0.00';

    /** @var list<string> */
    public array $warnings = [];

    public int $unrecordedDays = 0;

    /**
     * Add a line, unless it comes to nothing.
     *
     * @param  numeric-string  $amount
     */
    public function add(
        string $section,
        string $code,
        string $label,
        string $amount,
        ?string $detail = null,
        ?TaxTreatment $tax = null,
        ?int $loanId = null,
        ?int $closingLineId = null,
        ?int $adjustmentId = null,
    ): void {
        if (Money::isZero($amount)) {
            return;
        }

        $this->lines[] = [
            'section' => $section,
            'code' => $code,
            'label' => $label,
            'detail' => $detail,
            'amount' => $amount,
            'tax_treatment' => $tax?->value,
            'payroll_loan_id' => $loanId,
            'leave_year_closing_line_id' => $closingLineId,
            'payroll_adjustment_id' => $adjustmentId,
        ];
    }

    /**
     * @return numeric-string
     */
    public function total(string $section, ?TaxTreatment $tax = null): string
    {
        return Money::sum(array_map(
            fn (array $line) => $line['amount'],
            array_filter($this->lines, fn (array $line) => $line['section'] === $section
                && ($tax === null || $line['tax_treatment'] === $tax->value)),
        ));
    }

    /**
     * @param  list<string>  $codes
     * @return numeric-string
     */
    public function totalOf(array $codes): string
    {
        return Money::sum(array_map(
            fn (array $line) => $line['amount'],
            array_filter($this->lines, fn (array $line) => in_array($line['code'], $codes, true)),
        ));
    }

    /**
     * @return numeric-string
     */
    public function gross(): string
    {
        return $this->total('earning');
    }

    /**
     * Everything taken off, including contributions and tax.
     *
     * @return numeric-string
     */
    public function deductions(): string
    {
        return bcadd($this->total('deduction'), $this->total('contribution'), 2);
    }

    /**
     * @return numeric-string
     */
    public function net(): string
    {
        return Money::minus($this->gross(), $this->deductions());
    }

    /**
     * @return numeric-string
     */
    public function benefits(): string
    {
        return $this->total('earning', TaxTreatment::Benefit);
    }

    /**
     * Get the totals in the columns of payroll_items.
     *
     * @return array<string, numeric-string|int>
     */
    public function toColumns(): array
    {
        return [
            'basic_earned' => $this->basicEarned,
            'gross' => $this->gross(),
            'benefits' => $this->benefits(),
            'taxable' => $this->taxable,
            'deductions' => $this->deductions(),
            'net' => $this->net(),
            ...array_fill_keys(self::CONTRIBUTIONS, '0.00'),
            ...$this->contributions,
            'withholding_tax' => $this->withholdingTax,
            'unrecorded_days' => $this->unrecordedDays,
        ];
    }
}
