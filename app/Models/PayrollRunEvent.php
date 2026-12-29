<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $payroll_run_id
 * @property int|null $user_id
 * @property string $user_name
 * @property string $event created, submitted, returned, approved, paid or reopened
 * @property string|null $reason
 * @property numeric-string $net
 * @property Carbon|null $created_at
 */
class PayrollRunEvent extends Model
{
    use BelongsToCompany;
}
