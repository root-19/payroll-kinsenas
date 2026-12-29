<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Concerns\RecordsChanges;
use Database\Factories\SalaryGradeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property string $min_monthly_pay
 * @property string $max_monthly_pay
 * @property bool $is_active
 * @property string|null $preset_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'code', 'min_monthly_pay', 'max_monthly_pay', 'is_active'])]
class SalaryGrade extends Model
{
    /** @use HasFactory<SalaryGradeFactory> */
    use BelongsToCompany, HasFactory, RecordsChanges;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_monthly_pay' => 'decimal:2',
            'max_monthly_pay' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Position, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(Position::class);
    }
}
