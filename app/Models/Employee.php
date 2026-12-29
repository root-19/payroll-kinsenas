<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use App\Concerns\SkipsMissingColumns;
use App\Enums\EmployeeStatus;
use App\Enums\EmploymentStatus;
use App\Enums\SalaryType;
use App\Support\PayRates;
use App\Support\Portal\PortalAccess;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $department_id
 * @property int|null $position_id
 * @property string $employee_number
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string|null $suffix
 * @property string|null $photo_path
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $city
 * @property string|null $province
 * @property string|null $zip_code
 * @property Carbon $date_hired
 * @property EmploymentStatus $employment_status
 * @property Carbon|null $regularized_on
 * @property EmployeeStatus $status
 * @property Carbon|null $end_date
 * @property string|null $tin
 * @property string|null $sss_number
 * @property string|null $philhealth_number
 * @property string|null $pagibig_number
 * @property SalaryType $salary_type
 * @property numeric-string $basic_pay
 * @property numeric-string|null $work_days_per_year
 * @property string|null $bank_name
 * @property string|null $bank_account_name
 * @property string|null $bank_account_number
 * @property-read Company $company
 * @property-read Department|null $department
 * @property-read Position|null $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'department_id', 'position_id', 'employee_number', 'first_name', 'middle_name', 'last_name', 'suffix',
    'email', 'phone', 'address', 'city', 'province', 'zip_code', 'date_hired', 'employment_status', 'regularized_on',
    'status', 'end_date', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'salary_type', 'basic_pay', 'work_days_per_year',
    'bank_name', 'bank_account_name', 'bank_account_number',
])]
#[Hidden([
    'photo_path', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'salary_type', 'basic_pay',
    'work_days_per_year', 'bank_name', 'bank_account_name', 'bank_account_number',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges, SkipsMissingColumns, SoftDeletes;

    protected static function newColumns(): array
    {
        return ['regularized_on'];
    }

    /**
     * Photos are private files, shown through the employees.photo route.
     */
    public const string PHOTO_DISK = 'local';

    protected static function booted(): void
    {
        // Before the delete, because the database then forgets whose login it was.
        static::deleting(fn (Employee $employee) => PortalAccess::forget($employee));

        // Free the employee ID, so that a record deleted by mistake can be
        // entered again under the same one.
        static::deleted(function (Employee $employee): void {
            if (! $employee->isForceDeleting()) {
                $employee->newQueryWithoutScopes()->whereKey($employee->id)
                    ->update(['employee_number' => "{$employee->employee_number}~{$employee->id}"]);
            }
        });

        static::forceDeleted(function (Employee $employee): void {
            if ($employee->photo_path !== null) {
                Storage::disk(self::PHOTO_DISK)->delete($employee->photo_path);
            }

            Storage::disk(LeaveRequest::ATTACHMENT_DISK)->deleteDirectory(LeaveRequest::attachmentFolder($employee->id));
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_hired' => 'date:Y-m-d',
            'employment_status' => EmploymentStatus::class,
            'regularized_on' => 'date:Y-m-d',
            'status' => EmployeeStatus::class,
            'end_date' => 'date:Y-m-d',
            'tin' => 'encrypted',
            'sss_number' => 'encrypted',
            'philhealth_number' => 'encrypted',
            'pagibig_number' => 'encrypted',
            'salary_type' => SalaryType::class,
            'basic_pay' => 'decimal:2',
            'work_days_per_year' => 'decimal:1',
            'bank_account_number' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function fullName(): string
    {
        return implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name, $this->suffix]));
    }

    /**
     * Get the name for lists, last name first.
     */
    public function listName(): string
    {
        return $this->last_name.', '.implode(' ', array_filter([$this->first_name, $this->middle_name, $this->suffix]));
    }

    /**
     * Get the photo address. It changes with the file, so browsers can cache it.
     */
    public function photoUrl(): ?string
    {
        return $this->photo_path === null
            ? null
            : route('employees.photo', ['employee' => $this->id, 'v' => substr(md5($this->photo_path), 0, 8)], absolute: false);
    }

    /**
     * Get the rates, using the company's days per year unless the employee has
     * their own.
     */
    public function rates(): PayRates
    {
        return PayRates::from(
            $this->salary_type,
            $this->basic_pay,
            $this->work_days_per_year ?? $this->company->workDaysPerYear(),
        );
    }

    /**
     * List what payroll needs that has not been filled in.
     *
     * @return list<string>
     */
    public function missingPayrollDetails(): array
    {
        $fields = [
            'department_id' => 'Department',
            'position_id' => 'Position',
            'tin' => 'TIN',
            'sss_number' => 'SSS number',
            'philhealth_number' => 'PhilHealth number',
            'pagibig_number' => 'Pag-IBIG number',
            'bank_account_number' => 'Bank account',
        ];

        return array_values(array_filter($fields, fn (string $field) => $this->{$field} === null, ARRAY_FILTER_USE_KEY));
    }
}
