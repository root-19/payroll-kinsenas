<?php

namespace App\Http\Controllers\Payroll;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Controller;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Support\Audit\Audit;
use App\Support\Payroll\PayrollRuns;
use App\Support\Payroll\PayslipPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payslip files for the owner. Both records are looked up in the owner's
 * company, and drafts have no file.
 */
class PayslipController extends Controller
{
    public function __invoke(PayrollRun $payrollRun, PayrollItem $payrollItem): Response
    {
        abort_unless($payrollItem->payroll_run_id === $payrollRun->id, 404);

        $response = PayslipPdf::download($payrollItem);
        Audit::record(
            AuditModule::Payroll, AuditAction::Exported,
            "Downloaded the payslip of {$payrollItem->employee_name} from the ".PayrollRuns::name($payrollRun).'.', $payrollRun,
        );

        return $response;
    }
}
