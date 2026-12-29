import { usePage } from '@inertiajs/react';

export function TrialStatus() {
    const { trial } = usePage().props;

    if (!trial) {
        return null;
    }

    const { plan, active, daysLeft, endsOn } = trial;

    return (
        <p
            role="status"
            aria-label="Trial status"
            className="text-sm text-muted-foreground"
        >
            {active ? (
                <>
                    {plan} trial,{' '}
                    <span className="font-medium text-gold-ink">
                        {daysLeft} {daysLeft === 1 ? 'day' : 'days'} left
                    </span>
                    . Ends {endsOn}.
                </>
            ) : (
                `Your free month of ${plan} ended on ${endsOn}. You can still use your account, and nothing was charged.`
            )}
        </p>
    );
}
