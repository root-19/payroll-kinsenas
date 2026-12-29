<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Entries are only ever added. Saving, touching or deleting an entry goes
 * through these methods too, so none of them work.
 *
 * @extends Builder<AuditLog>
 */
final class AuditLogBuilder extends Builder
{
    public function update(array $values): never
    {
        $this->refuse();
    }

    public function upsert(array $values, $uniqueBy, $update = null): never
    {
        $this->refuse();
    }

    public function increment($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    public function decrement($column, $amount = 1, array $extra = []): never
    {
        $this->refuse();
    }

    /**
     * @param  string|array<int, string>|null  $column
     */
    public function touch($column = null): never
    {
        $this->refuse();
    }

    public function delete(): never
    {
        $this->refuse();
    }

    public function forceDelete(): never
    {
        $this->refuse();
    }

    public function truncate(): never
    {
        $this->refuse();
    }

    private function refuse(): never
    {
        throw new LogicException('Audit log entries cannot be changed or deleted.');
    }
}
