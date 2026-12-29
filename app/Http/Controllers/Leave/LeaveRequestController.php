<?php

namespace App\Http\Controllers\Leave;

use App\Enums\AttendanceStatus;
use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Enums\LeaveStatus;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Employees\ListsEmployees;
use App\Http\Requests\Leave\LeaveRequestRequest;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\Audit\Audit;
use App\Support\Leave\LeaveDayCounter;
use App\Support\Leave\LeaveDesk;
use App\Support\PayPeriods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class LeaveRequestController extends Controller
{
    use ListsEmployees, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $department = $this->filter($request, 'department');
        $type = $this->filter($request, 'type');
        $status = LeaveStatus::tryFrom((string) $this->filter($request, 'status'))?->value;

        $query = $company->leaveRequests()->with(['employee.department:id,name', 'leaveType', 'filer'])
            ->when($type, fn ($query, string $id) => $query->where('leave_type_id', (int) $id))
            ->when($status, fn ($query, string $status) => $query->where('status', $status));

        if ($search !== null || $department !== null) {
            $query->whereIn('employee_id', $this->filteredEmployees($company, [
                'search' => $search, 'department' => $department, 'position' => null, 'employment' => null, 'status' => 'any',
            ])->select('id'));
        }

        $isSorted = $this->filter($request, 'sort') !== null;

        if (! $isSorted) {
            // What needs a decision comes first.
            $query->orderByRaw('case when status = ? then 0 else 1 end', [LeaveStatus::Pending->value])->orderByDesc('start_date');
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['start_date', 'created_at', 'days'],
            fn (LeaveRequest $leave) => [
                ...$this->summary($leave),
                'department' => $leave->employee->department?->name,
                'over_limit' => $leave->status === LeaveStatus::Pending
                    ? LeaveDesk::recheck($leave)->overLimit !== []
                    : $leave->is_over_balance,
            ],
        );

        return Inertia::render('leave/requests', [
            'requests' => $rows,
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'leaveTypes' => $company->leaveTypes()->orderBy('name')->get(['id', 'name']),
            'statuses' => array_map(fn (LeaveStatus $case) => ['value' => $case->value, 'label' => $case->label()], LeaveStatus::cases()),
            'filters' => [
                ...compact('search', 'department', 'type', 'status', 'direction'),
                'sort' => $isSorted ? $sort : '',
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $company = $this->company($request);

        return Inertia::render('leave/create', [
            'employees' => $company->employees()
                ->whereNotIn('status', [EmployeeStatus::Resigned, EmployeeStatus::Terminated])
                ->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->listName(),
                    'employee_number' => $employee->employee_number,
                ]),
            'employeeId' => $company->employees()->whereKey($request->integer('employee'))->value('id'),
            'leaveTypes' => $company->leaveTypes()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (LeaveType $type) => [
                    ...$type->only(['id', 'name', 'is_paid', 'notes']),
                    'basis' => $type->basis()->value,
                    'days' => (float) $type->days_per_year,
                    'counts_calendar_days' => $type->counts_calendar_days === true,
                ]),
            'today' => PayPeriods::today()->toDateString(),
        ]);
    }

    /**
     * Count the days while the form is filled in, with the same code that
     * saves the request.
     */
    public function preview(LeaveRequestRequest $request): JsonResponse
    {
        $check = LeaveDesk::check(
            $request->company(), $request->employee(), $request->leaveType(),
            $request->string('start_date')->toString(), $request->string('end_date')->toString(), $request->halfDay(),
        );

        return response()->json([
            'days' => $check->count?->total(),
            'skipped' => $check->count->skipped ?? [],
            'note' => $check->count?->note,
            'errors' => (object) $check->errors,
            'over_limit' => $check->overLimit,
            'balances' => $check->balances,
        ], headers: ['Cache-Control' => 'no-store, private']);
    }

    public function store(LeaveRequestRequest $request): RedirectResponse
    {
        $employee = $request->employee();
        $file = $request->file('attachment');
        $attachment = $file instanceof UploadedFile ? $this->storeAttachment($file, $employee) : null;

        try {
            $leave = LeaveDesk::file(
                $request->company(), $employee, $request->leaveType(),
                [
                    'start_date' => $request->string('start_date')->toString(),
                    'end_date' => $request->string('end_date')->toString(),
                    'reason' => $request->validated('reason'),
                ],
                $request->halfDay(), $attachment, $request->user(),
            );
        } catch (Throwable $exception) {
            if ($attachment !== null) {
                Storage::disk(LeaveRequest::ATTACHMENT_DISK)->delete($attachment['path']);
            }

            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Request filed. It is waiting for approval.')]);

        return to_route('leave.requests.show', $leave);
    }

    public function show(LeaveRequest $leaveRequest): Response
    {
        $leaveRequest->load(['employee.department', 'leaveType', 'filer', 'decider', 'requestDays']);
        $isPending = $leaveRequest->status === LeaveStatus::Pending;
        $check = $isPending ? LeaveDesk::recheck($leaveRequest) : null;

        $recount = $isPending ? LeaveDayCounter::count(
            $leaveRequest->company, $leaveRequest->employee, $leaveRequest->leaveType,
            $leaveRequest->start_date, $leaveRequest->end_date, $leaveRequest->half_day,
        ) : null;

        return Inertia::render('leave/show', [
            'request' => [
                ...$this->summary($leaveRequest),
                'department' => $leaveRequest->employee->department?->name,
                'employee_deleted' => $leaveRequest->employee->trashed(),
                'type_note' => $leaveRequest->leaveType->notes,
                'reason' => $leaveRequest->reason,
                'attachment_name' => $leaveRequest->attachment_name,
                'over_limit' => $leaveRequest->is_over_balance,
                'filed_by' => $leaveRequest->filer?->name,
                'filed_on' => $leaveRequest->created_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'decided_by' => $leaveRequest->decider?->name,
                'decided_on' => $leaveRequest->decided_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'decision_note' => $leaveRequest->decision_note,
                'dates' => $leaveRequest->requestDays->sortBy('date')->pluck('date')->values(),
            ],
            'check' => $check === null ? null : [
                'errors' => array_values($check->errors),
                'over_limit' => $check->overLimit,
                'balances' => $check->balances,
            ],
            'recountedDays' => $recount === null || $recount->total() === (float) $leaveRequest->days ? null : $recount->total(),
            'attendanceConflicts' => $this->attendanceConflicts($leaveRequest),
        ]);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        LeaveDesk::approve($leaveRequest, $request->user(), $request->boolean('past_limit'));

        return $this->backWithToast(__('Request approved.'));
    }

    public function decline(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Enter the reason for declining.']);
        LeaveDesk::decline($leaveRequest, $request->user(), $data['note']);

        return $this->backWithToast(__('Request declined.'));
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        LeaveDesk::cancel($leaveRequest, $request->user(), $data['note'] ?? null);

        return $this->backWithToast(__('Request cancelled.'));
    }

    /**
     * Approve the selected requests. Ones that need a closer look, such as
     * those past a balance, stay pending.
     */
    public function approveMany(Request $request): RedirectResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer', 'distinct']]);

        $leaves = $this->company($request)->leaveRequests()->whereKey($request->array('ids'))->orderBy('start_date')->orderBy('id')->get();
        $approved = DB::transaction(function () use ($leaves, $request): int {
            $approved = 0;

            foreach ($leaves as $leave) {
                try {
                    Audit::quietly(fn () => LeaveDesk::approve($leave, $request->user()));
                    $approved++;
                } catch (ValidationException) {
                    // Counted below.
                }
            }

            if ($approved > 0) {
                Audit::record(AuditModule::Leave, AuditAction::Approved, 'Approved '.Audit::count($approved, 'leave request').'.');
            }

            return $approved;
        });

        $skipped = $leaves->count() - $approved;
        $message = $approved.($approved === 1 ? ' request approved.' : ' requests approved.');

        if ($skipped > 0) {
            $message .= " {$skipped} not approved: open ".($skipped === 1 ? 'it' : 'them').' to see why.';
        }

        return $this->backWithToast($message, $skipped > 0 ? 'warning' : 'success');
    }

    public function attachment(LeaveRequest $leaveRequest): StreamedResponse
    {
        $disk = Storage::disk(LeaveRequest::ATTACHMENT_DISK);
        $path = $leaveRequest->attachment_path;

        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->download($path, $leaveRequest->attachment_name, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(LeaveRequest $leave): array
    {
        return [
            'id' => $leave->id,
            'employee_id' => $leave->employee_id,
            'employee' => $leave->employee->listName(),
            'employee_number' => $leave->employee->trashed() ? null : $leave->employee->employee_number,
            'type' => $leave->leaveType->name,
            'start_date' => $leave->start_date,
            'end_date' => $leave->end_date,
            'half_day' => $leave->half_day?->label(),
            'days' => (float) $leave->days,
            'is_paid' => $leave->is_paid,
            'status' => $leave->status->value,
            'status_label' => $leave->status->label(),
            'filed_by_employee' => $leave->filer?->isEmployee() === true,
        ];
    }

    /**
     * @return array{path: string, name: string}|null
     */
    private function storeAttachment(UploadedFile $file, Employee $employee): ?array
    {
        $path = $file->store(LeaveRequest::attachmentFolder($employee->id), LeaveRequest::ATTACHMENT_DISK);

        return $path === false ? null : ['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), -200)];
    }

    /**
     * Get the dates where recorded attendance says something else. The owner
     * corrects those in Daily Attendance; leave never changes them.
     *
     * @return list<string>
     */
    private function attendanceConflicts(LeaveRequest $leave): array
    {
        if ($leave->status === LeaveStatus::Pending || $leave->status === LeaveStatus::Declined) {
            return [];
        }

        $isApproved = $leave->status === LeaveStatus::Approved;

        return array_values(AttendanceRecord::query()
            ->where('employee_id', $leave->employee_id)
            ->whereIn('work_date', $leave->requestDays->pluck('date'))
            ->orderBy('work_date')->get()
            ->filter(function (AttendanceRecord $record) use ($isApproved): bool {
                $onLeave = $record->status === AttendanceStatus::OnLeave || $record->is_half_day_leave;

                return $isApproved ? ! $onLeave : $onLeave;
            })
            ->map(fn (AttendanceRecord $record) => substr((string) $record->getRawOriginal('work_date'), 0, 10))
            ->all());
    }
}
