<?php

namespace Tests\Feature\Reports;

use App\Support\Attendance\AttendanceReport;
use App\Support\Reports\ReportTable;
use Tests\Feature\Attendance\AttendanceTestCase;

class AttendancePdfTest extends AttendanceTestCase
{
    public function test_the_pdf_uses_the_figures_of_the_report(): void
    {
        $ana = $this->onShift(['last_name' => 'Peña']);
        $this->record(self::MONDAY, [$ana->id => $this->present('08:30', '17:00')])->assertSessionHasNoErrors();

        $report = AttendanceReport::for($this->company, self::MONDAY, '2026-12-18');

        foreach ([true, false] as $daily) {
            $table = $report->table($this->company->employees()->get()->toBase(), $daily);
            $this->assertNotEmpty($table->rows);
            $late = $table->column('late');
            $this->assertNotNull($late);
            $this->assertSame('0:30', ReportTable::text($late, $table->totals()['late']));
        }

        foreach ([0, 1] as $daily) {
            $response = $this->get(route('attendance.reports.export', ['from' => self::MONDAY, 'to' => '2026-12-18', 'format' => 'pdf', 'daily' => $daily]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) file_get_contents($response->getFile()->getPathname()));
        }
    }
}
