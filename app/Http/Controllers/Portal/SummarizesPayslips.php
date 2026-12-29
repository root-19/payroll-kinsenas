<?php

namespace App\Http\Controllers\Portal;

use App\Enums\PayrollRunType;
use App\Models\PayrollItem;

trait SummarizesPayslips
{
    /**
     * @return array{id: int, is_thirteenth_month: bool, start: string, end: string, payday: string, gross: string, net: string}
     */
    protected function payslipSummary(PayrollItem $item): array
    {
        return [
            'id' => $item->id,
            'is_thirteenth_month' => $item->run->type === PayrollRunType::ThirteenthMonth,
            'start' => $item->run->period_start,
            'end' => $item->run->period_end,
            'payday' => $item->run->payday,
            'gross' => $item->gross,
            'net' => $item->net,
        ];
    }
}
