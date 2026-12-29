import { Link } from '@inertiajs/react';
import { EmptyState } from '@/components/data/empty-state';
import { Button } from '@/components/ui/button';
import { index as leaveTypes } from '@/routes/company/leave-types';

export function NoLeaveTypes() {
    return (
        <EmptyState
            title="No leave types yet"
            actions={
                <Button asChild>
                    <Link href={leaveTypes()}>Add leave types</Link>
                </Button>
            }
        >
            Choose from the common Philippine leave types, or add your own.
        </EmptyState>
    );
}
