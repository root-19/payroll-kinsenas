<?php

namespace App\Models;

use App\Concerns\RecordsChanges;
use App\Enums\BusinessType;
use App\Support\Audit\Audit;
use App\Support\PayRates;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $owner_id
 * @property string $name
 * @property string|null $trade_name
 * @property BusinessType|null $business_type
 * @property string|null $tin
 * @property string|null $sss_number
 * @property string|null $philhealth_number
 * @property string|null $pagibig_number
 * @property string|null $address
 * @property string|null $city
 * @property string|null $province
 * @property string|null $zip_code
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $logo_path
 * @property numeric-string $work_days_per_year
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'trade_name', 'business_type', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'address', 'city', 'province', 'zip_code', 'email', 'phone'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, RecordsChanges;

    /**
     * Logos are private files, shown through the company.logo route.
     */
    public const string LOGO_DISK = 'local';

    protected static function booted(): void
    {
        // Positions restrict the deletion of departments and salary grades, so
        // they have to go before the database cascades to the other records.
        static::deleting(function (Company $company): void {
            // One by one, so that each photo is deleted too.
            // The audit log is deleted with the company, so nothing is added to it.
            Audit::quietly(fn () => $company->employees()->withTrashed()->lazyById()->each(fn (Employee $employee) => $employee->forceDelete()));
            $company->positions()->delete();
        });

        static::deleted(function (Company $company): void {
            if ($company->logo_path !== null) {
                Storage::disk(self::LOGO_DISK)->delete($company->logo_path);
            }
        });
    }

    /**
     * Determine if the user owns the company and may change its setup.
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->id && ! $user->isEmployee();
    }

    /**
     * Get the logo address. It changes with the file, so browsers can cache it.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path === null
            ? null
            : route('company.logo', ['v' => substr(md5($this->logo_path), 0, 8)], absolute: false);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'work_days_per_year' => 'decimal:1',
        ];
    }

    /**
     * Get the days per year that turn a monthly pay into a daily rate.
     *
     * @return numeric-string
     */
    public function workDaysPerYear(): string
    {
        // A company that was just created has not read the default yet.
        return $this->work_days_per_year ?? PayRates::DEFAULT_DAYS;
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Department, $this>
     */
    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }

    /**
     * @return HasMany<SalaryGrade, $this>
     */
    public function salaryGrades(): HasMany
    {
        return $this->hasMany(SalaryGrade::class);
    }

    /**
     * @return HasMany<WorkShift, $this>
     */
    public function workShifts(): HasMany
    {
        return $this->hasMany(WorkShift::class);
    }

    /**
     * @return HasMany<Holiday, $this>
     */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }

    /**
     * @return HasMany<LeaveType, $this>
     */
    public function leaveTypes(): HasMany
    {
        return $this->hasMany(LeaveType::class);
    }

    /**
     * @return HasOne<PayrollSchedule, $this>
     */
    public function payrollSchedule(): HasOne
    {
        return $this->hasOne(PayrollSchedule::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<LeaveBalance, $this>
     */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @return HasMany<LeaveYearClosing, $this>
     */
    public function leaveYearClosings(): HasMany
    {
        return $this->hasMany(LeaveYearClosing::class);
    }
}
