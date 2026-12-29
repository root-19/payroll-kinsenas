<?php

namespace Tests\Feature\Portal;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\PayrollSchedule;
use App\Models\User;
use App\Support\Leave\LeaveDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class PortalPagesTest extends PortalTestCase
{
    private Employee $ana;

    private Employee $ben;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $regular = ['date_hired' => '2024-01-08', 'employment_status' => 'regular', 'status' => 'active'];
        $this->ana = $this->employee(['first_name' => 'Ana', 'phone' => '09170000001', ...$regular]);
        $this->ben = $this->employee(['first_name' => 'Ben', ...$regular]);
        $this->login = $this->login($this->ana);
        $this->signIn($this->login);
    }

    public function test_the_dashboard_shows_only_real_data(): void
    {
        $this->get(route('portal.dashboard'))->assertOk()->assertInertia(fn ($page) => $page->component('portal/dashboard')
            ->where('firstName', 'Ana')->where('nextPayday', null)->where('attendance.totals', null)
            ->where('balances', [])->where('holidays', []));

        PayrollSchedule::factory()->create(['company_id' => $this->company->id]);
        Holiday::factory()->create(['company_id' => $this->company->id, 'name' => 'Independence Day', 'date' => '2026-06-12']);
        Holiday::factory()->create(['company_id' => $this->company->id, 'name' => 'Past Day', 'date' => '2026-05-01']);
        Holiday::factory()->create(['company_id' => $this->otherCompany->id, 'name' => 'Not Ours', 'date' => '2026-06-20']);
        $type = $this->type();
        $this->balance($this->ana, $type, 7);
        $this->balance($this->ben, $type, 3);

        $this->signIn($this->login)->get(route('portal.dashboard'))->assertInertia(fn ($page) => $page
            ->has('nextPayday.payday')
            ->has('holidays', 1)->where('holidays.0.name', 'Independence Day')
            ->has('balances', 1)->where('balances.0.available', 7));
    }

    public function test_attendance_shows_own_days_without_remarks(): void
    {
        foreach ([[$this->ana, '08:03'], [$this->ben, '09:59']] as [$employee, $in]) {
            (new AttendanceRecord)->forceFill([
                'company_id' => $this->company->id, 'employee_id' => $employee->id, 'work_date' => '2026-06-01', 'status' => 'present',
                'time_in' => $in, 'time_out' => '17:00', 'worked_minutes' => 400, 'remarks' => 'Private note',
            ])->save();
        }

        $this->get(route('portal.attendance', ['employee' => $this->ben->id, 'from' => '2020-01-01']))->assertOk()
            ->assertDontSee('Private note')->assertDontSee('09:59')
            ->assertInertia(fn ($page) => $page->component('portal/attendance')->where('totals.days_present', 1)
                ->where('period.start', '2026-06-01'));
    }

    public function test_filing_leave_reaches_the_owner_marked_as_filed_by_the_employee(): void
    {
        $type = $this->type();
        $this->balance($this->ana, $type);
        $input = ['leave_type_id' => $type->id, 'start_date' => '2026-06-05', 'end_date' => '2026-06-08'];

        $this->getJson(route('portal.leave.preview', $input))->assertOk()->assertJsonPath('balances.0.available', 5);
        $this->post(route('portal.leave.store'), [
            ...$input, 'reason' => 'Family trip', 'employee_id' => $this->ben->id, 'status' => 'approved',
            'attachment' => $this->photo('note.png'),
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::query()->sole();
        $this->assertSame([$this->ana->id, $this->login->id, 'pending'], [$leave->employee_id, $leave->filed_by, $leave->status->value]);
        Storage::disk('local')->assertExists((string) $leave->attachment_path);
        $this->get(route('portal.leave.show', $leave))->assertOk()
            ->assertInertia(fn ($page) => $page->where('request.reason', 'Family trip')->where('request.can_cancel', true));
        $this->get(route('portal.leave.attachment', $leave))->assertOk()->assertDownload('note.png');

        $this->actingAs($this->user);
        $this->get(route('leave.requests.index'))->assertInertia(fn ($page) => $page->has('requests.data', 1)
            ->where('requests.data.0.filed_by_employee', true)->where('pendingLeave', 1));
        $this->filed($this->ben, $type, '2026-06-22');
        $this->get(route('leave.requests.show', LeaveRequest::query()->latest('id')->firstOrFail()))
            ->assertInertia(fn ($page) => $page->where('request.filed_by_employee', false));
    }

    public function test_checking_many_dates_does_not_block_filing(): void
    {
        $input = ['leave_type_id' => $this->type()->id, 'start_date' => '2026-06-05', 'end_date' => '2026-06-05'];

        foreach (range(1, 25) as $try) {
            $this->getJson(route('portal.leave.preview', $input))->assertOk();
        }

        $this->post(route('portal.leave.store'), $input)->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_leave_rules_and_files_are_checked(): void
    {
        $type = $this->type();
        $inactive = $this->type('Old Leave', ['is_active' => false]);
        $foreign = $this->type('Foreign Leave', ['company_id' => $this->otherCompany->id]);
        $dates = ['start_date' => '2026-06-05', 'end_date' => '2026-06-05'];

        foreach ([$inactive, $foreign] as $wrong) {
            $this->post(route('portal.leave.store'), ['leave_type_id' => $wrong->id, ...$dates])->assertSessionHasErrors('leave_type_id');
        }

        $this->post(route('portal.leave.store'), ['leave_type_id' => $type->id, ...$dates, 'attachment' => UploadedFile::fake()->create('run.exe', 5)])
            ->assertSessionHasErrors('attachment');
        $this->post(route('portal.leave.store'), ['leave_type_id' => $type->id, 'start_date' => '2023-01-02', 'end_date' => '2023-01-02', 'attachment' => $this->photo('a.png')])
            ->assertSessionHasErrors('start_date');

        // Nothing is left behind by a request that was refused.
        $this->assertSame([], Storage::disk('local')->allFiles('leave-attachments'));
        $this->assertDatabaseCount('leave_requests', 0);
    }

    public function test_only_own_pending_leave_can_be_cancelled(): void
    {
        $type = $this->type();
        $this->balance($this->ana, $type);
        $this->actingAs($this->user);
        $bens = $this->filed($this->ben, $type, '2026-06-05');
        $pending = $this->filed($this->ana, $type, '2026-06-10');
        $approved = $this->approved($this->ana, $type, '2026-06-16');
        $this->signIn($this->login);

        foreach (['show', 'attachment'] as $page) {
            $this->get(route("portal.leave.{$page}", $bens->id))->assertNotFound();
        }

        $this->post(route('portal.leave.cancel', $bens->id))->assertNotFound();
        $this->post(route('portal.leave.cancel', $approved->id))->assertSessionHasErrors('status');
        $this->post(route('portal.leave.cancel', $pending->id))->assertSessionHasNoErrors();

        $this->assertSame('pending', $bens->refresh()->status->value);
        $this->assertSame('approved', $approved->refresh()->status->value);
        $this->assertSame('cancelled', $pending->refresh()->status->value);
        $this->get(route('portal.leave.index'))->assertInertia(fn ($page) => $page->has('requests.data', 2));
    }

    public function test_the_reason_for_declining_is_shown(): void
    {
        $type = $this->type();
        $this->actingAs($this->user);
        $leave = $this->filed($this->ana, $type, '2026-06-10');
        LeaveDesk::decline($leave, $this->user, 'We are short that week.');

        $this->signIn($this->login)->get(route('portal.leave.show', $leave))
            ->assertInertia(fn ($page) => $page->where('request.decision_note', 'We are short that week.')->where('request.can_cancel', false));
    }

    public function test_only_contact_details_and_the_photo_can_be_changed(): void
    {
        $before = $this->ana->refresh()->getAttributes();
        $contact = [
            'phone' => '09171234567', 'email' => 'home@example.com', 'address' => '1 Mabini St', 'city' => 'Lucena',
            'province' => 'Quezon', 'zip_code' => '4301',
        ];

        $this->post(route('portal.profile.update'), [
            ...$contact, 'photo' => $this->photo('me.png'),
            'first_name' => 'Changed', 'last_name' => 'Changed', 'employee_number' => 'X-1', 'basic_pay' => '999999', 'salary_type' => 'daily',
            'status' => 'resigned', 'employment_status' => 'probationary', 'date_hired' => '2000-01-01', 'end_date' => '2026-01-01',
            'department_id' => null, 'position_id' => null, 'tin' => '000000000', 'sss_number' => '0000000000', 'bank_name' => 'Other',
            'bank_account_number' => '000000000', 'company_id' => $this->otherCompany->id, 'photo_path' => 'other.png',
        ])->assertSessionHasNoErrors();

        $after = $this->ana->refresh()->getAttributes();
        $changed = array_keys(array_diff_assoc($after, $before));
        $this->assertEqualsCanonicalizing([...array_keys($contact), 'photo_path'], array_values(array_diff($changed, ['updated_at'])));
        $this->assertSame('ana@example.com', $this->login->refresh()->email);
        $this->get(route('portal.photo'))->assertOk();

        $photo = (string) $this->ana->photo_path;
        $this->post(route('portal.profile.update'), [...$contact, 'remove_photo' => true])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($photo);
        $this->get(route('portal.photo'))->assertNotFound();
    }

    public function test_wrong_contact_details_are_refused(): void
    {
        $this->post(route('portal.profile.update'), ['phone' => 'abc', 'email' => 'no', 'zip_code' => '12', 'photo' => UploadedFile::fake()->create('a.pdf', 5)])
            ->assertSessionHasErrors(['phone', 'email', 'zip_code', 'photo']);
    }

    public function test_government_and_bank_numbers_are_masked(): void
    {
        $this->ana->forceFill(['tin' => '123456789', 'bank_account_number' => '998877665544'])->save();

        $this->get(route('portal.profile.edit'))->assertDontSee('123456789')->assertDontSee('998877665544')
            ->assertInertia(fn ($page) => $page->where('employee.numbers.tin', '•••• 6789')->missing('employee.basic_pay')->missing('employee.salary_type'));
    }

    public function test_the_sign_in_email_needs_the_password_and_stays_apart_from_the_contact_email(): void
    {
        $contact = $this->ana->refresh()->email;
        $change = fn (string $email, string $password) => $this->put(route('portal.profile.email'), ['login_email' => $email, 'current_password' => $password]);

        // With a wrong password the answer is the same for free and taken emails.
        $change($this->user->email, 'wrong')->assertSessionHasErrors('current_password')->assertSessionDoesntHaveErrors('login_email');
        $change($this->user->email, 'password')->assertSessionHasErrors('login_email');
        $change('New.Ana@Example.com', 'password')->assertSessionHasNoErrors();

        $this->assertSame('new.ana@example.com', $this->login->refresh()->email);
        $this->assertSame($contact, $this->ana->refresh()->email);
    }

    public function test_an_employee_changes_their_own_password(): void
    {
        $this->put(route('user-password.update'), [
            'current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();
        $this->app['auth']->guard('web')->logout();
        $this->post(route('login.store'), ['email' => 'ana@example.com', 'password' => 'new-password'])->assertRedirect(route('dashboard'));
    }
}
