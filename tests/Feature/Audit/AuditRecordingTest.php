<?php

namespace Tests\Feature\Audit;

use App\Models\Company;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkShift;
use App\Support\Leave\LeaveSetup;
use App\Support\Leave\LeaveYearEnd;
use App\Support\Portal\PortalAccess;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

class AuditRecordingTest extends AuditTestCase
{
    public function test_sign_in_sign_out_and_failed_sign_in(): void
    {
        $this->post(route('logout'));
        $from = $this->last();
        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'my-wrong-guess-1']);
        $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'my-wrong-guess-2']);
        $this->assertSame(["account sign_in_failed: Wrong password for the account of {$this->user->name}."], $this->entries($from));
        $this->assertSame([null, 'Not signed in', $this->company->id], [$this->latest()->user_id, $this->latest()->user_name, $this->latest()->company_id]);

        $this->post(route('login.store'), ['email' => $this->user->email, 'password' => 'password']);
        $this->assertAuthenticated();
        $entry = $this->latest();
        $this->assertSame(['Signed in.', $this->user->id, $this->user->name, '127.0.0.1'], [$entry->description, $entry->user_id, $entry->user_name, $entry->ip_address]);

        $this->post(route('logout'));
        $this->assertSame('Signed out.', $this->latest()->description);
        $this->assertStringNotContainsString('my-wrong-guess', (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_someone_without_a_company_has_no_log(): void
    {
        $this->post(route('logout'));
        $from = $this->last();
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
        $this->assertSame([], $this->entries($from));

        $this->actingAs($user->refresh())->post(route('company.profile.update'), [
            'name' => 'New Co', 'business_type' => 'retail', 'address' => '1 Rizal St', 'city' => 'Pasig', 'province' => 'Metro Manila',
        ]);
        $this->assertNotNull($user->refresh()->company_id);
        $this->assertSame(['company added: Added the company profile.'], $this->entries($from));
        $this->assertSame($user->refresh()->company_id, $this->latest()->company_id);
    }

    public function test_password_and_account_changes(): void
    {
        $from = $this->last();
        $this->put(route('user-password.update'), [
            'current_password' => 'password', 'password' => 'Brand-new-pass-9', 'password_confirmation' => 'Brand-new-pass-9',
        ])->assertSessionHasNoErrors();
        $this->patch(route('profile.update'), ['name' => 'Bea Cruz', 'email' => 'hidden-address@example.com'])->assertSessionHasNoErrors();
        $changes = $this->latest()->changes;

        // Clearing a set-up that was never confirmed is not a change.
        event(new TwoFactorAuthenticationDisabled($this->user));

        $this->assertSame(['account changed: Changed their password.', 'account changed: Changed their account details.'], $this->entries($from));
        $this->assertSame(['Name', 'Email'], array_column($changes ?? [], 'label'));
        $this->assertStringNotContainsString('hidden-address', (string) json_encode(DB::table('audit_logs')->get()));
        $this->assertStringNotContainsString('Brand-new-pass', (string) json_encode(DB::table('audit_logs')->get()));

        Notification::fake();
        $this->post(route('logout'));
        $this->post(route('password.email'), ['email' => 'hidden-address@example.com']);
        Notification::assertSentTo($this->user->refresh(), ResetPassword::class, function (ResetPassword $notification): bool {
            $this->post(route('password.update'), [
                'token' => $notification->token, 'email' => 'hidden-address@example.com',
                'password' => 'Another-pass-9', 'password_confirmation' => 'Another-pass-9',
            ])->assertSessionHasNoErrors();

            return true;
        });
        $this->assertSame(['Reset their password with an email link.', $this->user->id], [$this->latest()->description, $this->latest()->user_id]);
    }

    public function test_company_setup_with_old_and_new_values(): void
    {
        $from = $this->last();
        $this->post(route('company.departments.store'), ['name' => 'Finance', 'code' => 'FIN', 'is_active' => true])->assertSessionHasNoErrors();
        $department = $this->company->departments()->sole();
        $this->put(route('company.departments.update', $department), ['name' => 'Accounting', 'code' => 'FIN', 'description' => 'private note', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame([
            ['label' => 'Name', 'old' => 'Finance', 'new' => 'Accounting'],
            ['label' => 'Description'],
            ['label' => 'Active', 'old' => 'Yes', 'new' => 'No'],
        ], $this->latest()->changes);
        // Saving without a change adds nothing.
        $this->put(route('company.departments.update', $department), ['name' => 'Accounting', 'code' => 'FIN', 'description' => 'private note', 'is_active' => false]);
        $this->delete(route('company.departments.destroy', $department));

        $this->post(route('company.salary-grades.store'), ['name' => 'Grade 1', 'code' => 'G1', 'min_monthly_pay' => '18111', 'max_monthly_pay' => '29222', 'is_active' => true])->assertSessionHasNoErrors();
        $this->put(route('company.salary-grades.update', $this->company->salaryGrades()->sole()), ['name' => 'Grade 1', 'code' => 'G1', 'min_monthly_pay' => '18333', 'max_monthly_pay' => '29444', 'is_active' => true])->assertSessionHasNoErrors();
        $this->put(route('employees.work-days.update'), ['work_days_per_year' => '313'])->assertSessionHasNoErrors();

        $this->assertSame([
            'company added: Added department Finance.',
            'company changed: Changed department Accounting.',
            'company deleted: Deleted department Accounting.',
            'company added: Added salary grade Grade 1.',
            'company changed: Changed salary grade Grade 1.',
            'company changed: Changed the company profile.',
        ], $this->entries($from));

        $stored = (string) json_encode(DB::table('audit_logs')->get());
        foreach (['private note', '18111', '29222', '18333', '29444'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $stored);
        }
    }

    public function test_presets_get_one_entry_with_the_count(): void
    {
        $from = $this->last();
        $presets = $this->get(route('company.departments.index'))->inertiaProps('presets');
        $rows = array_map(fn (array $preset) => ['key' => $preset['key'], ...$preset['values']], array_slice($presets, 0, 3));
        $this->post(route('company.departments.presets'), ['rows' => $rows])->assertSessionHasNoErrors();
        $this->post(route('company.departments.presets'), ['rows' => $rows])->assertSessionHasNoErrors();

        $this->assertSame(['company added: Added 3 departments from the suggestions.'], $this->entries($from));
    }

    public function test_employee_changes_never_store_private_values(): void
    {
        [$department, $position] = $this->job();
        $from = $this->last();
        $private = [
            'basic_pay' => '43,210.75', 'tin' => '123-456-789-000', 'sss_number' => '34-7654321-0', 'philhealth_number' => '12-345678901-2',
            'pagibig_number' => '1212-3434-5656', 'bank_name' => 'Hidden Bank', 'bank_account_name' => 'Hidden Holder', 'bank_account_number' => '009988776655',
            'phone' => '0917 555 1234', 'email' => 'ana-private@example.com', 'address' => '99 Hidden Street',
        ];
        $this->post(route('employees.store'), $this->form($private))->assertSessionHasNoErrors();
        $employee = $this->company->employees()->sole();
        $changed = ['basic_pay' => '51,234.25', 'tin' => '987-654-321-000', 'bank_account_number' => '112233445566'];
        $this->post(route('employees.update', $employee), $this->form([
            ...$private, ...$changed, 'department_id' => $department->id, 'position_id' => $position->id,
        ]))->assertSessionHasNoErrors();
        $changes = array_column($this->latest()->changes ?? [], null, 'label');
        $this->assertSame(['label' => 'Department', 'old' => null, 'new' => 'Finance'], $changes['Department']);
        foreach (['Basic pay', 'TIN', 'Bank account number'] as $label) {
            $this->assertSame(['label' => $label], $changes[$label]);
        }

        $this->patch(route('employees.status.update', $employee), ['status' => 'on_leave'])->assertSessionHasNoErrors();
        $this->assertSame([['label' => 'Status', 'old' => 'Active', 'new' => 'On leave']], $this->latest()->changes);
        $this->getJson(route('employees.numbers', $employee))->assertOk();
        $this->get(route('employees.export', ['private' => '1', 'status' => 'any']))->assertOk();
        $this->get(route('employees.export', ['format' => 'csv', 'status' => 'any']))->assertOk();
        $this->delete(route('employees.destroy', $employee));

        $this->assertSame([
            'employees added: Added employee Ana Peña.',
            'employees changed: Changed employee Ana Peña.',
            'employees changed: Changed employee Ana Peña.',
            'employees viewed: Viewed the full government and bank numbers of Ana Peña.',
            'employees exported: Exported 1 employee to Excel, including pay and government and bank numbers.',
            'employees exported: Exported 1 employee to CSV.',
            'employees deleted: Deleted employee Ana Peña.',
        ], $this->entries($from));

        $stored = (string) json_encode(DB::table('audit_logs')->get(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach ([...array_values($private), ...array_values($changed)] as $value) {
            foreach (array_unique([$value, preg_replace('/[,\s-]/', '', $value)]) as $form) {
                $this->assertStringNotContainsString((string) $form, $stored);
            }
        }
    }

    public function test_an_import_gets_one_entry(): void
    {
        Storage::fake('local');
        $from = $this->last();
        $csv = "Employee ID,First name,Last name,Date hired,Employment status,Salary type,Basic Salary\n"
            ."E-1,Ana,Reyes,2025-01-06,Regular,Monthly,31234\nE-2,Ben,Cruz,2025-01-06,Regular,Monthly,32345\n";
        $this->post(route('employees.import.store'), ['file' => UploadedFile::fake()->createWithContent('staff.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertSame([], $this->entries($from));
        $this->post(route('employees.import.confirm'));

        $this->assertSame(2, $this->company->employees()->count());
        $this->assertSame(['employees imported: Imported 2 employees from a file.'], $this->entries($from));
    }

    public function test_attendance_shifts_and_overtime(): void
    {
        $shift = WorkShift::factory()->create(['company_id' => $this->company->id, 'name' => 'Day shift', 'starts_at' => '08:00', 'ends_at' => '17:00']);
        $ana = $this->employee(['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Reyes', 'suffix' => null, 'date_hired' => '2025-01-06']);
        $ben = $this->employee(['date_hired' => '2025-01-06']);
        $from = $this->last();

        $assign = fn (array $ids) => $this->post(route('attendance.shifts.store'), [
            'target' => 'selected', 'employee_ids' => $ids, 'work_shift_id' => $shift->id, 'starts_on' => '2026-01-01',
        ])->assertSessionHasNoErrors();
        $assign([$ana->id, $ben->id]);
        $assign([$ana->id]);

        $row = ['status' => 'present', 'time_in' => '08:00', 'time_out' => '19:00'];
        $this->put(route('attendance.daily.update'), ['date' => '2026-05-25', 'rows' => [$ana->id => $row, $ben->id => $row]])->assertSessionHasNoErrors();
        $records = DB::table('attendance_records')->orderBy('id')->pluck('id')->all();
        $this->patch(route('attendance.overtime.update'), ['decision' => 'approved', 'ids' => $records])->assertSessionHasNoErrors();
        $this->patch(route('attendance.overtime.update'), ['decision' => 'declined', 'ids' => [$records[0]]]);
        $this->get(route('attendance.reports.export', ['from' => '2026-05-16', 'to' => '2026-05-31', 'format' => 'csv']))->assertOk();

        $this->assertSame([
            'attendance changed: Assigned Day shift to 2 employees from 1 Jan 2026.',
            'attendance changed: Assigned Day shift to Ana Reyes from 1 Jan 2026.',
            'attendance changed: Saved attendance for 25 May 2026: 2 employees.',
            'attendance approved: Approved 2 overtime entries.',
            'attendance declined: Declined overtime of Ana Reyes on 25 May 2026.',
            'reports exported: Exported attendance for 16 May 2026 to 31 May 2026 to CSV.',
        ], $this->entries($from));
    }

    public function test_leave_decisions_balances_and_year_close(): void
    {
        $ana = $this->employee(['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Reyes', 'suffix' => null, 'date_hired' => '2024-01-08', 'employment_status' => 'regular']);
        $type = $this->type();
        $from = $this->last();

        LeaveSetup::save($this->company, 2026, [['employee_id' => $ana->id, 'leave_type_id' => $type->id, 'days' => 10.0]]);
        $this->post(route('leave.balances.adjust', $ana), ['year' => 2026, 'leave_type_id' => $type->id, 'days' => '-1', 'reason' => 'secret adjustment'])->assertSessionHasNoErrors();
        $one = $this->filed($ana, $type, '2026-06-08', '2026-06-09', ['reason' => 'secret illness']);
        $this->post(route('leave.requests.decline', $one), ['note' => 'secret refusal'])->assertSessionHasNoErrors();
        $two = $this->filed($ana, $type, '2026-06-10');
        $three = $this->filed($ana, $type, '2026-06-11');
        $this->post(route('leave.requests.approve-many'), ['ids' => [$two->id, $three->id]]);
        $this->post(route('leave.requests.cancel', $two), ['note' => 'secret change'])->assertSessionHasNoErrors();
        $this->travelTo('2027-01-04 09:00:00');
        LeaveYearEnd::close($this->company, 2026, LeaveYearEnd::review($this->company, 2026), $this->user);

        $this->assertSame([
            'leave added: Set up 1 leave balance for 2026.',
            'leave changed: Took 1 day from the 2026 leave balance of Ana Reyes.',
            'leave filed: Filed leave for Ana Reyes, Jun 8 to Jun 9, 2026 (2 days).',
            'leave declined: Declined leave for Ana Reyes, Jun 8 to Jun 9, 2026 (2 days).',
            'leave filed: Filed leave for Ana Reyes, Jun 10, 2026 (1 day).',
            'leave filed: Filed leave for Ana Reyes, Jun 11, 2026 (1 day).',
            'leave approved: Approved 2 leave requests.',
            'leave cancelled: Cancelled leave for Ana Reyes, Jun 10, 2026 (1 day).',
            'leave closed: Closed the leave year 2026 with 1 balance.',
        ], $this->entries($from));
        $this->assertStringNotContainsString('secret', (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_an_employee_login_is_named_on_its_own_requests(): void
    {
        $ana = $this->employee(['date_hired' => '2024-01-08', 'employment_status' => 'regular']);
        $type = $this->type();
        $this->balance($ana, $type);
        $link = (string) PortalAccess::invite($ana, $this->user);
        $login = PortalAccess::accept(basename($link), 'ana@example.com', 'password');
        $this->assertNotNull($login);

        $this->actingAs(User::query()->findOrFail($login->id))
            ->post(route('portal.leave.store'), ['leave_type_id' => $type->id, 'start_date' => '2026-06-08', 'end_date' => '2026-06-08'])
            ->assertSessionHasNoErrors();

        $this->assertSame([$login->id, $this->company->id, 'filed'], [$this->latest()->user_id, $this->latest()->company_id, $this->latest()->action->value]);
        $this->assertStringNotContainsString(basename($link), (string) json_encode(DB::table('audit_logs')->get()));
    }

    public function test_a_change_that_is_rolled_back_leaves_no_entry(): void
    {
        $from = $this->last();

        try {
            DB::transaction(function (): void {
                Department::factory()->create(['company_id' => $this->company->id]);
                $this->assertGreaterThan(0, count($this->entries()));

                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException) {
            // Expected.
        }

        $this->assertSame([], $this->entries($from));
        $this->assertSame(0, $this->company->departments()->count());
    }

    public function test_a_change_is_undone_when_its_entry_cannot_be_written(): void
    {
        DB::statement("create trigger refuse_entries before insert on audit_logs begin select raise(abort, 'full'); end");

        try {
            Department::factory()->create(['company_id' => $this->company->id]);
            $this->fail('The entry was written.');
        } catch (QueryException) {
            $this->assertSame(0, $this->company->departments()->count());
        }
    }

    public function test_deleting_a_company_deletes_its_log(): void
    {
        $this->employee();
        $this->assertGreaterThan(0, count($this->entries()));
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertNull(Company::query()->find($this->company->id));
        $this->assertDatabaseMissing('audit_logs', ['company_id' => $this->company->id]);
    }
}
