<?php

namespace App\Http\Controllers\Portal;

use App\Enums\LeaveStatus;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalLeaveRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\Leave\LeaveDesk;
use App\Support\PayPeriods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PortalLeaveController extends Controller
{
    use FindsPortalEmployee, ShowsLeaveBalances, ShowsToasts;

    public function index(Request $request): Response
    {
        $employee = $this->employee($request);

        return Inertia::render('portal/leave', [
            'year' => PayPeriods::today()->year,
            'balances' => $this->balances($employee),
            'requests' => $employee->leaveRequests()->with('leaveType')->orderByDesc('start_date')->orderByDesc('id')
                ->paginate(20)->through(fn (LeaveRequest $leave) => $this->row($leave)),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('portal/leave-create', [
            'leaveTypes' => $this->employee($request)->company->leaveTypes()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (LeaveType $type) => [
                    ...$type->only(['id', 'name', 'is_paid']),
                    'basis' => $type->basis()->value,
                    'days' => (float) $type->days_per_year,
                    'counts_calendar_days' => $type->counts_calendar_days === true,
                ]),
            'today' => PayPeriods::today()->toDateString(),
        ]);
    }

    /**
     * Count the days with the code that also saves the request.
     */
    public function preview(PortalLeaveRequest $request): JsonResponse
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

    public function store(PortalLeaveRequest $request): RedirectResponse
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

        return to_route('portal.leave.show', $leave->id);
    }

    public function show(Request $request, int $leave): Response
    {
        $leave = $this->find($request, $leave);

        return Inertia::render('portal/leave-show', [
            'request' => [
                ...$this->row($leave),
                'reason' => $leave->reason,
                'attachment_name' => $leave->attachment_name,
                'filed_on' => $leave->created_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'decided_on' => $leave->decided_at?->timezone(PayPeriods::TIMEZONE)->toDateString(),
                'decision_note' => $leave->decision_note,
            ],
        ]);
    }

    public function cancel(Request $request, int $leave): RedirectResponse
    {
        LeaveDesk::cancel($this->find($request, $leave), $request->user(), null, onlyPending: true);

        return $this->backWithToast(__('Request cancelled.'));
    }

    public function attachment(Request $request, int $leave): StreamedResponse
    {
        $leave = $this->find($request, $leave);
        $disk = Storage::disk(LeaveRequest::ATTACHMENT_DISK);
        $path = $leave->attachment_path;

        abort_if($path === null || ! $disk->exists($path), 404);

        return $disk->download($path, $leave->attachment_name, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function find(Request $request, int $id): LeaveRequest
    {
        return $this->employee($request)->leaveRequests()->with('leaveType')->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(LeaveRequest $leave): array
    {
        return [
            'id' => $leave->id,
            'type' => $leave->leaveType->name,
            'start_date' => $leave->start_date,
            'end_date' => $leave->end_date,
            'half_day' => $leave->half_day?->label(),
            'days' => (float) $leave->days,
            'is_paid' => $leave->is_paid,
            'status' => $leave->status->value,
            'status_label' => $leave->status->label(),
            'can_cancel' => $leave->status === LeaveStatus::Pending,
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
}
