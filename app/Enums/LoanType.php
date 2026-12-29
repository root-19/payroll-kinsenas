<?php

namespace App\Enums;

enum LoanType: string
{
    case CashAdvance = 'cash_advance';
    case CompanyLoan = 'company_loan';
    case SssLoan = 'sss_loan';
    case PagIbigLoan = 'pagibig_loan';
    case Other = 'other_loan';

    public function label(): string
    {
        return match ($this) {
            self::CashAdvance => 'Cash advance',
            self::CompanyLoan => 'Company loan',
            self::SssLoan => 'SSS loan',
            self::PagIbigLoan => 'Pag-IBIG loan',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
