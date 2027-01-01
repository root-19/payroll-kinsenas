import { CheckIcon } from 'lucide-react';
import {
    employeeFeatures,
    leaveTypes,
    payrollFeatures,
    reports,
    selfServiceFeatures,
    timekeepingFeatures,
} from '@/content/landing/features';
import { FeatureHeading, FeatureList } from '../feature-list';
import { EmployeePhone, PayslipPhone } from '../mocks/employee-phone';
import { EmployeeRecord } from '../mocks/employee-record';
import { Payslip } from '../mocks/payslip';
import { ShiftBoard } from '../mocks/shift-board';
import { Reveal } from '../reveal';
import { SalaryCalculator } from '../salary-calculator';
import { Container, Panel, SectionHeading } from '../section';

function PayrollFeature() {
    return (
        <Reveal className="grid items-center gap-12 lg:grid-cols-[1fr_1.2fr] lg:gap-16 xl:grid-cols-[1fr_1.5fr]">
            <div>
                <FeatureHeading title="Payroll runs">
                    Start a run for the cut-off and Kinsena fills in every
                    payslip. You read them, fix what is flagged, and approve.
                </FeatureHeading>
                <FeatureList items={payrollFeatures} className="mt-9" />
            </div>
            <Payslip />
        </Reveal>
    );
}

function ComplianceFeature() {
    return (
        <Reveal>
            <FeatureHeading
                wide
                title="Contributions and tax"
                className="mb-10"
            >
                Move the salary to see the employee share of each contribution
                and the tax withheld. Payroll runs use the same rates.
            </FeatureHeading>
            <SalaryCalculator />
        </Reveal>
    );
}

function TimekeepingFeature() {
    return (
        <Reveal className="grid items-center gap-12 lg:grid-cols-[1.25fr_1fr] lg:gap-16 xl:grid-cols-[1.9fr_1fr]">
            <div className="max-lg:order-2">
                <ShiftBoard />
            </div>
            <div>
                <FeatureHeading title="Attendance and shifts">
                    Hours come from the phone time clock or from the sheet you
                    fill in. Either way they end up in the payroll run.
                </FeatureHeading>
                <FeatureList items={timekeepingFeatures} className="mt-9" />
            </div>
        </Reveal>
    );
}

const approvalSteps = [
    'Employee files',
    'You approve or decline',
    'Balance and payroll update',
];

function LeaveFeature() {
    return (
        <Panel className="@container flex flex-col p-6 sm:p-9">
            <FeatureHeading title="Leave">
                Add the leave types the law requires from a list, with the days
                already filled in. Approved paid leave shows on the payslip.
            </FeatureHeading>
            <div className="mt-8 grid flex-1 gap-x-12 @2xl:grid-cols-[1.25fr_1fr]">
                <ul className="mb-6 flex flex-col @2xl:mb-0">
                    {leaveTypes.map(
                        ({ icon: Icon, name, detail, used, total }) => (
                            <li
                                key={name}
                                className="flex flex-1 items-center gap-3.5 border-t border-line py-3.5"
                            >
                                <Icon
                                    className="size-5 shrink-0 text-ink-soft"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <span className="min-w-0">
                                    <span className="block font-semibold">
                                        {name}
                                    </span>
                                    <span className="block text-sm text-ink-soft">
                                        {detail}
                                    </span>
                                </span>
                                <span className="ml-auto text-right text-sm whitespace-nowrap tabular-nums">
                                    {total - used}
                                    <span className="text-ink-soft">
                                        {' '}
                                        of {total} left
                                    </span>
                                </span>
                            </li>
                        ),
                    )}
                </ul>
                <div className="border-t border-line pt-6 @2xl:pt-5">
                    <div className="rounded-2xl border border-line bg-raised p-4 text-sm">
                        <p className="font-semibold">Liza Manalo, 2 days</p>
                        <p className="mt-0.5 text-ink-soft">
                            Service Incentive Leave, 4 to 5 January
                        </p>
                    </div>
                    <ol className="mt-6 grid gap-4 text-[15px] font-medium">
                        {approvalSteps.map((step, index) => (
                            <li key={step} className="flex items-center gap-3">
                                <span
                                    className={
                                        index < 2
                                            ? 'grid size-6 shrink-0 place-items-center rounded-full bg-gold text-[#0b0b0b]'
                                            : 'size-6 shrink-0 rounded-full border-2 border-ink/35'
                                    }
                                >
                                    {index < 2 && (
                                        <CheckIcon
                                            className="size-3.5"
                                            strokeWidth={3}
                                            aria-hidden="true"
                                        />
                                    )}
                                </span>
                                {step}
                            </li>
                        ))}
                    </ol>
                </div>
            </div>
        </Panel>
    );
}

function EmployeeFeature() {
    return (
        <Panel className="@container flex flex-col p-6 sm:p-9">
            <FeatureHeading title="Employee records">
                Job, salary, government numbers and bank details for each
                person, in one page.
            </FeatureHeading>
            <div className="mt-8 grid gap-9 @2xl:grid-cols-[1.25fr_1fr] @2xl:gap-10">
                <EmployeeRecord />
                <FeatureList items={employeeFeatures} />
            </div>
        </Panel>
    );
}

function SelfServiceFeature() {
    return (
        <Reveal className="grid items-center gap-12 md:grid-cols-[1fr_auto] xl:grid-cols-[1fr_auto_1.25fr] xl:gap-16">
            <FeatureHeading title="Employee portal">
                Each employee signs in to see their own payslips, leave and
                attendance, so fewer questions reach your desk on payday.
            </FeatureHeading>
            <div className="flex justify-center gap-6 md:row-span-2 xl:row-span-1">
                <EmployeePhone />
                <PayslipPhone className="hidden min-[93.75rem]:block" />
            </div>
            <FeatureList
                items={selfServiceFeatures}
                className="gap-y-9 min-[80rem]:grid-cols-2"
            />
        </Reveal>
    );
}

function ReportsFeature() {
    return (
        <Reveal>
            <FeatureHeading wide title="Reports" className="mb-10">
                Four reports, each with its own views. Pick the period, filter
                by department, and export to PDF, Excel or CSV.
            </FeatureHeading>
            <dl className="grid gap-x-10 sm:grid-cols-2 xl:grid-cols-4">
                {reports.map(({ name, views }) => (
                    <div key={name} className="border-t-2 border-ink py-6">
                        <dt className="text-xl font-semibold tracking-[-0.02em]">
                            {name}
                        </dt>
                        {views.map((view) => (
                            <dd
                                key={view}
                                className="border-b border-line py-2.5 text-[15px] text-ink-soft first-of-type:mt-3"
                            >
                                {view}
                            </dd>
                        ))}
                    </div>
                ))}
            </dl>
        </Reveal>
    );
}

export function Features() {
    return (
        <section
            id="features"
            aria-labelledby="features-heading"
            className="border-t border-line"
        >
            <Container className="space-y-28 py-24 sm:space-y-36 sm:py-32">
                <div className="space-y-16 sm:space-y-20">
                    <SectionHeading
                        id="features-heading"
                        title="From time in to take-home pay"
                    >
                        Attendance and approved leave go into the same payroll
                        run that computes contributions and tax.
                    </SectionHeading>
                    <PayrollFeature />
                </div>
                <ComplianceFeature />
                <TimekeepingFeature />
                <Reveal className="grid gap-6 lg:grid-cols-2">
                    <LeaveFeature />
                    <EmployeeFeature />
                </Reveal>
                <SelfServiceFeature />
                <ReportsFeature />
            </Container>
        </section>
    );
}
