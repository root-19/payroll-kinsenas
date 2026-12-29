<?php

namespace App\Concerns;

use App\Enums\AuditAction;
use App\Models\Company;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditedRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes adding, changing and deleting a record to the audit log, in the same
 * transaction.
 *
 * @phpstan-require-extends Model
 */
trait RecordsChanges
{
    protected static function bootRecordsChanges(): void
    {
        static::created(fn (Model $record) => Audit::record(
            AuditedRecords::module($record),
            AuditAction::Added,
            'Added '.AuditedRecords::name($record).'.',
            $record,
        ));

        static::updated(function (Model $record): void {
            $changes = AuditedRecords::changes($record);

            if ($changes !== []) {
                Audit::record(
                    AuditedRecords::module($record),
                    AuditAction::Changed,
                    'Changed '.AuditedRecords::name($record).'.',
                    $record,
                    $changes,
                );
            }
        });

        static::deleted(function (Model $record): void {
            // The log goes with its company.
            if (! $record instanceof Company) {
                Audit::record(
                    AuditedRecords::module($record),
                    AuditAction::Deleted,
                    'Deleted '.AuditedRecords::name($record).'.',
                    $record,
                );
            }
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn (): bool => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn (): ?bool => parent::delete());
    }
}
