<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\SalaryGradeRequest;
use App\Models\Company;
use App\Models\SalaryGrade;
use App\Support\Presets\Preset;
use App\Support\Presets\SalaryGradePresets;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalaryGradeController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');

        $query = $company->salaryGrades()->withCount('positions');
        $this->search($query, $search, ['name', 'code']);
        $this->filterStatus($query, $status);

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['min_monthly_pay', 'max_monthly_pay', 'name', 'code'],
            fn (SalaryGrade $grade) => $grade->only([
                'id', 'name', 'code', 'min_monthly_pay', 'max_monthly_pay', 'is_active', 'positions_count',
            ]),
        );

        return Inertia::render('company/salary-grades', [
            'salaryGrades' => $rows,
            'presets' => $this->missingPresets($this->presets(), $company->salaryGrades(), $this->identity()),
            'filters' => compact('search', 'status', 'sort', 'direction'),
        ]);
    }

    public function store(SalaryGradeRequest $request): RedirectResponse
    {
        $request->company()->salaryGrades()->create($request->validated());

        return $this->backWithToast(__('Salary grade added.'));
    }

    public function update(SalaryGradeRequest $request, SalaryGrade $salaryGrade): RedirectResponse
    {
        $salaryGrade->update($request->validated());

        return $this->backWithToast(__('Salary grade saved.'));
    }

    public function destroy(SalaryGrade $salaryGrade): RedirectResponse
    {
        $positions = $salaryGrade->positions()->count();

        if ($positions > 0) {
            return $this->backWithToast(trans_choice(
                ':name is used by :count position. Change its grade first, or set the salary grade to inactive.|:name is used by :count positions. Change their grade first, or set the salary grade to inactive.',
                $positions,
                ['name' => $salaryGrade->name],
            ), 'error');
        }

        $salaryGrade->delete();

        return $this->backWithToast(__('Salary grade deleted.'));
    }

    /**
     * Save the reviewed presets.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $added = $this->savePresets(
            $request,
            $this->presets(),
            fn (Company $company) => $company->salaryGrades(),
            SalaryGradeRequest::class,
            $this->identity(),
        );

        return $this->backWithPresetToast($added, 'salary grade', 'salary grades');
    }

    /**
     * @return list<Preset>
     */
    private function presets(): array
    {
        return SalaryGradePresets::all();
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function identity(): Closure
    {
        return fn (array $values) => ["name:{$values['name']}"];
    }
}
