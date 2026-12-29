import { usePage } from '@inertiajs/react';
import { KinsenaMark } from '@/components/landing/logo';

export default function AppLogo() {
    const { company } = usePage().props;

    return (
        <>
            <KinsenaMark className="size-7! shrink-0 group-data-[collapsible=icon]:size-6!" />
            <span className="grid flex-1 text-left leading-tight">
                <span className="truncate text-base font-semibold tracking-tight">
                    Kinsena
                </span>
                {company && (
                    <span className="truncate text-xs text-muted-foreground">
                        {company.name}
                    </span>
                )}
            </span>
        </>
    );
}
