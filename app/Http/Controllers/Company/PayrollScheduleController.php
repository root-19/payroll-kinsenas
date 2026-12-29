<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\PayrollScheduleRequest;
use App\Models\PayrollSchedule;
use App\Support\PayPeriods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PayrollScheduleController extends Controller
{
    use ShowsToasts;

    private const int PREVIEW_PERIODS = 6;

    public function edit(Request $request): Response
    {
        $company = $request->user()->company ?? abort(403);
        $saved = $company->payrollSchedule;
        $defaults = PayrollSchedule::defaults();
        $schedule = $saved ?? new PayrollSchedule($defaults);

        return Inertia::render('company/payroll-schedule', [
            // Defaults fill in the fields of the other frequencies.
            'schedule' => [
                ...$defaults,
                ...array_filter($schedule->only(array_keys($defaults)), fn ($value) => $value !== null),
            ],
            'isSaved' => $saved !== null,
            'periods' => PayPeriods::for($company, $schedule)->upcoming(PayPeriods::today(), self::PREVIEW_PERIODS),
        ]);
    }

    public function update(PayrollScheduleRequest $request): RedirectResponse
    {
        $request->company()->payrollSchedule()->updateOrCreate([], $request->schedule());

        return $this->backWithToast(__('Payroll schedule saved.'));
    }

    /**
     * Work out the next pay periods for a schedule that is still being edited.
     */
    public function preview(PayrollScheduleRequest $request): JsonResponse
    {
        $schedule = new PayrollSchedule($request->schedule());

        return response()->json([
            'periods' => PayPeriods::for($request->company(), $schedule)
                ->upcoming(PayPeriods::today(), self::PREVIEW_PERIODS),
        ]);
    }
}
