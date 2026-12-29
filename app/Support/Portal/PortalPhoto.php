<?php

namespace App\Support\Portal;

use App\Models\Employee;

/**
 * The photo of the signed-in employee. The employees.photo route is closed to
 * them, because it shows anyone.
 */
final class PortalPhoto
{
    public static function url(Employee $employee): ?string
    {
        return $employee->photo_path === null
            ? null
            : route('portal.photo', ['v' => substr(md5($employee->photo_path), 0, 8)], absolute: false);
    }
}
