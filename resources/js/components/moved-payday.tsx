import { formatDate, formatWeekday } from '@/lib/dates';
import type { PayPeriod } from '@/types';

/** Why a payday is not on its usual date. Empty when it has not moved. */
export function MovedPayday({ period }: { period: PayPeriod }) {
    if (!period.movedFor) {
        return null;
    }

    const weekday = formatWeekday(period.usualPayday);
    const reason =
        period.movedFor === weekday ? `a ${weekday}` : period.movedFor;

    return `Moved from ${formatDate(period.usualPayday)}, ${reason}`;
}
