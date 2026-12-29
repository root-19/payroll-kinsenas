import { Head, Link } from '@inertiajs/react';
import { peso } from '@/components/dashboard/card';
import type { Column } from '@/components/data/data-table';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';
import { Pager } from '@/components/portal/pager';
import { Button } from '@/components/ui/button';
import { formatShortDate } from '@/lib/dates';
import type { PayslipSummary } from '@/lib/payslips';
import { payslipPeriod } from '@/lib/payslips';
import { download, index, show } from '@/routes/portal/payslips';
import type { Paginated } from '@/types';

const columns: Column<PayslipSummary>[] = [
    {
        key: 'period',
        header: 'Period',
        cell: (payslip) => (
            <Link
                href={show(payslip.id)}
                className="rounded underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring"
            >
                {payslipPeriod(payslip)}
            </Link>
        ),
        // Room for the button next to it.
        className: 'max-md:pb-4',
    },
    {
        key: 'payday',
        header: 'Payday',
        cell: ({ payday }) => formatShortDate(payday),
    },
    {
        key: 'gross',
        header: 'Gross pay',
        align: 'right',
        cell: ({ gross }) => peso(gross),
    },
    {
        key: 'net',
        header: 'Net pay',
        align: 'right',
        cell: ({ net }) => <span className="font-medium">{peso(net)}</span>,
    },
];

export default function PortalPayslips({
    payslips,
}: {
    payslips: Paginated<PayslipSummary>;
}) {
    return (
        <>
            <Head title="Payslips" />
            <Page title="Payslips">
                {payslips.total > 0 ? (
                    <>
                        <DataTable
                            label="My payslips"
                            columns={columns}
                            rows={payslips.data}
                            actions={(payslip) => (
                                <Button asChild variant="outline" size="sm">
                                    <a
                                        href={download.url(payslip.id)}
                                        aria-label={`Download the payslip for ${payslipPeriod(payslip)}`}
                                    >
                                        PDF
                                    </a>
                                </Button>
                            )}
                        />
                        <Pager
                            page={payslips.current_page}
                            lastPage={payslips.last_page}
                            href={(page) => index({ query: { page } })}
                        />
                    </>
                ) : (
                    <EmptyState title="No payslips yet">
                        A payslip appears here once your company approves the
                        payroll.
                    </EmptyState>
                )}
            </Page>
        </>
    );
}
