<?php

namespace Tests\Feature\Portal;

use App\Enums\AdjustmentKind;
use App\Enums\LoanType;
use App\Enums\PayItemKind;
use App\Enums\TaxTreatment;
use App\Http\Middleware\EnsurePortalEmployee;
use App\Models\BankReceipt;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollLoan;
use App\Models\PayrollPayItem;
use App\Models\PayrollRun;
use App\Models\Position;
use App\Models\SalaryGrade;
use App\Models\User;
use App\Models\WorkShift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * Tries every route of the app as an employee, with records of their own
 * company. Routes added later are covered without changing this test.
 */
class PortalAccessMatrixTest extends PortalTestCase
{
    /** Everything outside the portal that an employee may use. */
    private const array SHARED = [
        'appearance.edit', 'logout', 'security.edit', 'user-password.update',
        'password.confirm', 'password.confirm.store', 'password.confirmation',
        'passkey.confirm', 'passkey.confirm-options', 'passkey.destroy', 'passkey.registration-options', 'passkey.store',
        'two-factor.confirm', 'two-factor.disable', 'two-factor.enable', 'two-factor.qr-code', 'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes', 'two-factor.secret-key',
    ];

    /** Pages that send an employee to their own version. */
    private const array MOVED = ['dashboard' => 'portal.dashboard', 'profile.edit' => 'portal.profile.edit'];

    private Employee $ana;

    private Employee $ben;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->employee(['first_name' => 'Ana', 'date_hired' => '2024-01-08', 'employment_status' => 'regular']);
        $this->ben = $this->employee(['first_name' => 'Ben', 'date_hired' => '2024-01-08', 'employment_status' => 'regular']);
        $this->login = $this->login($this->ana);
    }

    public function test_an_employee_reaches_no_owner_route(): void
    {
        // Too many tries would otherwise be the answer, instead of the role.
        $this->withoutMiddleware(ThrottleRequests::class);
        $parameters = $this->parameters();
        $tried = 0;
        $reachable = [];

        foreach ($this->routesWithLogin() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'portal.')) {
                continue;
            }

            if (in_array($name, self::SHARED, true)) {
                $reachable[] = $name;

                continue;
            }

            $missing = array_diff($route->parameterNames(), array_keys($parameters));
            $this->assertSame([], $missing, "Add a record for the parameters of {$name} to this test.");

            $url = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $match) => (string) $parameters[$match[1]], $route->uri());

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                foreach ([[], ['Accept' => 'application/json'], ['X-Inertia' => 'true']] as $headers) {
                    $response = $this->signIn($this->login)->withHeaders($headers)->call($method, $url);
                    $this->flushHeaders();

                    if (isset(self::MOVED[$name]) && $method === 'GET') {
                        $response->assertRedirect(route(self::MOVED[$name]));
                    } else {
                        $this->assertSame(404, $response->getStatusCode(), "{$method} {$url} ({$name}) answered {$response->getStatusCode()}");
                    }
                }

                $tried++;
            }
        }

        // The loop really ran, and nothing was opened up by accident.
        $this->assertGreaterThan(80, $tried);
        $this->assertEqualsCanonicalizing(self::SHARED, $reachable);
        $this->assertSame('active', $this->ben->refresh()->status->value);
        $this->assertDatabaseHas('users', ['id' => $this->user->id]);
    }

    /**
     * The records in the test above exist, so the 404 comes from the role.
     */
    public function test_the_owner_opens_the_same_addresses(): void
    {
        $parameters = $this->parameters();

        foreach (['employees.show', 'employees.edit', 'employees.numbers', 'attendance.reports.show', 'leave.balances.show', 'leave.requests.show', 'payroll.runs.show', 'payroll.loans.show'] as $name) {
            $route = Router::getRoutes()->getByName($name);
            $this->assertNotNull($route);
            $response = $this->actingAs($this->user)->get(route($name, $parameters[$route->parameterNames()[0]]))->assertOk();

            // Set for employees only: it switches the page to the portal layout.
            if ($name !== 'employees.numbers') {
                $response->assertInertia(fn ($page) => $page->where('portalUser', null));
            }
        }
    }

    public function test_every_portal_page_is_for_employees_only(): void
    {
        $leave = $this->filed($this->ana, $this->type(), '2026-06-10');

        foreach ($this->routesWithLogin() as $route) {
            if (! str_starts_with((string) $route->getName(), 'portal.')) {
                continue;
            }

            $this->assertContains(EnsurePortalEmployee::class, $route->gatherMiddleware());

            $url = '/'.str_replace(['{leave}', '{payslip}'], [(string) $leave->id, '1'], $route->uri());
            $method = $route->methods()[0];
            $this->actingAs($this->user)->call($method, $url)->assertForbidden();
            $this->app['auth']->forgetGuards();
            $this->call($method, $url)->assertRedirect(route('login'));
        }
    }

    public function test_pages_share_nothing_about_the_company_or_other_people(): void
    {
        $this->filed($this->ben, $this->type(), '2026-06-10');
        $this->ana->forceFill(['basic_pay' => '43210.55', 'tin' => '123456789', 'bank_account_number' => '998877665544'])->save();
        $this->ben->forceFill(['last_name' => 'Bautista-Unique'])->save();
        $this->company->forceFill(['tin' => '555444333'])->save();

        foreach (['portal.dashboard', 'portal.attendance', 'portal.leave.index', 'portal.leave.create', 'portal.profile.edit', 'appearance.edit'] as $name) {
            $response = $this->signIn($this->login)->get(route($name))->assertOk();
            $response->assertInertia(fn ($page) => $page
                ->where('pendingLeave', 0)->where('trial', null)
                ->where('company', ['name' => $this->company->name])
                ->where('portalUser.name', $this->ana->fullName())
                ->missing('auth.user.company')->missing('auth.user.employee')
                ->missing('auth.user.role')->missing('auth.user.employee_id'));

            foreach (['43210.55', '43,210.55', '123456789', '998877665544', 'Bautista-Unique', '555444333'] as $secret) {
                $response->assertDontSee($secret);
            }
        }
    }

    public function test_an_employee_cannot_own_a_company_even_when_set_as_its_owner(): void
    {
        $this->company->forceFill(['owner_id' => $this->login->id])->save();

        $this->assertFalse($this->company->isOwnedBy($this->login));
        $this->signIn($this->login)->get(route('employees.index'))->assertNotFound();
    }

    /**
     * @return array<string, int|string>
     */
    private function parameters(): array
    {
        $company = ['company_id' => $this->company->id];
        $type = $this->type('Sick Leave');
        $this->actingAs($this->user);

        return [
            'employee' => $this->ben->id,
            'leaveRequest' => $this->filed($this->ben, $type, '2026-06-15')->id,
            'leave_type' => $type->id,
            'department' => Department::factory()->create($company)->id,
            'position' => Position::factory()->create($company)->id,
            'holiday' => Holiday::factory()->create($company)->id,
            'salary_grade' => SalaryGrade::factory()->create($company)->id,
            'work_shift' => WorkShift::factory()->create($company)->id,
            'report' => 'employees',
            'punch' => 1,
            ...$this->payroll(),
            ...$this->bankRecord(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function bankRecord(): array
    {
        $company = ['company_id' => $this->company->id, 'account_label' => 'BDO Savings'];
        $statement = (new BankStatement)->forceFill([...$company, 'original_filename' => 'soa.csv', 'uploaded_by_name' => 'Owner']);
        $statement->save();
        $line = (new BankTransaction)->forceFill([
            ...$company, 'bank_statement_id' => $statement->id, 'transaction_date' => '2026-05-04', 'credit' => '1500.00', 'raw' => [],
        ]);
        $line->save();

        $receipt = (new BankReceipt)->forceFill([
            'company_id' => $this->company->id, 'bank_transaction_id' => $line->id, 'path' => 'bank-receipts/x.png',
            'file_hash' => str_repeat('a', 64), 'mime_type' => 'image/png', 'size' => 1, 'uploaded_by_name' => 'Owner',
        ]);
        $receipt->save();

        return ['bankStatement' => $statement->id, 'bankTransaction' => $line->id, 'bankReceipt' => $receipt->id];
    }

    /**
     * @return array<string, int>
     */
    private function payroll(): array
    {
        $company = ['company_id' => $this->company->id];
        $ben = [...$company, 'employee_id' => $this->ben->id];
        $save = function (Model $model, array $values): int {
            $model->forceFill($values)->save();

            return (int) $model->getKey();
        };

        $run = $save(new PayrollRun, [
            ...$company, 'type' => 'regular', 'frequency' => 'semi_monthly', 'status' => 'approved',
            'period_start' => '2026-05-01', 'period_end' => '2026-05-15', 'payday' => '2026-05-15',
            'contribution_month' => '2026-05', 'contribution_timing' => 'split',
        ]);

        return [
            'payrollRun' => $run,
            'payrollItem' => $save(new PayrollItem, [
                ...$ben, 'payroll_run_id' => $run, 'employee_number' => $this->ben->employee_number,
                'employee_name' => 'Ben', 'list_name' => 'Ben', 'salary_type' => 'monthly',
                'monthly_rate' => 20000, 'daily_rate' => 900, 'hourly_rate' => 112, 'work_days_per_year' => 261,
            ]),
            'payrollAdjustment' => $save(new PayrollAdjustment, [
                ...$ben, 'payroll_run_id' => $run, 'kind' => AdjustmentKind::cases()[0]->value, 'label' => 'Bonus', 'amount' => 100,
            ]),
            'payrollLoan' => $save(new PayrollLoan, [
                ...$ben, 'type' => LoanType::cases()[0]->value, 'amount' => 1000, 'amortization' => 100, 'balance' => 1000, 'starts_on' => '2026-05-01',
            ]),
            'payrollPayItem' => $save(new PayrollPayItem, [
                ...$ben, 'kind' => PayItemKind::cases()[0]->value, 'label' => 'Rice', 'amount' => 100,
                'tax_treatment' => TaxTreatment::cases()[0]->value, 'is_recurring' => true, 'starts_on' => '2026-05-01',
            ]),
        ];
    }

    /**
     * @return list<Route>
     */
    private function routesWithLogin(): array
    {
        return array_values(array_filter(
            iterator_to_array(Router::getRoutes()->getIterator()),
            fn (Route $route) => array_filter(
                $route->gatherMiddleware(),
                fn ($middleware) => is_string($middleware) && (bool) preg_match('/^auth(:|$)|EnsureCompanyOwner|EnsurePortalEmployee/', $middleware),
            ) !== [],
        ));
    }
}
