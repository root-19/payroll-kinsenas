<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyAttendanceRequest;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Support\Attendance\DailySheet;
use App\Support\Audit\Audit;
use App\Support\PayPeriods;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class DailyAttendanceController extends Controller
{
    use ListsRecords, ShowsToasts;

    /**
     * Show one day. The whole company is sent at once, so that searching and
     * paging do not lose what the user has typed.
     */
    public function show(Request $request): Response
    {
        $company = $this->company($request);
        $today = PayPeriods::today()->toDateString();
        $date = $this->filter($request, 'date');
        $isPastDate = Validator::make(['date' => $date], ['date' => 'required|date_format:Y-m-d|after:2000-01-01'])->passes()
            && $date <= $today;
        $date = $isPastDate ? $date : $today;
        $holiday = DailySheet::holidays($company, $date, $date)->first();

        return Inertia::render('attendance/daily', [
            'date' => $date,
            'today' => $today,
            'holiday' => $holiday === null ? null : ['name' => $holiday->name, 'label' => $holiday->type->label()],
            // How far the day has gone, in minutes since its midnight.
            'now' => DailySheet::minutesNow($date),
            'rows' => DailySheet::for($company, $date)->rows(),
            'hasEmployees' => $company->employees()->exists(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'statuses' => AttendanceStatus::options(),
        ]);
    }

    /**
     * Save the rows the user has reviewed: all of them, or none when one has a
     * mistake.
     */
    public function update(DailyAttendanceRequest $request): RedirectResponse
    {
        $company = $request->company();
        $sheet = $request->sheet();
        $saved = $removed = 0;

        DB::transaction(function () use ($request, $company, $sheet, &$saved, &$removed): void {
            // Two saves of the same day wait for each other.
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            foreach ($request->validated('rows') as $id => $row) {
                $key = ['company_id' => $company->id, 'employee_id' => (int) $id, 'work_date' => $sheet->date];

                if (($row['status'] ?? null) === null) {
                    $removed += AttendanceRecord::query()->where($key)->delete();

                    continue;
                }

                AttendanceRecord::query()->firstOrNew($key)
                    ->enter($request->schedule((int) $id, $row), $row)
                    ->save();
                $saved++;
            }

            if ($saved + $removed > 0) {
                $day = CarbonImmutable::parse($sheet->date)->format('j M Y');
                Audit::record(
                    AuditModule::Attendance, $saved > 0 ? AuditAction::Changed : AuditAction::Deleted,
                    implode(' ', array_filter([
                        $saved > 0 ? "Saved attendance for {$day}: ".Audit::count($saved, 'employee').'.' : null,
                        $removed > 0 ? "Removed attendance for {$day}: ".Audit::count($removed, 'employee').'.' : null,
                    ])),
                );
            }
        });

        $people = fn (int $count) => $count === 1 ? '1 employee' : "{$count} employees";

        return $this->backWithToast(implode(' ', array_filter([
            $saved > 0 ? "Attendance saved for {$people($saved)}." : null,
            $removed > 0 ? "Record removed for {$people($removed)}." : null,
        ])) ?: __('Nothing to change.'));
    }
}
