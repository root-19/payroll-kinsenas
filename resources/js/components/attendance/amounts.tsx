import { formatMinutes } from '@/lib/dates';
import type { AttendanceTotals } from '@/types';

const none = <span className="text-muted-foreground">0</span>;

export const minutes = (value: number) =>
    value === 0 ? none : formatMinutes(value);

export const count = (value: number) => (value === 0 ? none : value);

export const leaveDays = (totals: AttendanceTotals): number =>
    totals.days_on_leave + totals.half_days_on_leave / 2;

export const holidayMinutes = (totals: AttendanceTotals): number =>
    totals.regular_holiday +
    totals.special_day +
    totals.regular_holiday_rest_day +
    totals.special_day_rest_day;
