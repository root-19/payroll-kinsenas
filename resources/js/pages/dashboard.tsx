import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Page } from '@/components/data/page';
import { AttendanceCard } from '@/components/dashboard/attendance-card';
import { CostCard } from '@/components/dashboard/cost-card';
import { EmployeesCard } from '@/components/dashboard/employees-card';
import { HolidayCalendar } from '@/components/dashboard/holiday-calendar';
import { PayrollCard } from '@/components/dashboard/payroll-card';
import { PayslipCard } from '@/components/dashboard/payslip-card';
import { SetupProgress } from '@/components/dashboard/setup-progress';
import type {
    ApprovedPayroll,
    AttendanceToday,
    Cutoff,
    Holiday,
    PayrollEstimate,
    SetupStep,
} from '@/components/dashboard/types';
import { TrialStatus } from '@/components/trial-status';
import { dashboard } from '@/routes';
import type { PayPeriod } from '@/types';

type Props = {
    today: string;
    /** Null for people who may not change the company setup. */
    setup: SetupStep[] | null;
    /** Null for people who may not see pay. */
    payroll: PayrollEstimate | null;
    approved: ApprovedPayroll;
    /** Null until something is recorded today. */
    attendance: AttendanceToday | null;
    nextPayday: PayPeriod | null;
    cutoffs: Cutoff[];
    holidays: Holiday[];
    paydays: string[];
};

export default function Dashboard({
    today,
    setup,
    payroll,
    approved,
    attendance,
    nextPayday,
    cutoffs,
    holidays,
    paydays,
}: Props) {
    const hasCompany = setup === null || setup[0].done;
    const [selectedId, setSelectedId] = useState<number>();
    const selected =
        payroll?.employees.find(({ id }) => id === selectedId) ??
        payroll?.employees[0];

    return (
        <>
            <Head title="Dashboard" />
            <Page
                title="Dashboard"
                description={<TrialStatus />}
                // The gold-mark shades that light mode needs, as in landing.css.
                className="gap-4 font-landing [--k-gold-shade:#5a3e00] [--k-mark-shade:50%] dark:[--k-mark-shade:0%]"
            >
                {setup && <SetupProgress steps={setup} />}
                {/* One column on phones, where the calendar follows the
                    payroll card; two on laptops; three on wide screens. */}
                <div className="@container flex-1">
                    <div className="flex flex-col gap-3 @3xl:grid @3xl:grid-cols-[1.7fr_1fr] @5xl:gap-4 @min-[87.5rem]:grid-cols-[2.05fr_1fr_1fr]">
                        <div className="contents gap-3 @3xl:@container @3xl:flex @3xl:min-w-0 @3xl:flex-col @5xl:gap-4">
                            <PayrollCard
                                className="order-1"
                                today={today}
                                payroll={payroll}
                                approved={approved.month}
                                nextPayday={nextPayday}
                                cutoffs={cutoffs}
                                hasCompany={hasCompany}
                            />
                            {payroll && (
                                <EmployeesCard
                                    className="order-3"
                                    payroll={payroll}
                                    selectedId={selected?.id}
                                    onSelect={setSelectedId}
                                    hasCompany={hasCompany}
                                />
                            )}
                        </div>
                        {payroll && (
                            <div className="contents gap-3 @3xl:flex @3xl:min-w-0 @3xl:flex-col @5xl:gap-4">
                                <PayslipCard
                                    className="order-4 @3xl:order-6"
                                    today={today}
                                    employee={selected}
                                    payslip={approved.payslips.find(
                                        ({ employeeId }) =>
                                            employeeId === selected?.id,
                                    )}
                                />
                                <CostCard
                                    className="order-5 @3xl:order-1"
                                    today={today}
                                    estimate={payroll.gross}
                                    costs={approved.costs}
                                />
                                <AttendanceCard
                                    className="order-6 @3xl:order-2"
                                    attendance={attendance}
                                    headcount={payroll.headcount}
                                />
                            </div>
                        )}
                        <HolidayCalendar
                            className="order-2 @3xl:order-none @3xl:col-span-2 @min-[87.5rem]:col-span-1"
                            today={today}
                            holidays={holidays}
                            paydays={paydays}
                            hasCompany={hasCompany}
                        />
                    </div>
                </div>
            </Page>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
