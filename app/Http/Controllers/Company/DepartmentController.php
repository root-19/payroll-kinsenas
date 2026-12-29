<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\DepartmentRequest;
use App\Models\Company;
use App\Models\Department;
use App\Support\Presets\DepartmentPresets;
use App\Support\Presets\Preset;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');

        $query = $company->departments()->withCount('positions');
        $this->search($query, $search, ['name', 'code', 'description']);
        $this->filterStatus($query, $status);

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['name', 'code', 'positions_count'],
            fn (Department $department) => $department->only([
                'id', 'name', 'code', 'description', 'is_active', 'positions_count',
            ]),
        );

        return Inertia::render('company/departments', [
            'departments' => $rows,
            'presets' => $this->missingPresets($this->presets($company), $company->departments(), $this->identity()),
            'businessType' => $company->business_type?->label(),
            'filters' => compact('search', 'status', 'sort', 'direction'),
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $request->company()->departments()->create($request->validated());

        return $this->backWithToast(__('Department added.'));
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $department->update($request->validated());

        return $this->backWithToast(__('Department saved.'));
    }

    public function destroy(Department $department): RedirectResponse
    {
        $positions = $department->positions()->count();

        if ($positions > 0) {
            return $this->backWithToast(trans_choice(
                ':name has :count position. Move it first, or set the department to inactive.|:name has :count positions. Move them first, or set the department to inactive.',
                $positions,
                ['name' => $department->name],
            ), 'error');
        }

        $employees = $department->employees()->count();

        if ($employees > 0) {
            return $this->backWithToast(trans_choice(
                ':name has :count employee. Move them first, or set the department to inactive.|:name has :count employees. Move them first, or set the department to inactive.',
                $employees,
                ['name' => $department->name],
            ), 'error');
        }

        $department->delete();

        return $this->backWithToast(__('Department deleted.'));
    }

    /**
     * Save the reviewed presets.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $added = $this->savePresets(
            $request,
            $this->presets($this->company($request)),
            fn (Company $company) => $company->departments(),
            DepartmentRequest::class,
            $this->identity(),
        );

        return $this->backWithPresetToast($added, 'department', 'departments');
    }

    /**
     * @return list<Preset>
     */
    private function presets(Company $company): array
    {
        return DepartmentPresets::for($this->businessType($company));
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function identity(): Closure
    {
        return fn (array $values) => ["name:{$values['name']}"];
    }
}
