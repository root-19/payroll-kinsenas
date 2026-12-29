<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Models\AuditLog;
use App\Models\Company;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditLinks;
use App\Support\PayPeriods;
use App\Support\SafeSpreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Shows the audit log to the owner. Entries cannot be changed or deleted.
 */
class AuditLogController extends Controller
{
    use ListsRecords;

    private const int ROWS = 25;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $filters = $this->auditFilters($request);
        [$start, $end, $error] = $this->period($request);
        $isReady = Audit::isReady();

        $logs = $isReady
            ? $this->entries($company, $filters, $start, $end)->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(self::ROWS)->withQueryString()
            : new LengthAwarePaginator([], 0, self::ROWS);
        $links = AuditLinks::for($company, array_values($logs->items()));

        return Inertia::render('audit-logs', [
            'logs' => $logs->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'date' => self::local($log)->format('j M Y'),
                'time' => self::local($log)->format('g:i:s A'),
                'user' => $log->user_name,
                'action' => $log->action->label(),
                'module' => $log->module->label(),
                'description' => $log->description,
                'changes' => $log->changes ?? [],
                'ip_address' => $log->ip_address,
                'url' => $links[$log->id] ?? null,
            ]),
            'isReady' => $isReady,
            'period' => ['start' => $start, 'end' => $end, 'error' => $error],
            'periods' => self::periods(),
            'users' => $company->users()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($user) => ['value' => (string) $user->id, 'label' => $user->name]),
            'modules' => AuditModule::options(),
            'actions' => AuditAction::options(),
            'filters' => [...$filters, 'sort' => 'created_at', 'direction' => 'desc'],
        ]);
    }

    /**
     * Download the entries that match the filters of the page.
     */
    public function export(Request $request): BinaryFileResponse
    {
        abort_unless(Audit::isReady(), 404);

        $company = $this->company($request);
        $format = $this->filter($request, 'format') === 'csv' ? 'csv' : 'xlsx';
        [$start, $end] = $this->period($request);
        $entries = $this->entries($company, $this->auditFilters($request), $start, $end);
        $count = $entries->count();

        $path = (string) tempnam(sys_get_temp_dir(), 'log');
        SafeSpreadsheet::write(
            $path,
            $format,
            'Audit logs',
            ['Date', 'Time', 'User', 'Action', 'Module', 'Description', 'Changed', 'IP address'],
            // By id, so that entries added in the meantime do not shift the rows.
            $entries->lazyByIdDesc(500)->map(fn (AuditLog $log) => [
                self::local($log)->format('Y-m-d'),
                self::local($log)->format('H:i:s'),
                $log->user_name,
                $log->action->label(),
                $log->module->label(),
                $log->description,
                implode('; ', array_map(self::change(...), $log->changes ?? [])),
                $log->ip_address,
            ]),
        );

        Audit::record(
            AuditModule::AuditLogs, AuditAction::Exported,
            'Exported '.Audit::count($count, 'audit log entry', 'audit log entries').' to '.($format === 'csv' ? 'CSV' : 'Excel').'.',
        );

        return response()->download($path, "audit-logs-{$start}-to-{$end}.{$format}", [
            'Content-Type' => $format === 'csv'
                ? 'text/csv; charset=UTF-8'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->setPrivate()->deleteFileAfterSend();
    }

    /**
     * @return array{search: string|null, user: string|null, module: string|null, action: string|null}
     */
    private function auditFilters(Request $request): array
    {
        $user = $this->filter($request, 'user');

        return [
            'search' => $this->filter($request, 'search'),
            'user' => ctype_digit((string) $user) ? $user : null,
            'module' => AuditModule::tryFrom((string) $this->filter($request, 'module'))?->value,
            'action' => AuditAction::tryFrom((string) $this->filter($request, 'action'))?->value,
        ];
    }

    /**
     * @param  array{search: string|null, user: string|null, module: string|null, action: string|null}  $filters
     * @return HasMany<AuditLog, Company>
     */
    private function entries(Company $company, array $filters, string $start, string $end): HasMany
    {
        $entries = $company->hasMany(AuditLog::class)
            // Days in Manila; the times are stored in UTC.
            ->where('created_at', '>=', CarbonImmutable::parse($start, PayPeriods::TIMEZONE)->utc())
            ->where('created_at', '<', CarbonImmutable::parse($end, PayPeriods::TIMEZONE)->addDay()->utc())
            ->when($filters['user'] !== null, fn ($query) => $query->where('user_id', (int) $filters['user']))
            ->when($filters['module'] !== null, fn ($query) => $query->where('module', $filters['module']))
            ->when($filters['action'] !== null, fn ($query) => $query->where('action', $filters['action']));

        return $this->search($entries, $filters['search'], ['description', 'user_name']);
    }

    /**
     * Read the period from the address, or use the last 30 days.
     *
     * @return array{string, string, string|null} Start, end, and why the asked period was not used
     */
    private function period(Request $request): array
    {
        ['start' => $start, 'end' => $end] = self::periods()[1];
        $from = $this->filter($request, 'from');
        $to = $this->filter($request, 'to');

        if ($from === null && $to === null) {
            return [$start, $end, null];
        }

        $isValid = Validator::make(compact('from', 'to'), [
            'from' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
            'to' => 'required|date_format:Y-m-d|after:2000-01-01|before:2100-01-01',
        ])->passes();

        $error = match (true) {
            ! $isValid => 'Enter both dates.',
            $to < $from => 'The last day cannot be before the first day.',
            CarbonImmutable::parse($from)->diffInDays($to) > 366 => 'Choose a period of up to one year.',
            default => null,
        };

        return $error === null ? [(string) $from, (string) $to, null] : [$start, $end, $error];
    }

    /**
     * @return array{array{start: string, end: string, label: string}, array{start: string, end: string, label: string}, array{start: string, end: string, label: string}, array{start: string, end: string, label: string}}
     */
    private static function periods(): array
    {
        $today = PayPeriods::today();
        $last = fn (int $days) => [
            'start' => $today->subDays($days - 1)->toDateString(),
            'end' => $today->toDateString(),
            'label' => $days === 1 ? 'Today' : "Last {$days} days",
        ];

        return [$last(1), $last(30), $last(90), $last(365)];
    }

    /**
     * @param  array{label: string, old?: string|null, new?: string|null}  $change
     */
    private static function change(array $change): string
    {
        return array_key_exists('old', $change)
            ? sprintf('%s from %s to %s', $change['label'], $change['old'] ?? 'empty', $change['new'] ?? 'empty')
            : $change['label'];
    }

    private static function local(AuditLog $log): CarbonImmutable
    {
        return $log->created_at->timezone(PayPeriods::TIMEZONE);
    }
}
