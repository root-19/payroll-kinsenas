<?php

namespace Tests\Feature\Audit;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Portal\PortalAccess;
use Closure;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use OpenSpout\Reader\CSV\Reader;

class AuditLogPageTest extends AuditTestCase
{
    public function test_the_newest_entry_comes_first_in_manila_time(): void
    {
        // 1:30 AM on 3 June in Manila.
        $this->travelTo('2026-06-02 17:30:00');
        $employee = $this->employee(['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Reyes', 'suffix' => null]);
        $department = Department::factory()->create(['company_id' => $this->company->id, 'name' => 'Finance']);
        $department->delete();

        $this->get(route('audit-logs.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('audit-logs')
            ->where('period.start', '2026-05-05')->where('period.end', '2026-06-03')
            ->where('logs.data.0.description', 'Deleted department Finance.')->where('logs.data.0.url', null)
            ->where('logs.data.1.url', null)
            ->where('logs.data.2.description', 'Added employee Ana Reyes.')
            ->where('logs.data.2.url', route('employees.show', $employee, absolute: false))
            ->where('logs.data.2.date', '3 Jun 2026')->where('logs.data.2.time', '1:30:00 AM')
            ->where('logs.data.2.user', $this->user->name)->where('logs.data.2.module', 'Employees')->where('logs.data.2.action', 'Added'));

        // The day starts at midnight in Manila.
        $this->assertSame(0, $this->total(['from' => '2026-06-02', 'to' => '2026-06-02', 'module' => 'employees']));
        $this->assertSame(1, $this->total(['from' => '2026-06-03', 'to' => '2026-06-03', 'module' => 'employees']));
    }

    public function test_search_filters_pages_and_junk(): void
    {
        $colleague = User::factory()->create(['name' => 'Carla Santos', 'company_id' => $this->company->id]);
        $from = $this->last();
        for ($i = 1; $i <= 30; $i++) {
            Audit::record(AuditModule::Payroll, AuditAction::Approved, "Approved run {$i}_x.");
        }
        Audit::record(AuditModule::Payroll, AuditAction::Paid, 'Paid run 1.', user: $colleague);

        $this->assertCount(31, $this->entries($from));
        $this->assertSame(31, $this->total(['module' => 'payroll']));
        $this->assertSame(1, $this->total(['module' => 'payroll', 'action' => 'paid']));
        $this->assertSame(1, $this->total(['user' => (string) $colleague->id]));
        $this->assertSame(1, $this->total(['search' => 'carla']));
        $this->assertSame(1, $this->total(['search' => 'run 7_']));
        $this->assertSame(0, $this->total(['search' => 'nothing like this']));
        $this->get(route('audit-logs.index', ['module' => 'payroll', 'page' => 2]))->assertInertia(fn (Assert $page) => $page->has('logs.data', 6));

        $this->get(route('audit-logs.index', ['module' => ['x'], 'action' => 'x', 'user' => "1' or 1=1", 'from' => 'x', 'to' => '2026-01-01']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('filters.module', null)->where('filters.user', null)->where('period.error', 'Enter both dates.'));
        $this->get(route('audit-logs.index', ['from' => '2020-01-01', 'to' => '2026-01-01']))
            ->assertInertia(fn (Assert $page) => $page->where('period.error', 'Choose a period of up to one year.'));
    }

    public function test_the_export_follows_the_filters_and_is_logged(): void
    {
        $department = Department::factory()->create(['company_id' => $this->company->id, 'name' => 'Finance']);
        $department->update(['name' => '=1+1', 'description' => 'x']);
        $this->employee();

        $response = $this->get(route('audit-logs.export', ['format' => 'csv', 'module' => 'company', 'action' => 'changed']))->assertOk();
        $response->assertHeader('Cache-Control', 'no-store, private');
        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertCount(2, $rows);
        $this->assertSame('2026-06-01', $rows[1][0]);
        $this->assertSame('17:00:00', $rows[1][1]);
        $this->assertSame('Name from Finance to =1+1; Description', $rows[1][6]);
        $this->assertSame('audit_logs exported: Exported 1 audit log entry to CSV.', $this->entries()[count($this->entries()) - 1]);
        $this->get(route('audit-logs.export'))->assertOk();
    }

    public function test_other_companies_employees_and_guests_see_nothing(): void
    {
        $other = User::query()->findOrFail($this->otherCompany->owner_id);
        $theirs = Department::factory()->create(['company_id' => $this->otherCompany->id, 'name' => 'Their Secret']);
        $this->assertSame($this->otherCompany->id, $this->latest()->company_id);
        $this->assertSame(0, $this->total(['search' => 'Their Secret']));
        $this->assertSame(0, $this->total(['user' => (string) $other->id]));

        // An entry that points to a record of another company gets no link.
        AuditLog::query()->create([
            'company_id' => $this->company->id, 'user_name' => 'x', 'module' => 'company', 'action' => 'added', 'description' => 'Odd.',
            'subject_type' => 'department', 'subject_id' => $theirs->id,
        ]);
        $this->get(route('audit-logs.index', ['search' => 'Odd.']))->assertInertia(fn (Assert $page) => $page->where('logs.data.0.url', null));

        $ana = $this->employee(['date_hired' => '2024-01-08']);
        $login = PortalAccess::accept(basename((string) PortalAccess::invite($ana, $this->user)), 'ana@example.com', 'password');
        $this->assertNotNull($login);
        $this->actingAs(User::query()->findOrFail($login->id));
        $this->get(route('audit-logs.index'))->assertNotFound();
        $this->get(route('audit-logs.export'))->assertNotFound();

        $this->actingAs(User::factory()->create(['company_id' => $this->company->id]));
        $this->get(route('audit-logs.index'))->assertForbidden();

        $this->post(route('logout'));
        $this->get(route('audit-logs.index'))->assertRedirect(route('login'));
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        Audit::record(AuditModule::Company, AuditAction::Changed, 'Kept.');
        $log = $this->latest();

        $attempts = [
            fn () => $log->update(['description' => 'x']),
            fn () => $log->forceFill(['description' => 'x'])->saveQuietly(),
            fn () => $log->touch(),
            fn () => $log->increment('subject_id'),
            fn () => $log->delete(),
            fn () => $log->deleteQuietly(),
            fn () => $log->forceDelete(),
            fn () => AuditLog::destroy($log->id),
            fn () => AuditLog::truncate(),
            fn () => AuditLog::query()->update(['description' => 'x']),
            fn () => AuditLog::query()->where('id', $log->id)->delete(),
            fn () => AuditLog::query()->upsert([['id' => $log->id]], ['id']),
            fn () => $this->company->hasMany(AuditLog::class)->delete(),
        ];

        foreach ($attempts as $number => $attempt) {
            $this->assertTrue($this->isRefused($attempt), "Attempt {$number} went through.");
        }

        $this->assertSame('Kept.', AuditLog::query()->findOrFail($log->id)->description);

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'audit-logs')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }
    }

    public function test_the_name_stays_when_the_user_is_deleted(): void
    {
        $colleague = User::factory()->create(['name' => 'Carla Santos', 'company_id' => $this->company->id]);
        Audit::record(AuditModule::Company, AuditAction::Changed, 'Kept.', user: $colleague);
        $colleague->delete();

        $this->assertSame([null, 'Carla Santos'], [$this->latest()->user_id, $this->latest()->user_name]);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function total(array $query): int
    {
        return $this->get(route('audit-logs.index', $query))->assertOk()->inertiaProps('logs.total');
    }

    private function isRefused(Closure $attempt): bool
    {
        try {
            $attempt();
        } catch (LogicException) {
            return true;
        }

        return false;
    }
}
