<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollLoan;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\SalaryGrade;
use App\Models\WorkShift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Finds the pages of the records that entries are about.
 */
final class AuditLinks
{
    /** Records with a page of their own. */
    private const array PAGES = [
        'employee' => [Employee::class, 'employees.show'],
        'leave_request' => [LeaveRequest::class, 'leave.requests.show'],
        'payroll_run' => [PayrollRun::class, 'payroll.runs.show'],
        'payroll_loan' => [PayrollLoan::class, 'payroll.loans.show'],
    ];

    /** Records that are found by name in a list. */
    private const array LISTS = [
        'department' => [Department::class, 'company.departments.index', 'name'],
        'position' => [Position::class, 'company.positions.index', 'title'],
        'salary_grade' => [SalaryGrade::class, 'company.salary-grades.index', 'name'],
        'work_shift' => [WorkShift::class, 'company.work-shifts.index', 'name'],
        'leave_type' => [LeaveType::class, 'company.leave-types.index', 'name'],
        'holiday' => [Holiday::class, 'company.holidays.index', 'name'],
    ];

    /** Settings that always exist. */
    private const array SETTINGS = [
        'company' => 'company.profile.edit',
        'payroll_schedule' => 'company.payroll-schedule.edit',
        'time_clock_setting' => 'company.time-clock.edit',
    ];

    /**
     * Get the addresses by entry id. Entries about deleted records have none.
     *
     * @param  list<AuditLog>  $logs
     * @return array<int, string>
     */
    public static function for(Company $company, array $logs): array
    {
        $links = [];
        $byType = [];

        foreach ($logs as $log) {
            if ($log->subject_type !== null) {
                $byType[$log->subject_type][] = $log;
            }
        }

        foreach ($byType as $type => $entries) {
            $urls = self::urls($company, $type, array_values(array_unique(array_column($entries, 'subject_id'))));

            foreach ($entries as $log) {
                if (isset($urls[$log->subject_id])) {
                    $links[$log->id] = $urls[$log->subject_id];
                }
            }
        }

        return $links;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function urls(Company $company, string $type, array $ids): array
    {
        if (isset(self::SETTINGS[$type])) {
            return array_fill_keys($ids, route(self::SETTINGS[$type], absolute: false));
        }

        [$model, $route, $name] = [...(self::PAGES[$type] ?? self::LISTS[$type] ?? [null, null]), null];

        if ($model === null || ! Route::has($route)) {
            return [];
        }

        return $model::query()->where('company_id', $company->id)->whereKey($ids)->get()
            ->mapWithKeys(fn (Model $record) => [
                $record->getKey() => $name === null
                    ? route($route, $record->getKey(), absolute: false)
                    : route($route, ['search' => $record->getAttribute($name)], absolute: false),
            ])->all();
    }
}
