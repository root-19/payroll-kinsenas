<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use App\Enums\HolidayType;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $date Y-m-d
 * @property HolidayType $type
 * @property string|null $preset_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'date', 'type'])]
class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => HolidayType::class];
    }
}
