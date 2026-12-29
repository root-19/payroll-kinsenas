<?php

namespace App\Support\Presets;

use App\Enums\BusinessType;
use Illuminate\Support\Str;

/**
 * Common job titles for each business type. Departments use the names from
 * DepartmentPresets and grades the keys from SalaryGradePresets.
 */
final class PositionPresets
{
    /**
     * Marks a department or grade that has to be added along with the position.
     */
    public const string NEW_PREFIX = 'preset:';

    private const array SHARED = [
        ['General Manager', 'Administration', SalaryGradePresets::SENIOR],
        ['Administrative Assistant', 'Administration', SalaryGradePresets::ENTRY],
        ['HR Officer', 'Human Resources', SalaryGradePresets::SKILLED],
        ['Bookkeeper', 'Finance', SalaryGradePresets::SKILLED],
    ];

    /**
     * @return list<Preset>
     */
    public static function for(BusinessType $type): array
    {
        $entry = SalaryGradePresets::ENTRY;
        $skilled = SalaryGradePresets::SKILLED;
        $supervisor = SalaryGradePresets::SUPERVISOR;
        $manager = SalaryGradePresets::MANAGER;
        $senior = SalaryGradePresets::SENIOR;

        $positions = match ($type) {
            BusinessType::Retail => [
                ['Store Manager', 'Store Operations', $manager],
                ['Store Supervisor', 'Store Operations', $supervisor],
                ['Cashier', 'Store Operations', $entry],
                ['Sales Associate', 'Store Operations', $entry],
                ['Stock Clerk', 'Inventory', $entry],
                ['Purchasing Officer', 'Purchasing', $skilled],
            ],
            BusinessType::FoodService => [
                ['Restaurant Manager', 'Dining Service', $manager],
                ['Shift Supervisor', 'Dining Service', $supervisor],
                ['Cashier', 'Dining Service', $entry],
                ['Service Crew', 'Dining Service', $entry],
                ['Head Cook', 'Kitchen', $supervisor],
                ['Cook', 'Kitchen', $skilled],
                ['Kitchen Helper', 'Kitchen', $entry],
                ['Purchasing Officer', 'Purchasing', $skilled],
            ],
            BusinessType::Manufacturing => [
                ['Production Manager', 'Production', $manager],
                ['Production Supervisor', 'Production', $supervisor],
                ['Machine Operator', 'Production', $skilled],
                ['Production Worker', 'Production', $entry],
                ['Quality Inspector', 'Quality Control', $skilled],
                ['Maintenance Technician', 'Maintenance', $skilled],
                ['Warehouse Clerk', 'Warehouse', $entry],
            ],
            BusinessType::Construction => [
                ['Project Engineer', 'Engineering', $manager],
                ['Foreman', 'Site Operations', $supervisor],
                ['Mason', 'Site Operations', $skilled],
                ['Carpenter', 'Site Operations', $skilled],
                ['Electrician', 'Site Operations', $skilled],
                ['Laborer', 'Site Operations', $entry],
                ['Safety Officer', 'Safety', $supervisor],
                ['Purchasing Officer', 'Purchasing', $skilled],
            ],
            BusinessType::Logistics => [
                ['Fleet Supervisor', 'Fleet', $supervisor],
                ['Driver', 'Fleet', $skilled],
                ['Mechanic', 'Fleet', $skilled],
                ['Delivery Helper', 'Fleet', $entry],
                ['Dispatcher', 'Dispatch', $skilled],
                ['Warehouse Clerk', 'Warehouse', $entry],
            ],
            BusinessType::Healthcare => [
                ['Physician', 'Medical', $senior],
                ['Nurse', 'Nursing', $supervisor],
                ['Nursing Aide', 'Nursing', $entry],
                ['Medical Technologist', 'Laboratory', $supervisor],
                ['Receptionist', 'Front Desk', $entry],
            ],
            BusinessType::Services => [
                ['Operations Manager', 'Operations', $manager],
                ['Operations Assistant', 'Operations', $entry],
                ['Sales Representative', 'Sales', $skilled],
                ['Customer Service Representative', 'Customer Service', $entry],
            ],
            BusinessType::Other => [
                ['Operations Manager', 'Operations', $manager],
                ['Operations Assistant', 'Operations', $entry],
                ['Sales Representative', 'Sales', $skilled],
            ],
        };

        return array_map(fn (array $position) => new Preset(Str::slug($position[0]), [
            'title' => $position[0],
            'department_id' => self::NEW_PREFIX.Str::slug($position[1]),
            'salary_grade_id' => self::NEW_PREFIX.$position[2],
            'is_active' => true,
        ]), [...$positions, ...self::SHARED]);
    }
}
