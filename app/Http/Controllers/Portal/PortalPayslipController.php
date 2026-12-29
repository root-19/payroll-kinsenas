<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PayrollItem;
use App\Support\Payroll\PayslipPdf;
use App\Support\Payroll\Payslips;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PortalPayslipController extends Controller
{
    use FindsPortalEmployee, SummarizesPayslips;

    public function index(Request $request): Response
    {
        return Inertia::render('portal/payslips', [
            'payslips' => Payslips::forEmployee($this->employee($request))->paginate(24)
                ->through(fn (PayrollItem $item) => $this->payslipSummary($item)),
        ]);
    }

    public function show(Request $request, int $payslip): Response
    {
        return Inertia::render('portal/payslip-show', [
            'payslip' => Payslips::present($this->find($request, $payslip)),
        ]);
    }

    public function download(Request $request, int $payslip): HttpResponse
    {
        return PayslipPdf::download($this->find($request, $payslip));
    }

    /**
     * Other people's payslips, and ones not approved yet, are not found.
     */
    private function find(Request $request, int $id): PayrollItem
    {
        return Payslips::forEmployee($this->employee($request))->findOrFail($id);
    }
}
