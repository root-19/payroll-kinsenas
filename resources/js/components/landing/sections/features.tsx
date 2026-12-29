import { CheckIcon } from 'lucide-react';
import {
    employeeFeatures,
    leaveTypes,
    leaveWorkflow,
    payrollFeatures,
    selfServiceFeatures,
    timekeepingFeatures,
} from '@/content/landing/features';
import { AnalyticsPanel } from '../analytics-panel';
import { FeatureHeading, FeatureList } from '../feature-list';
import { EmployeePhone, PayslipPhone } from '../mocks/employee-phone';
import { EmployeeRecord } from '../mocks/employee-record';
import { PayrollPreview } from '../mocks/payroll-preview';
import { ShiftBoard } from '../mocks/shift-board';
import { Reveal } from '../reveal';
import { SalaryCalculator } from '../salary-calculator';
import { Container, Panel, SectionHeading } from '../section';

function PayrollFeature() {
    return (
        <Reveal className="grid items-center gap-12 lg:grid-cols-[1fr_1.35fr] lg:gap-16 xl:grid-cols-[1fr_2.1fr]">
            <div>
                <FeatureHeading title="Payroll">
                    Review gross pay, deductions and net pay for every employee,
                    then lock the run to release payslips.
                </FeatureHeading>
                <FeatureList items={payrollFeatures} className="mt-9" />
            </div>
            <PayrollPreview />
        </Reveal>
    );
}

function ComplianceFeature() {
    return (
        <Reveal>
            <FeatureHeading
                wide
                title="Government Compliance"
                className="mb-10"
            >
                Set a monthly salary to see the employee share of each
                contribution and the tax withheld.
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
                <FeatureHeading title="Timekeeping">
                    Logs from devices, phones and face scans go into one
                    timesheet.
                </FeatureHeading>
                <FeatureList items={timekeepingFeatures} className="mt-9" />
            </div>
        </Reveal>
    );
}

const approvalSteps = ['Employee files', 'Manager approves', 'HR confirms'];

function LeaveFeature() {
    const { icon: WorkflowIcon, name, detail } = leaveWorkflow;

    return (
        <Panel className="@container flex flex-col p-6 sm:p-9">
            <FeatureHeading title="Leave Management">
                Balances update when a request is approved.
            </FeatureHeading>
            <div className="mt-8 grid flex-1 gap-x-12 @2xl:grid-cols-[1.25fr_1fr]">
                <ul className="mb-6 flex flex-col @2xl:mb-0">
                    {leaveTypes.map(
                        ({
                            icon: Icon,
                            name: type,
                            detail: note,
                            used,
                            total,
                        }) => (
                            <li
                                key={type}
                                className="flex flex-1 items-center gap-3.5 border-t border-line py-3.5"
                            >
                                <Icon
                                    className="size-5 shrink-0 text-ink-soft"
                                    strokeWidth={1.75}
                                    aria-hidden="true"
                                />
                                <span className="min-w-0">
                                    <span className="block font-semibold">
                                        {type}
                                    </span>
                                    <span className="block text-sm text-ink-soft">
                                        {note}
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
                    <div className="flex gap-3.5">
                        <WorkflowIcon
                            className="mt-0.5 size-5 shrink-0 text-ink-soft"
                            strokeWidth={1.75}
                            aria-hidden="true"
                        />
                        <div>
                            <p className="font-semibold">{name}</p>
                            <p className="mt-0.5 text-[15px] text-ink-soft">
                                {detail}
                            </p>
                        </div>
                    </div>
                    <div className="mt-6 rounded-2xl border border-line bg-raised p-4 text-sm">
                        <p className="font-semibold">Liza Manalo, 2 days</p>
                        <p className="mt-0.5 text-ink-soft">
                            Vacation Leave, 4 to 5 January
                        </p>
                    </div>
                    <ol className="mt-6 grid grid-cols-3 gap-2 text-[13px] font-medium @2xl:mt-8 @2xl:grid-cols-1 @2xl:gap-5 @2xl:text-[15px]">
                        {approvalSteps.map((step, index) => (
                            <li
                                key={step}
                                className="@2xl:flex @2xl:items-center @2xl:gap-3"
                            >
                                <span className="mb-2.5 flex items-center gap-2 @2xl:mb-0">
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
                                    <span
                                        aria-hidden="true"
                                        className="h-px flex-1 bg-line @2xl:hidden"
                                    />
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
            <FeatureHeading title="Employee Management">
                Contracts, reviews, salary changes and issued equipment in one
                record.
            </FeatureHeading>
            <div className="mt-8 grid gap-9 @2xl:grid-cols-[1.25fr_1fr] @2xl:gap-10">
                <EmployeeRecord />
                <FeatureList
                    items={employeeFeatures}
                    className="sm:grid-cols-2 @2xl:grid-cols-1"
                />
            </div>
        </Panel>
    );
}

function SelfServiceFeature() {
    return (
        <Reveal className="grid items-center gap-12 md:grid-cols-[1fr_auto] xl:grid-cols-[1fr_auto_1.25fr] xl:gap-16">
            <FeatureHeading title="Employee Self Service">
                Employees open payslips, file leave and check attendance from
                their phones.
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

export function Features() {
    return (
        <section id="features" aria-labelledby="features-heading">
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
                <Reveal>
                    <FeatureHeading wide title="Analytics" className="mb-8">
                        Payroll cost, hours, headcount and leave, taken from the
                        same records as the payroll run.
                    </FeatureHeading>
                    <AnalyticsPanel />
                </Reveal>
            </Container>
        </section>
    );
}
