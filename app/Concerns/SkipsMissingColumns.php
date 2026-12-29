<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a form keep working between a code update and running its migration.
 * Values of columns that do not exist yet are left out.
 *
 * @phpstan-require-extends Model
 */
trait SkipsMissingColumns
{
    private static bool $hasNewColumns = false;

    /**
     * @return non-empty-list<string> Columns added by the latest migration
     */
    abstract protected static function newColumns(): array;

    protected static function bootSkipsMissingColumns(): void
    {
        static::saving(function (Model $model): void {
            $changed = array_intersect(static::newColumns(), array_keys($model->getDirty()));

            if ($changed === [] || self::$hasNewColumns) {
                return;
            }

            self::$hasNewColumns = Schema::hasColumn($model->getTable(), static::newColumns()[0]);

            if (! self::$hasNewColumns) {
                $model->setRawAttributes(array_diff_key($model->getAttributes(), array_flip($changed)));
            }
        });
    }
}
