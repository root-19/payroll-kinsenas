import { Head, Link } from '@inertiajs/react';
import { Page } from '@/components/data/page';
import { formatRange } from '@/lib/dates';
import { index as attendance } from '@/routes/attendance/reports';
import { index, show } from '@/routes/reports';
import type { ReportCutoff } from '@/types';

type Props = {
    cutoff: ReportCutoff;
    month: ReportCutoff;
    /** The latest approved payroll. */
    payroll: { id: number; name: string; payday: string } | null;
};

type Entry = {
    name: string;
    text: string;
    links: { label: string; href: ReturnType<typeof show> }[];
};

const entries = ({ cutoff, month, payroll }: Props): Entry[] => {
    const dates = ({ start, end }: ReportCutoff) => ({ from: start, to: end });

    return [
        {
            name: 'Payroll',
            text: 'Pay, deductions, net pay and employer cost from approved payrolls.',
            links: payroll
                ? [
                      {
                          label: `Latest payroll, ${payroll.name}`,
                          href: show('payroll', {
                              query: {
                                  from: payroll.payday,
                                  to: payroll.payday,
                                  run: payroll.id,
                              },
                          }),
                      },
                      {
                          label: 'By department this month',
                          href: show('payroll', {
                              query: { view: 'departments', ...dates(month) },
                          }),
                      },
                      {
                          label: 'Loan balances',
                          href: show('payroll', { query: { view: 'loans' } }),
                      },
                  ]
                : [],
        },
        {
            name: 'Government Contributions',
            text: 'SSS, PhilHealth, Pag-IBIG and withholding tax for each month.',
            links: payroll
                ? [
                      { label: 'Latest month', href: show('contributions') },
                      ...['sss', 'philhealth', 'pagibig', 'tax'].map(
                          (view, at) => ({
                              label: ['SSS', 'PhilHealth', 'Pag-IBIG', 'Tax'][
                                  at
                              ],
                              href: show('contributions', { query: { view } }),
                          }),
                      ),
                  ]
                : [],
        },
        {
            name: 'Attendance',
            text: 'Days worked, late, undertime, overtime and absences.',
            links: [
                {
                    label: `Current cut-off, ${formatRange(cutoff.start, cutoff.end)}`,
                    href: attendance({ query: dates(cutoff) }),
                },
                {
                    label: 'This month',
                    href: attendance({ query: dates(month) }),
                },
            ],
        },
        {
            name: 'Employees',
            text: 'Everyone on the list, headcount by department, and who joined or left.',
            links: [
                { label: 'Master list', href: show('employees') },
                {
                    label: 'Headcount',
                    href: show('employees', { query: { view: 'headcount' } }),
                },
                {
                    label: 'Hires and exits this month',
                    href: show('employees', {
                        query: { view: 'movement', ...dates(month) },
                    }),
                },
            ],
        },
        {
            name: 'Leave',
            text: 'Days left for each employee and days taken by leave type.',
            links: [
                { label: 'Balances this year', href: show('leave') },
                {
                    label: 'Days taken this month',
                    href: show('leave', {
                        query: { view: 'usage', ...dates(month) },
                    }),
                },
            ],
        },
    ];
};

export default function Reports(props: Props) {
    return (
        <>
            <Head title="Reports" />
            <Page
                title="Reports"
                description="Open a report, then export it to PDF or Excel."
            >
                <ul className="divide-y rounded-lg border">
                    {entries(props).map(({ name, text, links }) => (
                        <li
                            key={name}
                            className="grid gap-x-8 gap-y-3 p-4 md:grid-cols-2 md:items-center md:px-5"
                        >
                            <div>
                                <h2 className="font-medium">{name}</h2>
                                <p className="mt-0.5 text-sm text-muted-foreground">
                                    {text}
                                </p>
                            </div>
                            {links.length > 0 ? (
                                <ul className="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                                    {links.map(({ label, href }) => (
                                        <li key={label}>
                                            <Link
                                                href={href}
                                                className="rounded font-medium underline decoration-gold underline-offset-4 outline-none hover:decoration-2 focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                {label}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No approved payroll yet. This report opens
                                    after the first one.
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            </Page>
        </>
    );
}

Reports.layout = {
    breadcrumbs: [{ title: 'Reports', href: index() }],
};
