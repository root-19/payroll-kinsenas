<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One day a request uses. Rest days and holidays that do not count have none.
 *
 * @property int $id
 * @property int $leave_request_id
 * @property string $date Y-m-d
 * @property numeric-string $days 1.00 or 0.50
 */
#[Fillable(['date', 'days'])]
class LeaveRequestDay extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['days' => 'decimal:2'];
    }
}
