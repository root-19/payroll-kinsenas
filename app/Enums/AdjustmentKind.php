<?php

namespace App\Enums;

/**
 * A change that the owner makes to one employee in one payroll.
 */
enum AdjustmentKind: string
{
    case Earning = 'earning';
    case Deduction = 'deduction';
    // Leaves a loan deduction for a later payroll.
    case DeferLoan = 'defer_loan';
    // Leaves the contributions for a later cut-off of the month.
    case DeferContributions = 'defer_contributions';
    // Basic pay earned this year outside these payrolls, for 13th month pay.
    case OtherBasic = 'other_basic';
}
