<?php

namespace Tests\Feature\Leave;

use App\Enums\LeaveStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Support\Leave\LeaveDays;
use App\Support\Leave\LeaveDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

class LeaveRequestTest extends LeaveTestCase
{
    private Employee $ana;

    private LeaveType $vacation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ana = $this->employee(['first_name' => 'Ana', 'last_name' => 'Reyes']);
        $this->vacation = $this->type();
    }

    public function test_filing_approving_and_cancelling_move_the_balance(): void
    {
        $this->balance($this->ana, $this->vacation, 5);
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08', '2026-06-09', ['reason' => 'Trip']);

        $this->assertSame(LeaveStatus::Pending, $request->status);
        $this->assertSame($this->user->id, $request->filed_by);
        $this->assertSame([2.0, 0.0, 3.0], $this->figures());

        $this->post(route('leave.requests.approve', $request))->assertSessionHasNoErrors();
        $this->assertSame([0.0, 2.0, 3.0], $this->figures());
        $this->assertSame($this->user->id, $request->refresh()->decided_by);
        $this->assertNotNull($request->decided_at);
        $this->assertFalse($request->is_over_balance);

        $this->post(route('leave.requests.cancel', $request), ['note' => 'Plans changed'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 5.0], $this->figures());
        $this->assertSame('Plans changed', $request->refresh()->decision_note);
    }

    public function test_a_decision_is_made_once(): void
    {
        $this->balance($this->ana, $this->vacation, 5);
        $request = $this->approved($this->ana, $this->vacation, '2026-06-08');

        $this->post(route('leave.requests.approve', $request))->assertSessionHasErrors('status');
        $this->post(route('leave.requests.decline', $request), ['note' => 'No'])->assertSessionHasErrors('status');

        $this->post(route('leave.requests.cancel', $request))->assertSessionHasNoErrors();
        $this->post(route('leave.requests.cancel', $request))->assertSessionHasErrors('status');
        $this->post(route('leave.requests.approve', $request))->assertSessionHasErrors('status');
    }

    public function test_a_stale_copy_cannot_be_approved_twice(): void
    {
        $this->balance($this->ana, $this->vacation, 5);
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08');
        $stale = LeaveRequest::query()->findOrFail($request->id);

        LeaveDesk::approve($request, $this->user);

        $this->assertSame(LeaveStatus::Pending, $stale->status);
        $this->expectException(ValidationException::class);
        LeaveDesk::approve($stale, $this->user);
    }

    public function test_cancelling_can_be_limited_to_pending_requests(): void
    {
        $this->balance($this->ana, $this->vacation, 5);
        $pending = $this->filed($this->ana, $this->vacation, '2026-06-08');
        $approved = $this->filed($this->ana, $this->vacation, '2026-06-09');
        // Read before the approval, as in a race with the owner.
        $stale = LeaveRequest::query()->findOrFail($approved->id);
        LeaveDesk::approve($approved, $this->user);

        $this->assertSame(LeaveStatus::Cancelled, LeaveDesk::cancel($pending, $this->user, null, onlyPending: true)->status);
        $this->expectException(ValidationException::class);
        LeaveDesk::cancel($stale, $this->user, null, onlyPending: true);
    }

    public function test_declining_needs_a_reason(): void
    {
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08');

        $this->post(route('leave.requests.decline', $request))->assertSessionHasErrors('note');
        $this->assertSame(LeaveStatus::Pending, $request->refresh()->status);

        $this->post(route('leave.requests.decline', $request), ['note' => 'Busy week'])->assertSessionHasNoErrors();
        $this->assertSame(LeaveStatus::Declined, $request->refresh()->status);
    }

    public function test_going_past_the_balance_needs_confirmation(): void
    {
        $this->balance($this->ana, $this->vacation, 1);
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08', '2026-06-09');

        $this->post(route('leave.requests.approve', $request))->assertSessionHasErrors('past_limit');
        $this->assertSame(LeaveStatus::Pending, $request->refresh()->status);

        $this->post(route('leave.requests.approve', $request), ['past_limit' => true])->assertSessionHasNoErrors();
        $this->assertTrue($request->refresh()->is_over_balance);
        $this->assertSame(-1.0, $this->summary($this->ana, $this->vacation)->available());
    }

    public function test_two_requests_for_the_last_day_cannot_both_pass(): void
    {
        $this->balance($this->ana, $this->vacation, 1);
        $first = $this->filed($this->ana, $this->vacation, '2026-06-08');
        $second = $this->filed($this->ana, $this->vacation, '2026-06-09');

        $this->post(route('leave.requests.approve-many'), ['ids' => [$first->id, $second->id]])
            ->assertInertiaFlash('toast.type', 'warning');

        $this->assertSame(LeaveStatus::Approved, $first->refresh()->status);
        $this->assertSame(LeaveStatus::Pending, $second->refresh()->status);
    }

    public function test_leave_without_pay_has_no_limit(): void
    {
        $type = $this->type('Leave Without Pay', ['balance_basis' => 'none', 'is_paid' => false, 'days_per_year' => 0]);

        $request = $this->approved($this->ana, $type, '2026-06-08', '2026-07-08');

        $this->assertFalse($request->is_paid);
        $this->assertFalse($request->is_over_balance);
    }

    public function test_event_leave_past_its_days_needs_confirmation(): void
    {
        $type = $this->type('Paternity Leave', ['balance_basis' => 'event', 'days_per_year' => 7]);
        $request = $this->filed($this->ana, $type, '2026-06-08', '2026-06-17');

        $this->post(route('leave.requests.approve', $request))->assertSessionHasErrors('past_limit');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('overlaps')]
    public function test_overlapping_requests(string $start, string $end, array $changes, bool $isAllowed): void
    {
        $this->filed($this->ana, $this->vacation, '2026-06-08', '2026-06-10');
        $this->filed($this->ana, $this->vacation, '2026-06-15', changes: ['half_day' => 'morning']);

        $response = $this->post(route('leave.requests.store'), $this->filing($this->ana, $this->vacation, $start, $end, $changes));

        $isAllowed ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('start_date');
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, bool}>
     */
    public static function overlaps(): array
    {
        return [
            'last day' => ['2026-06-10', '2026-06-11', [], false],
            'around' => ['2026-06-05', '2026-06-12', [], false],
            'day after' => ['2026-06-11', '2026-06-11', [], true],
            'same half' => ['2026-06-15', '2026-06-15', ['half_day' => 'morning'], false],
            'other half' => ['2026-06-15', '2026-06-15', ['half_day' => 'afternoon'], true],
            'whole day over a half' => ['2026-06-15', '2026-06-15', [], false],
        ];
    }

    public function test_a_declined_request_frees_its_dates(): void
    {
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08');
        $this->post(route('leave.requests.decline', $request), ['note' => 'No'])->assertSessionHasNoErrors();

        $this->filed($this->ana, $this->vacation, '2026-06-08');
        $this->assertSame(2, LeaveRequest::query()->count());
    }

    public function test_dates_must_fit_the_employment_and_have_work_days(): void
    {
        $this->ana->update(['date_hired' => '2026-06-03', 'end_date' => '2026-06-30']);
        $store = fn (string $start, string $end, array $changes = []) => $this->post(
            route('leave.requests.store'), $this->filing($this->ana, $this->vacation, $start, $end, $changes),
        );

        $store('2026-06-02', '2026-06-03')->assertSessionHasErrors('start_date');
        $store('2026-06-30', '2026-07-01')->assertSessionHasErrors('end_date');
        $store('2026-06-06', '2026-06-07')->assertSessionHasErrors('start_date');
        $store('2026-06-09', '2026-06-08')->assertSessionHasErrors('end_date');
        $store('2026-06-08', '2026-06-09', ['half_day' => 'morning'])->assertSessionHasErrors('half_day');
        $store('2026-02-30', '2026-06-09')->assertSessionHasErrors('start_date');
        $this->assertSame(0, LeaveRequest::query()->count());
    }

    public function test_a_request_over_new_year_charges_each_year(): void
    {
        $this->balance($this->ana, $this->vacation, 5);
        $this->balance($this->ana, $this->vacation, 5, 2027);

        // Wednesday to Monday.
        $this->approved($this->ana, $this->vacation, '2026-12-30', '2027-01-04');

        $this->assertSame(2.0, $this->summary($this->ana, $this->vacation)->used);
        $this->assertSame(2.0, $this->summary($this->ana, $this->vacation, 2027)->used);
    }

    public function test_the_preview_matches_what_is_saved(): void
    {
        $this->balance($this->ana, $this->vacation, 3);
        $filing = $this->filing($this->ana, $this->vacation, '2026-06-05', '2026-06-10');

        $preview = $this->getJson(route('leave.requests.preview', $filing))->assertOk()
            ->assertJsonPath('days', 4)->assertJsonCount(2, 'skipped')->assertJsonCount(1, 'over_limit')
            ->assertJsonPath('balances.0.after', -1)->json();

        $request = $this->filed($this->ana, $this->vacation, '2026-06-05', '2026-06-10');
        $this->assertEquals($preview['days'], (float) $request->days);
        $this->assertCount(4, $request->requestDays);
    }

    public function test_attachments_are_private_to_the_company(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('certificate.pdf', "%PDF-1.4\n%fake\n");
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08', changes: ['attachment' => $file]);

        Storage::disk('local')->assertExists((string) $request->attachment_path);
        $this->get(route('leave.requests.attachment', $request))->assertOk()
            ->assertDownload('certificate.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($this->otherCompany->users()->firstOrFail());
        $this->get(route('leave.requests.attachment', $request))->assertNotFound();

        $this->ana->forceDelete();
        Storage::disk('local')->assertMissing((string) $request->attachment_path);
    }

    public function test_unsafe_attachments_are_refused_and_failed_filings_leave_no_file(): void
    {
        Storage::fake('local');
        $post = fn (UploadedFile $file, string $day = '2026-06-08') => $this->post(
            route('leave.requests.store'), $this->filing($this->ana, $this->vacation, $day, changes: ['attachment' => $file]),
        );

        $post(UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'))->assertSessionHasErrors('attachment');

        // Fake files report the type of their name, so use a real one here.
        $path = (string) tempnam(sys_get_temp_dir(), 'leave');
        file_put_contents($path, '<!DOCTYPE html><html><script>1</script></html>');
        $post(new UploadedFile($path, 'x.pdf', test: true))->assertSessionHasErrors('attachment');
        @unlink($path);

        $post(UploadedFile::fake()->create('x.pdf', 1600, 'application/pdf'))->assertSessionHasErrors('attachment');
        // A Sunday.
        $post(UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n"), '2026-06-07')->assertSessionHasErrors('start_date');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_other_companies_are_out_of_reach(): void
    {
        $request = $this->filed($this->ana, $this->vacation, '2026-06-08');
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);
        $theirType = LeaveType::factory()->create(['company_id' => $this->otherCompany->id]);

        $this->post(route('leave.requests.store'), $this->filing($theirs, $this->vacation, '2026-06-09'))->assertSessionHasErrors('employee_id');
        $this->post(route('leave.requests.store'), $this->filing($this->ana, $theirType, '2026-06-09'))->assertSessionHasErrors('leave_type_id');

        $this->actingAs($this->otherCompany->users()->firstOrFail());
        $this->get(route('leave.requests.show', $request))->assertNotFound();
        $this->post(route('leave.requests.approve', $request))->assertNotFound();
        $this->post(route('leave.requests.approve-many'), ['ids' => [$request->id]]);
        $this->get(route('leave.balances.show', $this->ana))->assertNotFound();
        $this->get(route('leave.requests.index'))->assertInertia(fn (Assert $page) => $page->where('requests.total', 0)->where('pendingLeave', 0));
        $this->get(route('leave.calendar', ['month' => '2026-06']))->assertInertia(fn (Assert $page) => $page->where('days', []));
        $this->assertSame(LeaveStatus::Pending, $request->refresh()->status);
    }

    public function test_the_list_filters_and_puts_pending_first(): void
    {
        $this->balance($this->ana, $this->vacation, 9);
        $ben = $this->employee(['first_name' => 'Ben', 'last_name' => 'Cruz']);
        $this->approved($this->ana, $this->vacation, '2026-07-01');
        $pending = $this->filed($ben, $this->vacation, '2026-06-08');

        $this->get(route('leave.requests.index'))->assertInertia(fn (Assert $page) => $page
            ->component('leave/requests')->where('requests.total', 2)->where('requests.data.0.id', $pending->id)
            ->where('requests.data.0.over_limit', true)->where('pendingLeave', 1));
        $this->get(route('leave.requests.index', ['search' => 'ana reyes']))->assertInertia(fn (Assert $page) => $page->where('requests.total', 1));
        $this->get(route('leave.requests.index', ['status' => 'approved', 'type' => $this->vacation->id]))
            ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1));
        $this->get(route('leave.requests.index', ['status' => 'declined']))->assertInertia(fn (Assert $page) => $page->where('requests.total', 0));
    }

    public function test_the_calendar_leaves_out_reasons(): void
    {
        $this->filed($this->ana, $this->vacation, '2026-06-05', '2026-06-08', ['reason' => 'Surgery']);

        $response = $this->get(route('leave.calendar', ['month' => '2026-06']))->assertInertia(fn (Assert $page) => $page
            ->component('leave/calendar')->has('days', 2)->has('days.2026-06-05', 1)
            ->where('days.2026-06-08.0.is_pending', true)->missing('days.2026-06-06'));

        $this->assertStringNotContainsString('Surgery', (string) $response->getContent());
    }

    public function test_attendance_can_look_up_approved_leave(): void
    {
        $unpaid = $this->type('Leave Without Pay', ['balance_basis' => 'none', 'is_paid' => false]);
        $this->approved($this->ana, $unpaid, '2026-06-05', '2026-06-08');
        $half = $this->filed($this->ana, $unpaid, '2026-06-09', changes: ['half_day' => 'afternoon']);
        $this->filed($this->ana, $unpaid, '2026-06-10');
        $this->post(route('leave.requests.approve', $half));

        $days = LeaveDays::forDates($this->company, [$this->ana->id], '2026-06-06', '2026-06-30')[$this->ana->id];

        $this->assertSame(['2026-06-08', '2026-06-09'], array_keys($days));
        $this->assertFalse($days['2026-06-08'][0]['is_paid']);
        $this->assertNull($days['2026-06-08'][0]['half_day']);
        $this->assertSame('afternoon', $days['2026-06-09'][0]['half_day']);
        $this->assertSame([], LeaveDays::forDates($this->otherCompany, [$this->ana->id], '2026-06-01', '2026-06-30'));
    }

    public function test_saved_attendance_is_noted_and_left_alone(): void
    {
        $this->balance($this->ana, $this->vacation);
        $record = new AttendanceRecord(['company_id' => $this->company->id, 'employee_id' => $this->ana->id, 'work_date' => '2026-06-08']);
        $record->forceFill(['status' => 'absent'])->save();
        $before = $record->refresh()->getRawOriginal();

        $request = $this->approved($this->ana, $this->vacation, '2026-06-08', '2026-06-09');

        $this->get(route('leave.requests.show', $request))->assertInertia(fn (Assert $page) => $page
            ->component('leave/show')->where('attendanceConflicts', ['2026-06-08']));
        $this->assertSame($before, $record->refresh()->getRawOriginal());
    }

    /**
     * @return array{float, float, float} Pending, used and available
     */
    private function figures(): array
    {
        $summary = $this->summary($this->ana, $this->vacation);

        return [$summary->pending, $summary->used, $summary->available()];
    }
}
