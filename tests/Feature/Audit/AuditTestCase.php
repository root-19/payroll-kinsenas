<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use Tests\Feature\Leave\LeaveTestCase;

abstract class AuditTestCase extends LeaveTestCase
{
    /**
     * Get the entries as "module action: description", oldest first, from the
     * given entry on.
     *
     * @return list<string>
     */
    protected function entries(int $after = 0): array
    {
        return array_values(AuditLog::query()->where('id', '>', $after)->orderBy('id')->get()
            ->map(fn (AuditLog $log) => "{$log->module->value} {$log->action->value}: {$log->description}")->all());
    }

    protected function last(): int
    {
        return (int) AuditLog::query()->max('id');
    }

    protected function latest(): AuditLog
    {
        return AuditLog::query()->latest('id')->firstOrFail();
    }
}
