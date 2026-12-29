<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\ContributionTiming;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property ContributionTiming $contribution_timing
 */
#[Fillable(['contribution_timing'])]
class PayrollSetting extends Model
{
    use BelongsToCompany;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['contribution_timing' => ContributionTiming::class];
    }

    public static function timingFor(Company $company): ContributionTiming
    {
        return self::query()->where('company_id', $company->id)->first()->contribution_timing ?? ContributionTiming::Split;
    }
}
