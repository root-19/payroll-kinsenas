<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A place where employees may time in, as a circle on the map.
 *
 * @property int $id
 * @property string $name
 * @property float $latitude
 * @property float $longitude
 * @property int $radius_m
 */
#[Fillable(['name', 'latitude', 'longitude', 'radius_m'])]
class WorkSite extends Model
{
    use BelongsToCompany;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer'];
    }
}
