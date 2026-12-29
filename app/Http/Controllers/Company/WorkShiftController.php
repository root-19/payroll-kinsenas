<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\WorkShiftRequest;
use App\Models\Company;
use App\Models\WorkShift;
use App\Support\Presets\Preset;
use App\Support\Presets\WorkShiftPresets;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class WorkShiftController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');

        $query = $company->workShifts();
        $this->search($query, $search, ['name']);
        $this->filterStatus($query, $status);

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['name', 'starts_at'],
            fn (WorkShift $shift) => [
                ...$shift->only([
                    'id', 'name', 'starts_at', 'ends_at', 'break_minutes', 'grace_minutes', 'work_days', 'is_active',
                ]),
                'paid_minutes' => $shift->paidMinutes(),
                'is_overnight' => $shift->isOvernight(),
            ],
        );

        return Inertia::render('company/work-shifts', [
            'workShifts' => $rows,
            'presets' => $this->missingPresets($this->presets($company), $company->workShifts(), $this->identity()),
            'businessType' => $company->business_type?->label(),
            'filters' => compact('search', 'status', 'sort', 'direction'),
        ]);
    }

    public function store(WorkShiftRequest $request): RedirectResponse
    {
        $request->company()->workShifts()->create($request->validated());

        return $this->backWithToast(__('Work shift added.'));
    }

    public function update(WorkShiftRequest $request, WorkShift $workShift): RedirectResponse
    {
        $workShift->update($request->validated());

        return $this->backWithToast(__('Work shift saved.'));
    }

    public function destroy(WorkShift $workShift): RedirectResponse
    {
        // The table is missing until the attendance migrations have been run.
        $isAssigned = Schema::hasTable('shift_assignments')
            && DB::table('shift_assignments')->where('work_shift_id', $workShift->id)->exists();

        if ($isAssigned) {
            return $this->backWithToast(__(':name is assigned to employees. Set the shift to inactive instead.', ['name' => $workShift->name]), 'error');
        }

        $workShift->delete();

        return $this->backWithToast(__('Work shift deleted.'));
    }

    /**
     * Save the reviewed presets.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $added = $this->savePresets(
            $request,
            $this->presets($this->company($request)),
            fn (Company $company) => $company->workShifts(),
            WorkShiftRequest::class,
            $this->identity(),
        );

        return $this->backWithPresetToast($added, 'work shift', 'work shifts');
    }

    /**
     * @return list<Preset>
     */
    private function presets(Company $company): array
    {
        return WorkShiftPresets::for($this->businessType($company));
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function identity(): Closure
    {
        return fn (array $values) => ["name:{$values['name']}"];
    }
}
