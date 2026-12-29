<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Pay rules of one employee.
 *
 * @property int $id
 * @property int $employee_id
 * @property bool $is_minimum_wage_earner
 * @property bool $earns_premiums
 */
#[Fillable(['is_minimum_wage_earner', 'earns_premiums'])]
class PayrollProfile extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_minimum_wage_earner' => 'boolean', 'earns_premiums' => 'boolean'];
    }
}
