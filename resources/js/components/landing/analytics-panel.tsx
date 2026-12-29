import { TableIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import {
    attendanceByWeekday,
    headcountByMonth,
    leaveDaysByType,
    overtimeByDepartment,
    payrollCostByMonth,
} from '@/content/landing/sample-company';
import { formatNumber, formatPesoCompact, formatPesoWhole } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ChartPoint } from './charts';
import { BarList, ColumnChart, DataTable, LineChart } from './charts';

const latest = (data: ChartPoint[]): number => data[data.length - 1].value;
const total = (data: ChartPoint[]): number =>
    data.reduce((sum, { value }) => sum + value, 0);

const costTick = (value: number): string =>
    value === 0
        ? '0'
        : value >= 1_000_000
          ? `${value / 1_000_000}M`
          : `${value / 1_000}K`;

const averageAttendance = Math.round(
    total(attendanceByWeekday) / attendanceByWeekday.length,
);

function ChartCard({
    title,
    figure,
    note,
    children,
    className,
}: {
    title: string;
    figure: string;
    note: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('bg-panel p-6 sm:p-8', className)}>
            <h4 className="text-[15px] font-semibold">{title}</h4>
            <p className="mt-1.5 text-3xl font-medium tracking-[-0.035em]">
                {figure}
            </p>
            <p className="text-sm text-ink-soft">{note}</p>
            <div className="mt-8">{children}</div>
        </div>
    );
}

export function AnalyticsPanel() {
    const [showTables, setShowTables] = useState(false);
    const hours = (value: number) => `${formatNumber(value)} h`;
    const days = (value: number) => `${formatNumber(value)} days`;
    const percent = (value: number) => `${value}%`;

    return (
        <div>
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3 text-sm text-ink-soft">
                <p>Sample company, 2026</p>
                <button
                    type="button"
                    aria-pressed={showTables}
                    onClick={() => setShowTables((current) => !current)}
                    className="inline-flex h-10 items-center gap-2 rounded-full border border-line px-4 font-medium text-ink transition-colors hover:border-ink/40"
                >
                    <TableIcon className="size-4" aria-hidden="true" />
                    {showTables ? 'Show charts' : 'Show as tables'}
                </button>
            </div>
            <div className="grid gap-px overflow-hidden rounded-3xl border border-line bg-line shadow-soft lg:grid-cols-6">
                <ChartCard
                    title="Payroll Cost"
                    figure={formatPesoCompact(latest(payrollCostByMonth))}
                    note="Gross payroll in December"
                    className="lg:col-span-4"
                >
                    {showTables ? (
                        <DataTable
                            title="Payroll cost by month"
                            data={payrollCostByMonth}
                            format={formatPesoWhole}
                            columns={['Month', 'Gross payroll']}
                        />
                    ) : (
                        <ColumnChart
                            title="Payroll cost by month"
                            data={payrollCostByMonth}
                            format={formatPesoWhole}
                            formatTick={costTick}
                            max={1_600_000}
                            ticks={[0, 500_000, 1_000_000, 1_500_000]}
                            className="h-56 2xl:h-72"
                        />
                    )}
                </ChartCard>
                <ChartCard
                    title="Overtime"
                    figure={hours(total(overtimeByDepartment))}
                    note="Approved in December"
                    className="lg:col-span-2"
                >
                    {showTables ? (
                        <DataTable
                            title="Overtime by department"
                            data={overtimeByDepartment}
                            format={hours}
                            columns={['Department', 'Hours']}
                        />
                    ) : (
                        <BarList
                            data={overtimeByDepartment}
                            format={hours}
                            className="lg:space-y-8 2xl:space-y-13"
                        />
                    )}
                </ChartCard>
                <ChartCard
                    title="Attendance"
                    figure={percent(averageAttendance)}
                    note="Average in December"
                    className="lg:col-span-2"
                >
                    {showTables ? (
                        <DataTable
                            title="Attendance rate by weekday"
                            data={attendanceByWeekday}
                            format={percent}
                            columns={['Day', 'Attendance rate']}
                        />
                    ) : (
                        <ColumnChart
                            title="Attendance rate by weekday"
                            data={attendanceByWeekday}
                            format={percent}
                            max={100}
                            ticks={[0, 50, 100]}
                            className="h-40 2xl:h-52"
                        />
                    )}
                </ChartCard>
                <ChartCard
                    title="Employee Growth"
                    figure={formatNumber(latest(headcountByMonth))}
                    note={`Employees, up from ${headcountByMonth[0].value} in January`}
                    className="lg:col-span-2"
                >
                    {showTables ? (
                        <DataTable
                            title="Employees by month"
                            data={headcountByMonth}
                            format={formatNumber}
                            columns={['Month', 'Employees']}
                        />
                    ) : (
                        <LineChart
                            title="Employees by month"
                            data={headcountByMonth}
                            format={formatNumber}
                            max={50}
                            ticks={[0, 25, 50]}
                            className="h-40 2xl:h-52"
                        />
                    )}
                </ChartCard>
                <ChartCard
                    title="Leave Statistics"
                    figure={days(total(leaveDaysByType))}
                    note="Taken in 2026"
                    className="lg:col-span-2"
                >
                    {showTables ? (
                        <DataTable
                            title="Leave days by type"
                            data={leaveDaysByType}
                            format={days}
                            columns={['Type', 'Days taken']}
                        />
                    ) : (
                        <BarList data={leaveDaysByType} format={days} />
                    )}
                </ChartCard>
            </div>
        </div>
    );
}
