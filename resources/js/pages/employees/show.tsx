import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import EmployeeController from '@/actions/App/Http/Controllers/Employees/EmployeeController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import type { ClockPhoneState } from '@/components/employees/clock-phone';
import { ClockPhone } from '@/components/employees/clock-phone';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import type { PortalState } from '@/components/employees/portal-access';
import { PortalAccess } from '@/components/employees/portal-access';
import { Rates } from '@/components/employees/rates';
import { Section } from '@/components/employees/section';
import { StatusDialog } from '@/components/employees/status-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/dates';
import { formatPeso } from '@/lib/format';
import { formatLeaveDays } from '@/lib/leave';
import type { PayRates } from '@/lib/pay-rates';
import { formatDays, gradeWarning } from '@/lib/pay-rates';
import { show as attendance } from '@/routes/attendance/reports';
import { edit, index } from '@/routes/employees';
import { show as leaveBalance } from '@/routes/leave/balances';
import { index as loans } from '@/routes/payroll/loans';
import { index as payItems } from '@/routes/payroll/pay-items';
import { index as payrolls } from '@/routes/payroll/runs';
import type { PrivateNumbers, SelectOption } from '@/types';

type Props = {
    employee: {
        id: number;
        employee_number: string;
        name: string;
        photo_url: string | null;
        email: string | null;
        phone: string | null;
        address: string | null;
        city: string | null;
        province: string | null;
        zip_code: string | null;
        department: string | null;
        position: string | null;
        date_hired: string;
        regularized_on: string | null;
        end_date: string | null;
        employment_status: string;
        status: string;
        status_label: string;
        salary_type: string;
        work_days_per_year: string | null;
        rates: PayRates;
        bank_name: string | null;
        bank_account_name: string | null;
        numbers: PrivateNumbers;
    };
    companyWorkDays: string;
    salaryGrade: {
        name: string;
        min_monthly_pay: string;
        max_monthly_pay: string;
    } | null;
    missing: string[];
    statuses: SelectOption[];
    /** Null while leave is not set up in the database. */
    leave: { id: number; name: string; available: number | null }[] | null;
    /** Null while the portal is not set up in the database. */
    portal: PortalState | null;
    /** Null while the time clock is not set up in the database. */
    timeClock: ClockPhoneState | null;
};

export default function EmployeeProfile({
    employee,
    companyWorkDays,
    salaryGrade,
    missing,
    statuses,
    leave,
    portal,
    timeClock,
}: Props) {
    const [dialog, setDialog] = useState<'status' | 'delete' | null>(null);
    const [shown, setShown] = useState<PrivateNumbers | null>(null);
    const [loading, setLoading] = useState(false);

    const numbers = shown ?? employee.numbers;
    const hasNumbers = Object.values(employee.numbers).some(Boolean);
    const outside =
        salaryGrade && gradeWarning(employee.rates.monthly, salaryGrade);
    const address = [
        employee.address,
        employee.city,
        employee.province,
        employee.zip_code,
    ];

    const showNumbers = async () => {
        setLoading(true);

        try {
            const response = await fetch(
                EmployeeController.numbers.url(employee.id),
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setShown((await response.json()) as PrivateNumbers);
        } catch {
            toast.error('The numbers did not load. Try again.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <>
            <Head title={employee.name} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
                    <div className="flex min-w-0 items-center gap-4">
                        <EmployeePhoto
                            name={employee.name}
                            url={employee.photo_url}
                            className="size-16 text-lg"
                        />
                        <div className="min-w-0">
                            <h1 className="text-xl font-semibold tracking-tight wrap-anywhere">
                                {employee.name}
                            </h1>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {[
                                    employee.employee_number,
                                    employee.position,
                                    employee.department,
                                ]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() => setDialog('delete')}
                        >
                            Delete
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDialog('status')}
                        >
                            Change status
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={attendance(employee.id)}>
                                Attendance
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={edit(employee.id)}>Edit</Link>
                        </Button>
                    </div>
                </div>

                {missing.length > 0 && (
                    <p className="rounded-lg border border-gold-ink/40 px-5 py-3 text-sm">
                        <span className="font-medium">
                            Missing for payroll:
                        </span>{' '}
                        {missing.join(', ')}.{' '}
                        <Link
                            href={edit(employee.id)}
                            className="underline underline-offset-4"
                        >
                            Add details
                        </Link>
                    </p>
                )}

                <div className="grid items-start gap-5 2xl:grid-cols-2">
                    <div className="rounded-lg border bg-card">
                        <Section title="Job">
                            <Details>
                                <Detail label="Employee status">
                                    {employee.status_label}
                                </Detail>
                                <Detail label="Employment status">
                                    {employee.employment_status}
                                </Detail>
                                <Detail label="Department">
                                    {employee.department}
                                </Detail>
                                <Detail label="Position">
                                    {employee.position}
                                </Detail>
                                <Detail label="Date hired">
                                    {formatDate(employee.date_hired)}
                                </Detail>
                                {employee.regularized_on && (
                                    <Detail label="Regular since">
                                        {formatDate(employee.regularized_on)}
                                    </Detail>
                                )}
                                {employee.end_date && (
                                    <Detail label="Last day of work">
                                        {formatDate(employee.end_date)}
                                    </Detail>
                                )}
                            </Details>
                        </Section>
                        {leave !== null && leave.length > 0 && (
                            <Section
                                title="Leave"
                                note={
                                    <Link
                                        href={leaveBalance(employee.id)}
                                        className="underline underline-offset-4 hover:text-foreground"
                                    >
                                        Balances and requests
                                    </Link>
                                }
                            >
                                <Details>
                                    {leave.map(({ id, name, available }) => (
                                        <Detail key={id} label={name}>
                                            {available === null
                                                ? null
                                                : `${formatLeaveDays(available)} available`}
                                        </Detail>
                                    ))}
                                </Details>
                            </Section>
                        )}
                        <Section title="Contact">
                            <Details>
                                <Detail label="Email">{employee.email}</Detail>
                                <Detail label="Phone">{employee.phone}</Detail>
                                <Detail label="Address" wide>
                                    {address.filter(Boolean).join(', ')}
                                </Detail>
                            </Details>
                        </Section>
                        {portal && (
                            <PortalAccess employee={employee} portal={portal} />
                        )}
                        {timeClock && (
                            <ClockPhone
                                employee={employee}
                                timeClock={timeClock}
                            />
                        )}
                    </div>
                    <div className="rounded-lg border bg-card">
                        <Section
                            title="Salary"
                            note={`${employee.salary_type}, ${formatDays(employee.work_days_per_year ?? companyWorkDays)} paid days per year${employee.work_days_per_year ? ' for this employee' : ''}.`}
                        >
                            <Rates rates={employee.rates} />
                            <p className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                {[
                                    { title: 'Payrolls', href: payrolls },
                                    { title: 'Loans', href: loans },
                                    { title: 'Allowances', href: payItems },
                                ].map(({ title, href }) => (
                                    <Link
                                        key={title}
                                        href={href({
                                            query: {
                                                search: employee.employee_number,
                                            },
                                        })}
                                        className="underline underline-offset-4"
                                    >
                                        {title}
                                    </Link>
                                ))}
                            </p>
                            {salaryGrade && (
                                <p
                                    className={
                                        outside
                                            ? 'mt-4 text-sm text-gold-ink'
                                            : 'mt-4 text-sm text-muted-foreground'
                                    }
                                >
                                    {outside && `Pay is ${outside} the range. `}
                                    {salaryGrade.name}:{' '}
                                    {formatPeso(
                                        Number(salaryGrade.min_monthly_pay),
                                    )}{' '}
                                    to{' '}
                                    {formatPeso(
                                        Number(salaryGrade.max_monthly_pay),
                                    )}{' '}
                                    per month.
                                </p>
                            )}
                        </Section>
                        <Section
                            title="Government and bank"
                            note={
                                hasNumbers && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="mt-2 text-foreground"
                                        disabled={loading}
                                        onClick={() =>
                                            shown
                                                ? setShown(null)
                                                : void showNumbers()
                                        }
                                    >
                                        {loading && <Spinner />}
                                        {shown
                                            ? 'Hide numbers'
                                            : 'Show numbers'}
                                    </Button>
                                )
                            }
                        >
                            <Details>
                                <Detail label="TIN">{numbers.tin}</Detail>
                                <Detail label="SSS number">
                                    {numbers.sss_number}
                                </Detail>
                                <Detail label="PhilHealth number">
                                    {numbers.philhealth_number}
                                </Detail>
                                <Detail label="Pag-IBIG number">
                                    {numbers.pagibig_number}
                                </Detail>
                                <Detail label="Bank or e-wallet">
                                    {employee.bank_name}
                                </Detail>
                                <Detail label="Account name">
                                    {employee.bank_account_name}
                                </Detail>
                                <Detail label="Account number">
                                    {numbers.bank_account_number}
                                </Detail>
                            </Details>
                        </Section>
                    </div>
                </div>
            </div>

            <StatusDialog
                open={dialog === 'status'}
                onOpenChange={(open) => setDialog(open ? 'status' : null)}
                employee={employee}
                statuses={statuses}
            />
            <ConfirmDelete
                open={dialog === 'delete'}
                onOpenChange={(open) => setDialog(open ? 'delete' : null)}
                name={employee.name}
                url={EmployeeController.destroy.url(employee.id)}
            >
                Delete only records added by mistake. Their attendance is
                deleted too. If this person left the company, change the status
                to Resigned or Terminated.
            </ConfirmDelete>
        </>
    );
}

function Details({ children }: { children: ReactNode }) {
    return (
        <dl className="grid gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
            {children}
        </dl>
    );
}

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="mt-0.5 wrap-anywhere tabular-nums">
                {children || (
                    <span className="text-muted-foreground">Not set</span>
                )}
            </dd>
        </div>
    );
}

EmployeeProfile.layout = {
    breadcrumbs: [{ title: 'Employees', href: index() }],
};
