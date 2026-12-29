<?php

namespace App\Support\Audit;

use App\Enums\AuditModule;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\PayrollSchedule;
use App\Models\Position;
use App\Models\SalaryGrade;
use App\Models\WorkShift;
use BackedEnum;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What the audit log says about records that are added, changed and deleted.
 */
final class AuditedRecords
{
    /**
     * The only fields whose old and new values may be stored. Any other field,
     * also a new one, is only named. Never add pay, government or bank
     * numbers, contact details or notes.
     */
    private const array SHOWN = [
        Company::class => ['name', 'trade_name', 'business_type', 'city', 'province', 'work_days_per_year'],
        Department::class => ['name', 'code', 'is_active'],
        Position::class => ['title', 'department_id', 'salary_grade_id', 'is_active'],
        SalaryGrade::class => ['name', 'code', 'is_active'],
        WorkShift::class => ['name', 'starts_at', 'ends_at', 'break_minutes', 'grace_minutes', 'work_days', 'is_active'],
        Holiday::class => ['name', 'date', 'type'],
        LeaveType::class => [
            'name', 'code', 'days_per_year', 'balance_basis', 'counts_calendar_days', 'eligibility', 'eligibility_months',
            'first_year', 'unused_policy', 'carry_max_days', 'carry_expires', 'is_paid', 'is_active',
        ],
        PayrollSchedule::class => [
            'frequency', 'first_cutoff_day', 'first_pay_day', 'second_cutoff_day', 'second_pay_day', 'cutoff_weekday',
            'pay_weekday', 'move_payday_earlier',
        ],
        Employee::class => [
            'employee_number', 'first_name', 'middle_name', 'last_name', 'suffix', 'department_id', 'position_id',
            'date_hired', 'employment_status', 'regularized_on', 'status', 'end_date',
        ],
    ];

    /** Fields that say nothing to a reader. */
    private const array IGNORED = ['created_at', 'updated_at', 'deleted_at', 'preset_key', 'owner_id'];

    private const array LABELS = [
        'tin' => 'TIN',
        'sss_number' => 'SSS number',
        'philhealth_number' => 'PhilHealth number',
        'pagibig_number' => 'Pag-IBIG number',
        'zip_code' => 'ZIP code',
        'employee_number' => 'Employee ID',
        'is_active' => 'Active',
        'is_paid' => 'Paid',
        'department_id' => 'Department',
        'position_id' => 'Position',
        'salary_grade_id' => 'Salary grade',
        'work_days_per_year' => 'Paid days per year',
        'photo_path' => 'Photo',
        'logo_path' => 'Logo',
        'starts_at' => 'Start time',
        'ends_at' => 'End time',
        'regularized_on' => 'Regular since',
    ];

    private const array WEEKDAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function module(Model $record): AuditModule
    {
        return $record instanceof Employee ? AuditModule::Employees : AuditModule::Company;
    }

    /**
     * Name a record in a sentence, such as "department Finance".
     */
    public static function name(Model $record): string
    {
        return match (true) {
            $record instanceof Employee => "employee {$record->fullName()}",
            $record instanceof Position => "position {$record->title}",
            $record instanceof Company => 'the company profile',
            $record instanceof PayrollSchedule => 'the payroll schedule',
            default => mb_strtolower(Str::headline(class_basename($record))).' '.$record->getAttribute('name'),
        };
    }

    /**
     * Compare a record that was just updated with what it was before.
     *
     * @return list<array{label: string, old?: string|null, new?: string|null}>
     */
    public static function changes(Model $record): array
    {
        $shown = self::SHOWN[$record::class] ?? [];
        $changes = [];

        foreach (array_keys($record->getChanges()) as $field) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }

            $change = ['label' => self::LABELS[$field] ?? Str::ucfirst(str_replace('_', ' ', $field))];

            if (in_array($field, $shown, true)) {
                $change['old'] = self::text($record, $field, $record->getOriginal($field));
                $change['new'] = self::text($record, $field, $record->getAttribute($field));
            }

            $changes[] = $change;
        }

        return $changes;
    }

    private static function text(Model $record, string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null, $value === '' => null,
            $field === 'department_id' => Department::query()->whereKey($value)->value('name'),
            $field === 'position_id' => Position::query()->whereKey($value)->value('title'),
            $field === 'salary_grade_id' => SalaryGrade::query()->whereKey($value)->value('name'),
            in_array($field, ['cutoff_weekday', 'pay_weekday'], true) => self::WEEKDAYS[$value] ?? (string) $value,
            $record instanceof PayrollSchedule && $value === PayrollSchedule::LAST_DAY => 'Last day of the month',
            $value instanceof BackedEnum => method_exists($value, 'label') ? $value->label() : (string) $value->value,
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value)->format('j M Y'),
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => implode(', ', array_map(
                fn (mixed $item) => $field === 'work_days' ? mb_substr(self::WEEKDAYS[$item] ?? '', 0, 3) : (string) $item,
                $value,
            )),
            default => (string) $value,
        };
    }
}
