<?php

namespace App\Http\Controllers\Attendance;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\OvertimeStatus;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Models\AttendanceRecord;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Overtime found in the recorded times. It counts once it is approved.
 */
class OvertimeController extends Controller
{
    use ListsEmployees, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $status = $this->filter($request, 'status');
        $filters = [
            'search' => $this->filter($request, 'search'),
            'department' => $this->filter($request, 'department'),
            // Start with what still needs a decision.
            'status' => $status === 'any' ? 'any' : (OvertimeStatus::tryFrom((string) $status) ?? OvertimeStatus::Pending)->value,
        ];
        $overtime = fn () => $company->hasMany(AttendanceRecord::class)->whereNotNull('overtime_status');

        $query = $overtime()
            ->whereIn('employee_id', $this->filteredEmployees($company, [...$filters, 'position' => null, 'employment' => null, 'status' => 'any'])->select('id'))
            ->when($filters['status'] !== 'any', fn ($query) => $query->where('overtime_status', $filters['status']))
            ->with('employee.department:id,name');

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['work_date', 'overtime_minutes'],
            fn (AttendanceRecord $record) => [
                ...$record->only([
                    'id', 'employee_id', 'work_date', 'time_in', 'time_out', 'shift_name', 'shift_starts_at',
                    'shift_ends_at', 'is_rest_day', 'holiday_name', 'overtime_minutes', 'remarks',
                ]),
                'name' => $record->employee->listName(),
                'photo_url' => $record->employee->photoUrl(),
                'department' => $record->employee->department?->name,
                'status' => $record->overtime_status?->value,
                'status_label' => $record->overtime_status?->label(),
            ],
        );

        return Inertia::render('attendance/overtime', [
            'overtime' => $rows,
            'hasOvertime' => $rows->total() > 0 || $overtime()->exists(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'statuses' => OvertimeStatus::options(),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var array{decision: string, ids: list<int>} $values */
        $values = $request->validate([
            'decision' => ['required', Rule::enum(OvertimeStatus::class)],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);
        $decision = OvertimeStatus::from($values['decision']);

        $changed = DB::transaction(function () use ($request, $values, $decision): int {
            // Records of other companies are left out.
            $records = $this->company($request)->hasMany(AttendanceRecord::class)
                ->whereKey($values['ids'])
                ->whereNotNull('overtime_status');
            $only = count($values['ids']) === 1 ? $records->clone()->with('employee')->first() : null;
            $changed = $records->update([
                'overtime_status' => $decision,
                'overtime_decided_at' => $decision === OvertimeStatus::Pending ? null : now(),
            ]);

            if ($changed > 0) {
                $this->log($decision, $changed, $only);
            }

            return $changed;
        });
        abort_if($changed === 0, 404);

        $count = $changed === 1 ? 'Overtime' : "{$changed} overtime entries";

        return $this->backWithToast(match ($decision) {
            OvertimeStatus::Approved => "{$count} approved.",
            OvertimeStatus::Declined => "{$count} declined.",
            OvertimeStatus::Pending => "{$count} set back to pending.",
        });
    }

    private function log(OvertimeStatus $decision, int $count, ?AttendanceRecord $only): void
    {
        $what = $only === null
            ? Audit::count($count, 'overtime entry', 'overtime entries')
            : "overtime of {$only->employee->fullName()} on ".CarbonImmutable::parse($only->work_date)->format('j M Y');

        [$action, $description] = match ($decision) {
            OvertimeStatus::Approved => [AuditAction::Approved, "Approved {$what}."],
            OvertimeStatus::Declined => [AuditAction::Declined, "Declined {$what}."],
            OvertimeStatus::Pending => [AuditAction::Reopened, "Set {$what} back to pending."],
        };

        Audit::record(AuditModule::Attendance, $action, $description, $only?->employee);
    }
}
