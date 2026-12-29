<?php

namespace App\Support\Payroll;

use App\Models\PayrollItem;
use App\Support\Pdf\PdfDocument;
use Symfony\Component\HttpFoundation\Response;

/**
 * The payslip as a file. It does not check who asks: use it only behind a
 * route that has found the payslip through the right company or employee.
 */
final class PayslipPdf
{
    public static function download(PayrollItem $item): Response
    {
        abort_unless($item->run->status->isLocked(), 404);

        return PdfDocument::download(
            'pdf.payslip',
            ['payslip' => Payslips::present($item)],
            "payslip-{$item->employee_number}-{$item->run->payday}.pdf",
        );
    }
}
