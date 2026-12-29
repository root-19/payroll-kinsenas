import { Head, Link } from '@inertiajs/react';
import { Page } from '@/components/data/page';
import type { PayslipData } from '@/components/payroll/payslip';
import { Payslip } from '@/components/payroll/payslip';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/dates';
import { payslipPeriod } from '@/lib/payslips';
import { download, index } from '@/routes/portal/payslips';

export default function PortalPayslip({ payslip }: { payslip: PayslipData }) {
    const period = payslipPeriod({
        is_thirteenth_month: payslip.is_thirteenth_month,
        ...payslip.period,
    });

    return (
        <>
            <Head title={`Payslip, ${period}`} />
            <Page
                title={period}
                description={`Payday ${formatDate(payslip.payday)}`}
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={index()}>All payslips</Link>
                        </Button>
                        <Button asChild>
                            <a href={download.url(payslip.id)}>Download PDF</a>
                        </Button>
                    </>
                }
            >
                <Payslip payslip={payslip} />
            </Page>
        </>
    );
}
