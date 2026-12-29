<?php

namespace App\Http\Controllers\Employees;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\EmployeeRequest;
use App\Http\Requests\Employees\EmployeeStatusRequest;
use App\Http\Requests\Employees\WorkDaysRequest;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Support\Audit\Audit;
use App\Support\EmployeeRules;
use App\Support\Leave\LeaveBalances;
use App\Support\Leave\LeaveSetup;
use App\Support\PayPeriods;
use App\Support\Portal\PortalAccess;
use App\Support\PrivateNumber;
use App\Support\TimeClock\ClockPhones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    use ListsEmployees, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $filters = $this->employeeFilters($request, $company);
        $query = $this->filteredEmployees($company, $filters)->with(['department:id,name', 'position:id,title']);

        if (in_array($request->query('sort'), [null, 'last_name'], true)) {
            // People with the same last name are listed by first name.
            $order = $request->query('direction') === 'desc' ? 'desc' : 'asc';
            $query->orderBy('last_name', $order)->orderBy('first_name', $order);
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['last_name', 'employee_number', 'date_hired'],
            fn (Employee $employee) => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->listName(),
                'photo_url' => $employee->photoUrl(),
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'employment_status' => $employee->employment_status->label(),
                'status' => $employee->status->value,
                'status_label' => $employee->status->label(),
                'date_hired' => $employee->date_hired->toDateString(),
            ],
        );

        return Inertia::render('employees/index', [
            'employees' => $rows,
            'hasEmployees' => $rows->total() > 0 || $company->employees()->exists(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name']),
            'positions' => $company->positions()->orderBy('title')->get(['id', 'title', 'department_id']),
            'employmentStatuses' => $this->options(EmploymentStatus::cases()),
            'statuses' => $this->options(EmployeeStatus::cases()),
            'filters' => [...$filters, 'sort' => $sort, 'direction' => $direction],
        ]);
    }

    public function create(Request $request): Response
    {
        $company = $this->company($request);

        return Inertia::render('employees/form', [
            'employee' => null,
            'defaults' => $this->defaults($request, $company),
            ...$this->formOptions($company),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        /** @var Employee $employee */
        $employee = $request->company()->employees()->make($request->employeeAttributes());
        $this->savePhoto($request, $employee);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $employee->fullName()])]);

        if ($request->boolean('add_another')) {
            return to_route('employees.create', array_filter([
                'department' => $employee->department_id,
                'position' => $employee->position_id,
                'employment' => $employee->employment_status->value,
                'salary' => $employee->salary_type->value,
            ]));
        }

        return to_route('employees.show', $employee);
    }

    public function show(Employee $employee): Response
    {
        $employee->load(['company', 'department', 'position.salaryGrade']);
        $grade = $employee->position?->salaryGrade;

        return Inertia::render('employees/show', [
            'employee' => [
                ...$employee->only([
                    'id', 'employee_number', 'email', 'phone', 'address', 'city', 'province', 'zip_code',
                    'basic_pay', 'work_days_per_year', 'bank_name', 'bank_account_name',
                ]),
                'name' => $employee->fullName(),
                'photo_url' => $employee->photoUrl(),
                'department' => $employee->department?->name,
                'position' => $employee->position?->title,
                'date_hired' => $employee->date_hired->toDateString(),
                'regularized_on' => $employee->regularized_on?->toDateString(),
                'end_date' => $employee->end_date?->toDateString(),
                'employment_status' => $employee->employment_status->label(),
                'status' => $employee->status->value,
                'status_label' => $employee->status->label(),
                'salary_type' => $employee->salary_type->label(),
                'rates' => $employee->rates()->toArray(),
                'numbers' => $this->maskedNumbers($employee),
            ],
            'companyWorkDays' => $employee->company->workDaysPerYear(),
            'salaryGrade' => $grade?->only(['name', 'min_monthly_pay', 'max_monthly_pay']),
            'leave' => $this->leaveSummary($employee),
            'missing' => $employee->missingPayrollDetails(),
            'statuses' => $this->options(EmployeeStatus::cases()),
            'portal' => PortalAccess::summary($employee),
            'timeClock' => ClockPhones::summary($employee),
        ]);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        return Inertia::render('employees/form', [
            'employee' => [
                ...$employee->only([
                    'id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone',
                    'address', 'city', 'province', 'zip_code', 'department_id', 'position_id', 'employment_status',
                    'status', 'salary_type', 'basic_pay', 'work_days_per_year', 'bank_name', 'bank_account_name',
                ]),
                'name' => $employee->fullName(),
                'photo_url' => $employee->photoUrl(),
                'date_hired' => $employee->date_hired->toDateString(),
                'regularized_on' => $employee->regularized_on?->toDateString(),
                'end_date' => $employee->end_date?->toDateString(),
                'numbers' => $this->maskedNumbers($employee),
            ],
            'defaults' => null,
            ...$this->formOptions($this->company($request)),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $employee->fill($request->employeeAttributes());
        $this->savePhoto($request, $employee);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Changes to :name saved.', ['name' => $employee->fullName()])]);

        return to_route('employees.show', $employee);
    }

    /**
     * Change only the employee status, from the profile page.
     */
    public function updateStatus(EmployeeStatusRequest $request, Employee $employee): RedirectResponse
    {
        $employee->update(EmployeeRules::attributes($request->validated()));

        return $this->backWithToast(__(':name is now marked as :status.', [
            'name' => $employee->fullName(),
            'status' => mb_strtolower($employee->status->label()),
        ]));
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $employee->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name deleted.', ['name' => $employee->fullName()])]);

        return to_route('employees.index');
    }

    /**
     * Give the full government and bank numbers, when asked for on the page.
     */
    public function numbers(Employee $employee): JsonResponse
    {
        $numbers = [];

        foreach (PrivateNumber::FIELDS as $field) {
            $numbers[$field] = PrivateNumber::format($field, $employee->{$field});
        }

        Audit::record(
            AuditModule::Employees, AuditAction::Viewed,
            "Viewed the full government and bank numbers of {$employee->fullName()}.", $employee,
        );

        return response()->json($numbers, headers: ['Cache-Control' => 'no-store, private']);
    }

    public function photo(Employee $employee): StreamedResponse
    {
        $path = $employee->photo_path;

        abort_if($path === null || ! Storage::disk(Employee::PHOTO_DISK)->exists($path), 404);

        return Storage::disk(Employee::PHOTO_DISK)->response($path, headers: [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Change the days per year used for everyone without their own number.
     */
    public function updateWorkDays(WorkDaysRequest $request): RedirectResponse
    {
        $request->company()->forceFill($request->validated())->save();

        return $this->backWithToast(__('Paid days per year saved.'));
    }

    /**
     * Save the employee together with a new, replaced or removed photo.
     */
    private function savePhoto(EmployeeRequest $request, Employee $employee): void
    {
        $old = $employee->photo_path;

        if ($request->hasFile('photo')) {
            $employee->photo_path = $request->file('photo')->store('employee-photos', Employee::PHOTO_DISK) ?: $old;
        } elseif ($request->boolean('remove_photo')) {
            $employee->photo_path = null;
        }

        $employee->save();

        if ($old !== null && $old !== $employee->photo_path) {
            Storage::disk(Employee::PHOTO_DISK)->delete($old);
        }
    }

    /**
     * What a new employee form starts with. "Save and add another" passes the
     * job of the last employee in the URL, which is checked like any input.
     *
     * @return array<string, int|string|null>
     */
    private function defaults(Request $request, Company $company): array
    {
        $departments = $company->departments()->where('is_active', true)->pluck('id');
        $department = $request->integer('department');

        if (! $departments->contains($department)) {
            $department = $departments->count() === 1 ? $departments->first() : null;
        }

        return [
            'employee_number' => $this->nextNumber($company),
            'date_hired' => PayPeriods::today()->toDateString(),
            'department_id' => $department,
            'position_id' => $company->positions()->where('is_active', true)->where('department_id', $department)
                ->whereKey($request->integer('position'))->value('id'),
            'employment_status' => ($request->enum('employment', EmploymentStatus::class) ?? EmploymentStatus::Probationary)->value,
            'status' => EmployeeStatus::Active->value,
            'salary_type' => ($request->enum('salary', SalaryType::class) ?? SalaryType::Monthly)->value,
        ];
    }

    /**
     * Continue from the last employee added: EMP-0009 is followed by EMP-0010.
     */
    private function nextNumber(Company $company): string
    {
        $last = $company->employees()->latest('id')->value('employee_number');

        if (! is_string($last) || preg_match('/^(.*?)(\d{1,15})$/', $last, $parts) !== 1) {
            $parts = ['', 'EMP-', '0000'];
        }

        [, $prefix, $digits] = $parts;
        $number = (int) $digits;

        do {
            $number++;
            $next = $prefix.str_pad((string) $number, strlen($digits), '0', STR_PAD_LEFT);
        } while ($company->employees()->where('employee_number', $next)->exists());

        return $next;
    }

    /**
     * Get this year's leave for the profile. Null until the leave tables have
     * been added by the latest migration.
     *
     * @return list<array{id: int, name: string, available: float|null}>|null
     */
    private function leaveSummary(Employee $employee): ?array
    {
        if (! Schema::hasTable('leave_balances')) {
            return null;
        }

        $balances = LeaveBalances::forYear($employee->company, PayPeriods::today()->year, [$employee->id])[$employee->id] ?? [];

        return array_values(LeaveSetup::types($employee->company)->map(fn (LeaveType $type) => [
            'id' => $type->id,
            'name' => $type->name,
            'available' => ($balances[$type->id] ?? null)?->available(),
        ])->all());
    }

    /**
     * @return array<string, string|null>
     */
    private function maskedNumbers(Employee $employee): array
    {
        $numbers = [];

        foreach (PrivateNumber::FIELDS as $field) {
            $numbers[$field] = PrivateNumber::mask($employee->{$field});
        }

        return $numbers;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Company $company): array
    {
        return [
            'companyWorkDays' => $company->workDaysPerYear(),
            'departments' => $company->departments()->orderBy('name')->get(['id', 'name', 'is_active']),
            'positions' => $company->positions()->with('salaryGrade:id,name,min_monthly_pay,max_monthly_pay')
                ->orderBy('title')->get(['id', 'title', 'department_id', 'salary_grade_id', 'is_active']),
            'employmentStatuses' => $this->options(EmploymentStatus::cases()),
            'statuses' => $this->options(EmployeeStatus::cases()),
            'salaryTypes' => $this->options(SalaryType::cases()),
        ];
    }

    /**
     * @param  array<int, EmploymentStatus|EmployeeStatus|SalaryType>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_values(array_map(
            fn (EmploymentStatus|EmployeeStatus|SalaryType $case) => ['value' => $case->value, 'label' => $case->label()],
            $cases,
        ));
    }
}
