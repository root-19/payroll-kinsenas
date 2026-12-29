<?php

namespace App\Support\Presets;

use App\Enums\BusinessType;
use Illuminate\Support\Str;

/**
 * Departments a small company of each business type usually starts with.
 */
final class DepartmentPresets
{
    private const array SHARED = ['Administration' => 'ADM', 'Human Resources' => 'HR', 'Finance' => 'FIN'];

    /**
     * @return list<Preset>
     */
    public static function for(BusinessType $type): array
    {
        $departments = match ($type) {
            BusinessType::Retail => ['Store Operations' => 'STO', 'Inventory' => 'INV', 'Purchasing' => 'PUR'],
            BusinessType::FoodService => ['Kitchen' => 'KIT', 'Dining Service' => 'DIN', 'Purchasing' => 'PUR'],
            BusinessType::Services => ['Operations' => 'OPS', 'Sales' => 'SAL', 'Customer Service' => 'CS'],
            BusinessType::Manufacturing => ['Production' => 'PRD', 'Quality Control' => 'QC', 'Maintenance' => 'MNT', 'Warehouse' => 'WH'],
            BusinessType::Construction => ['Site Operations' => 'SITE', 'Engineering' => 'ENG', 'Safety' => 'SAF', 'Purchasing' => 'PUR'],
            BusinessType::Logistics => ['Dispatch' => 'DSP', 'Fleet' => 'FLT', 'Warehouse' => 'WH'],
            BusinessType::Healthcare => ['Nursing' => 'NUR', 'Medical' => 'MED', 'Laboratory' => 'LAB', 'Front Desk' => 'FD'],
            BusinessType::Other => ['Operations' => 'OPS', 'Sales' => 'SAL'],
        } + self::SHARED;

        return array_map(fn (string $name, string $code) => new Preset(Str::slug($name), [
            'name' => $name,
            'code' => $code,
            'description' => null,
            'is_active' => true,
        ]), array_keys($departments), $departments);
    }
}
