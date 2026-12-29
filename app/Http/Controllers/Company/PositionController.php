<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\DepartmentRequest;
use App\Http\Requests\Company\PositionRequest;
use App\Http\Requests\Company\SalaryGradeRequest;
use App\Models\Company;
use App\Models\Position;
use App\Support\Presets\DepartmentPresets;
use App\Support\Presets\PositionPresets;
use App\Support\Presets\Preset;
use App\Support\Presets\SalaryGradePresets;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $search = $this->filter($request, 'search');
        $status = $this->filter($request, 'status');
        $department = $this->filter($request, 'department');

        $query = $company->positions()->with(['department:id,name', 'salaryGrade:id,name']);
        $this->search($query, $search, ['title']);
        $this->filterStatus($query, $status);

        if ($department !== null) {
            $query->where('department_id', (int) $department);
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['title'],
            fn (Position $position) => [
                ...$position->only(['id', 'title', 'department_id', 'salary_grade_id', 'is_active']),
                'department' => $position->department->name,
                'salary_grade' => $position->salaryGrade?->name,
            ],
        );

        return Inertia::render('company/positions', [
            'positions' => $rows,
            'presets' => $this->reviewRows($company),
            'newDepartments' => $this->missingPresets($this->departmentPresets($company), $company->departments(), $this->byName()),
            'newSalaryGrades' => $this->missingPresets(SalaryGradePresets::all(), $company->salaryGrades(), $this->byName()),
            'businessType' => $company->business_type?->label(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name', 'is_active']),
            'salaryGrades' => $company->salaryGrades()->orderBy('min_monthly_pay')->orderBy('name')
                ->get(['id', 'name', 'min_monthly_pay', 'max_monthly_pay', 'is_active']),
            'filters' => compact('search', 'status', 'department', 'sort', 'direction'),
        ]);
    }

    public function store(PositionRequest $request): RedirectResponse
    {
        $request->company()->positions()->create($request->validated());

        return $this->backWithToast(__('Position added.'));
    }

    public function update(PositionRequest $request, Position $position): RedirectResponse
    {
        $position->update($request->validated());

        return $this->backWithToast(__('Position saved.'));
    }

    public function destroy(Position $position): RedirectResponse
    {
        $employees = $position->employees()->count();

        if ($employees > 0) {
            return $this->backWithToast(trans_choice(
                ':count employee has the position :name. Move them first, or set the position to inactive.|:count employees have the position :name. Move them first, or set the position to inactive.',
                $employees,
                ['name' => $position->title],
            ), 'error');
        }

        $position->delete();

        return $this->backWithToast(__('Position deleted.'));
    }

    /**
     * Save the reviewed presets, with the departments and grades they need.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $company = $this->company($request);

        $added = $this->savePresets(
            $request,
            PositionPresets::for($this->businessType($company)),
            fn (Company $company) => $company->positions(),
            PositionRequest::class,
            $this->byTitle(),
            fn (array $input) => [
                ...$input,
                'department_id' => $this->resolvePreset(
                    $request,
                    $input['department_id'],
                    $this->departmentPresets($company),
                    $company->departments(),
                    DepartmentRequest::class,
                ),
                'salary_grade_id' => $this->resolvePreset(
                    $request,
                    $input['salary_grade_id'],
                    SalaryGradePresets::all(),
                    $company->salaryGrades(),
                    SalaryGradeRequest::class,
                ),
            ],
        );

        return $this->backWithPresetToast($added, 'position', 'positions');
    }

    /**
     * Get the missing positions, pointing at departments and grades the company
     * already has where possible.
     *
     * @return list<array{key: string, values: array<string, mixed>, hint: string|null, selected: bool}>
     */
    private function reviewRows(Company $company): array
    {
        $rows = $this->missingPresets(
            PositionPresets::for($this->businessType($company)),
            $company->positions(),
            $this->byTitle(),
        );

        if ($rows === []) {
            return [];
        }

        $departments = $company->departments()->get();
        $grades = $company->salaryGrades()->get();

        return array_map(function (array $row) use ($company, $departments, $grades): array {
            $values = $row['values'];
            $row['values']['department_id'] = $this->existingId($values['department_id'], $this->departmentPresets($company), $departments)
                ?? $values['department_id'];
            $row['values']['salary_grade_id'] = $this->existingId($values['salary_grade_id'], SalaryGradePresets::all(), $grades)
                ?? $values['salary_grade_id'];

            return $row;
        }, $rows);
    }

    /**
     * Turn "preset:sales" into the id of that department or grade, adding it
     * first when the company does not have it. Other values pass through to
     * the validation.
     *
     * @template TModel of Model
     *
     * @param  list<Preset>  $presets
     * @param  HasMany<TModel, Company>  $records
     * @param  class-string<FormRequest>  $formRequest
     */
    private function resolvePreset(Request $request, mixed $value, array $presets, HasMany $records, string $formRequest): mixed
    {
        $preset = $this->findPreset($value, $presets);

        if ($preset === null) {
            return $value;
        }

        $existing = $records->get();
        $id = $this->existingId($value, $presets, $existing);

        if ($id !== null) {
            return $id;
        }

        $values = $preset->values;

        // The code is optional, so leave it out if another record uses it.
        if ($existing->contains(fn (Model $record) => mb_strtolower((string) $record->getAttribute('code')) === mb_strtolower($values['code']))) {
            $values['code'] = null;
        }

        $record = $records->make($this->validatePreset($request, $formRequest, $values));
        $this->rememberPreset($record, $preset->key);
        $record->save();

        return $record->getKey();
    }

    /**
     * @template TModel of Model
     *
     * @param  list<Preset>  $presets
     * @param  Collection<int, TModel>  $records
     */
    private function existingId(mixed $value, array $presets, Collection $records): ?int
    {
        $preset = $this->findPreset($value, $presets);

        if ($preset === null) {
            return null;
        }

        return $records
            ->first(fn (Model $record) => $record->getAttribute('preset_key') === $preset->key
                || mb_strtolower($record->getAttribute('name')) === mb_strtolower($preset->values['name']))
            ?->getKey();
    }

    /**
     * @param  list<Preset>  $presets
     */
    private function findPreset(mixed $value, array $presets): ?Preset
    {
        return is_string($value) && str_starts_with($value, PositionPresets::NEW_PREFIX)
            ? Arr::first($presets, fn (Preset $preset) => PositionPresets::NEW_PREFIX.$preset->key === $value)
            : null;
    }

    /**
     * @return list<Preset>
     */
    private function departmentPresets(Company $company): array
    {
        return DepartmentPresets::for($this->businessType($company));
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function byTitle(): Closure
    {
        return fn (array $values) => ["title:{$values['title']}"];
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function byName(): Closure
    {
        return fn (array $values) => ["name:{$values['name']}"];
    }
}
