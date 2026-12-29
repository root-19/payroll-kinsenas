import { Head } from '@inertiajs/react';
import { EmptyState } from '@/components/data/empty-state';
import { Page } from '@/components/data/page';

export default function PayrollNotReady() {
    return (
        <>
            <Head title="Payroll" />
            <Page title="Payroll">
                <EmptyState title="Payroll needs a database update">
                    Run php artisan migrate in the project folder, then reload
                    this page. Your other pages keep working until then.
                </EmptyState>
            </Page>
        </>
    );
}
