<?php

namespace Tests\Feature\Attendance;

use App\Enums\HolidayType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\PayrollSchedule;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class AttendanceReportTest extends AttendanceTestCase
{
    private const array WEEK = ['from' => '2026-12-07', 'to' => '2026-12-13'];

    public function test_it_starts_with_the_current_cutoff(): void
    {
        $this->get(route('attendance.reports.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('attendance/reports', false)->where('period.start', '2026-12-01')->where('period.end', '2026-12-31')->has('cutoffs', 0));

        PayrollSchedule::factory()->create(['company_id' => $this->company->id]);
        $this->actingAs($this->user->fresh() ?? $this->user);

        $page = $this->get(route('attendance.reports.index'))->assertOk();
        $this->assertSame($page->inertiaProps('cutoffs.0'), ['start' => $page->inertiaProps('period.start'), 'end' => $page->inertiaProps('period.end')]);
        $this->assertTrue($page->inertiaProps('period.start') <= '2026-12-18' && $page->inertiaProps('period.end') >= '2026-12-18');
    }

    public function test_totals_add_up_the_week(): void
    {
        $employee = $this->week();

        $totals = $this->get(route('attendance.reports.index', self::WEEK))->assertOk()->inertiaProps('employees.data.0.totals');

        $this->assertSame([
            'days_present' => 4, 'days_absent' => 1, 'days_on_leave' => 0, 'half_days_on_leave' => 0, 'times_late' => 1,
            'late' => 30, 'undertime' => 60, 'worked' => 450 + 480 + 420 + 240, 'overtime' => 120, 'overtime_pending' => 0,
            'rest_day' => 240, 'regular_holiday' => 480, 'special_day' => 0, 'regular_holiday_rest_day' => 0,
            'special_day_rest_day' => 0, 'days_missing' => 1, 'days_incomplete' => 0,
        ], $totals);

        $this->get(route('attendance.reports.show', [$employee, ...self::WEEK]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('attendance/employee', false)->where('totals', $totals)->has('days', 6)
            ->where('days.4.date', '2026-12-11')->where('days.4.record', null));
    }

    public function test_pending_and_declined_overtime_is_not_counted(): void
    {
        $employee = $this->onShift();
        $this->record(self::MONDAY, [$employee->id => $this->present('08:00', '19:00')]);
        $overtime = fn () => $this->get(route('attendance.reports.index'))->inertiaProps('employees.data.0.totals');

        $this->assertSame([0, 120], [$overtime()['overtime'], $overtime()['overtime_pending']]);
        $this->patch(route('attendance.overtime.update'), ['decision' => 'declined', 'ids' => [$this->recordOf($employee)->id]]);
        $this->assertSame([0, 0], [$overtime()['overtime'], $overtime()['overtime_pending']]);
    }

    public function test_bad_periods_fall_back_with_a_reason(): void
    {
        foreach ([['from' => '2026-12-05', 'to' => '2026-12-01'], ['from' => '2026-01-01', 'to' => '2026-12-01'], ['from' => 'x', 'to' => 'y'], ['from' => '2026-12-01']] as $period) {
            $this->get(route('attendance.reports.index', $period))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('period.start', '2026-12-01')->whereNot('period.error', null));
        }
    }

    public function test_filters_and_other_companies(): void
    {
        $theirs = Employee::factory()->create(['company_id' => $this->otherCompany->id]);
        $this->get(route('attendance.reports.show', $theirs))->assertNotFound();
        [$department] = $this->job();
        $this->employee(['department_id' => $department->id, 'last_name' => 'Reyes']);
        $this->employee(['last_name' => 'Santos']);

        $this->get(route('attendance.reports.index', ['department' => $department->id]))->assertInertia(fn (Assert $page) => $page->has('employees.data', 1));
        $this->get(route('attendance.reports.index', ['search' => 'santos']))->assertInertia(fn (Assert $page) => $page->has('employees.data', 1));
        $this->get(route('attendance.reports.index'))->assertInertia(fn (Assert $page) => $page->has('employees.data', 2));
    }

    public function test_exports_have_the_same_totals_and_no_formulas(): void
    {
        $employee = $this->week(['last_name' => '=HYPERLINK("x")', 'first_name' => 'Ana', 'employee_number' => '+123', 'sss_number' => '3412345678']);

        [$headings, $row] = $this->download(['format' => 'xlsx', ...self::WEEK]);
        $total = array_combine($headings, $row);
        $this->assertSame([4, 1, 30, 120, 480, 240, 1], [
            $total['Days Present'], $total['Days Absent'], $total['Late (min)'], $total['Approved Overtime (min)'],
            $total['Regular Holiday (min)'], $total['Rest Day (min)'], $total['Workdays Not Recorded'],
        ]);
        $this->assertStringStartsWith('=HYPERLINK', $total['Name']);

        [, $csv] = $this->download(['format' => 'csv', ...self::WEEK]);
        $this->assertSame("'+123", $csv[0]);
        $this->assertStringStartsWith("'=HYPERLINK", $csv[1]);

        $daily = $this->download(['format' => 'csv', 'daily' => '1', ...self::WEEK]);
        $this->assertCount(7, $daily);
        $this->assertStringNotContainsString('3412345678', (string) json_encode($daily));
        $this->assertSame('Not recorded', array_combine($daily[0], $daily[5])['Status']);
        $this->assertSame('08:30', array_combine($daily[0], $daily[1])['Time In']);
        $this->assertNotNull($employee);
    }

    /**
     * Monday late, Tuesday a holiday, Wednesday undertime with overtime
     * elsewhere, Thursday absent, Friday not recorded, Sunday worked.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function week(array $attributes = []): Employee
    {
        $employee = $this->onShift($attributes);
        Holiday::factory()->create(['company_id' => $this->company->id, 'date' => '2026-12-08', 'type' => HolidayType::Regular]);

        foreach ([
            '2026-12-07' => $this->present('08:30', '17:00'),
            '2026-12-08' => $this->present('08:00', '19:00'),
            '2026-12-09' => $this->present('08:00', '16:00'),
            '2026-12-10' => ['status' => 'absent'],
            '2026-12-13' => $this->present('08:00', '12:00'),
        ] as $date => $row) {
            $this->record($date, [$employee->id => $row])->assertSessionHasNoErrors();
        }

        $this->patch(route('attendance.overtime.update'), ['decision' => 'approved', 'ids' => [$this->recordOf($employee, '2026-12-08')->id]]);

        return $employee;
    }

    /**
     * @param  array<string, string>  $query
     * @return list<list<mixed>>
     */
    private function download(array $query): array
    {
        $response = $this->get(route('attendance.reports.export', $query))->assertOk()
            ->assertDownload("attendance-{$query['from']}-to-{$query['to']}.{$query['format']}");
        $reader = $query['format'] === 'csv' ? new CsvReader : new XlsxReader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }

        $reader->close();

        return $rows;
    }
}
