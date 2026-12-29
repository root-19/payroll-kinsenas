<?php

namespace App\Support;

use App\Models\Company;

/**
 * The company setup steps, in the order of the sidebar. A step is done once
 * something is saved; suggested presets do not count.
 */
final class SetupProgress
{
    /**
     * @return list<array{key: string, label: string, action: string, count: int|null, done: bool, href: string}>
     */
    public static function steps(?Company $company): array
    {
        $company?->loadCount(['departments', 'positions', 'salaryGrades', 'workShifts', 'holidays', 'leaveTypes']);

        $step = fn (string $key, string $label, string $action, ?int $count, ?bool $done = null) => [
            'key' => $key,
            'label' => $label,
            'action' => $action,
            'count' => $count,
            'done' => $done ?? $count > 0,
            'href' => route("company.{$key}.".($count === null ? 'edit' : 'index'), absolute: false),
        ];
        $count = fn (string $relation): int => (int) $company?->getAttribute("{$relation}_count");

        return [
            $step('profile', 'Company Profile', 'Fill in company profile', null, $company !== null),
            $step('departments', 'Departments', 'Add departments', $count('departments')),
            $step('positions', 'Positions', 'Add positions', $count('positions')),
            $step('salary-grades', 'Salary Grades', 'Add salary grades', $count('salary_grades')),
            $step('work-shifts', 'Work Shifts', 'Add work shifts', $count('work_shifts')),
            $step('holidays', 'Holidays', 'Add holidays', $count('holidays')),
            $step('leave-types', 'Leave Types', 'Add leave types', $count('leave_types')),
            $step('payroll-schedule', 'Payroll Schedule', 'Set payroll schedule', null, $company !== null && $company->payrollSchedule()->exists()),
        ];
    }

    /**
     * Get the next open step to offer on a setup page, once the step of the
     * page itself is done.
     *
     * @return array{label: string, action: string, href: string}|null
     */
    public static function next(Company $company, ?string $routeName): ?array
    {
        // Other modules use the same middleware; skip the counting for them.
        if (! str_starts_with((string) $routeName, 'company.')) {
            return null;
        }

        $steps = self::steps($company);
        $current = array_find($steps, fn (array $step) => str_starts_with($routeName, "company.{$step['key']}."));
        $next = array_find($steps, fn (array $step) => ! $step['done']);

        return $current === null || ! $current['done'] || $next === null
            ? null
            : ['label' => $next['label'], 'action' => $next['action'], 'href' => $next['href']];
    }
}
