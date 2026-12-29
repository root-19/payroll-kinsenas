<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\OutsideRule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * How employees of a company may time in and out from the portal.
 *
 * @property int $id
 * @property bool $is_enabled
 * @property OutsideRule $outside_rule
 * @property list<string> $networks
 */
#[Fillable(['is_enabled', 'outside_rule', 'networks'])]
class TimeClockSetting extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'outside_rule' => OutsideRule::class,
            'networks' => 'array',
        ];
    }
}
