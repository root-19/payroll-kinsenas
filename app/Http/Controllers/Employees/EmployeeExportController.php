<?php

namespace App\Http\Controllers\Employees;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Controller;
use App\Support\Audit\Audit;
use App\Support\EmployeeSpreadsheet;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeeExportController extends Controller
{
    use ListsEmployees;

    /**
     * Download the employees that match the filters of the list.
     */
    public function __invoke(Request $request): BinaryFileResponse
    {
        $format = $this->filter($request, 'format') === 'csv' ? 'csv' : 'xlsx';
        $company = $this->company($request);
        $matching = $this->filteredEmployees($company, $this->employeeFilters($request, $company));
        $count = $matching->count();
        $employees = $matching
            ->with(['department', 'position'])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->lazy(200);

        $path = (string) tempnam(sys_get_temp_dir(), 'emp');
        EmployeeSpreadsheet::export($path, $format, $employees, $request->boolean('private'));

        Audit::record(
            AuditModule::Employees, AuditAction::Exported,
            'Exported '.Audit::count($count, 'employee').' to '.($format === 'csv' ? 'CSV' : 'Excel')
                .($request->boolean('private') ? ', including pay and government and bank numbers.' : '.'),
        );

        return response()->download($path, 'employees-'.now('Asia/Manila')->toDateString().'.'.$format, [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->setPrivate()->deleteFileAfterSend();
    }
}
