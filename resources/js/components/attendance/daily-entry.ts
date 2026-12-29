import type { DayTimes } from '@/lib/attendance';
import { shiftEnd, toMinutes } from '@/lib/attendance';
import type { AttendanceStatus, DailyRow, DaySchedule } from '@/types';

/** What the form holds for one person. An empty status means not recorded. */
export type Entry = DayTimes & {
    status: AttendanceStatus | '';
    remarks: string;
    use_new_schedule: boolean;
};

const NO_TIMES: DayTimes = {
    time_in: '',
    break_out: '',
    break_in: '',
    time_out: '',
};

/** The saved record, or the suggestion when there is none. */
export const startingEntry = ({ record, suggestion }: DailyRow): Entry => {
    const source = record ?? suggestion;

    return {
        status: source?.status ?? '',
        time_in: source?.time_in ?? '',
        break_out: record?.break_out ?? '',
        break_in: record?.break_in ?? '',
        time_out: source?.time_out ?? '',
        remarks: record?.remarks ?? '',
        use_new_schedule: false,
    };
};

export const isSameEntry = (a: Entry, b: Entry): boolean =>
    (Object.keys(a) as (keyof Entry)[]).every((key) => a[key] === b[key]);

export const scheduleOf = (row: DailyRow, entry: Entry): DaySchedule =>
    entry.use_new_schedule && row.new_schedule
        ? row.new_schedule
        : row.schedule;

/** Change the status. Present starts with the shift's times, as far as they have come. */
export const withStatus = (
    entry: Entry,
    status: Entry['status'],
    schedule: DaySchedule,
    now: number,
): Entry => {
    if (status !== 'present') {
        return { ...entry, ...NO_TIMES, status };
    }

    const { shift } = schedule;
    const isUsualDay =
        shift && !schedule.is_day_off && !schedule.is_half_day_leave;

    if (entry.time_in || entry.time_out || !isUsualDay) {
        return { ...entry, status };
    }

    return {
        ...entry,
        status,
        time_in: now >= toMinutes(shift.starts_at) ? shift.starts_at : '',
        time_out: now >= shiftEnd(shift) ? shift.ends_at : '',
    };
};
