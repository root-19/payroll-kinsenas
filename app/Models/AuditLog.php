<?php

namespace App\Models;

use App\Concerns\BelongsToCompany;
use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Support\Audit\AuditLogBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing that happened. Written by App\Support\Audit\Audit only, and never
 * changed or deleted afterwards.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $user_name
 * @property AuditModule $module
 * @property AuditAction $action
 * @property string $description
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property list<array{label: string, old?: string|null, new?: string|null}>|null $changes
 * @property string|null $ip_address
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'company_id', 'user_id', 'user_name', 'module', 'action', 'description', 'subject_type', 'subject_id',
    'changes', 'ip_address',
])]
#[UseEloquentBuilder(AuditLogBuilder::class)]
class AuditLog extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'module' => AuditModule::class,
            'action' => AuditAction::class,
            'changes' => 'array',
        ];
    }
}
