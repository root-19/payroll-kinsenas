import type { DaySchedule } from '@/types/attendance';

/**
 * Shows results while the user types. The rules, and what is stored, are in
 * app/Support/Attendance/AttendanceCalculator.php: change both together.
 */

export type DayTimes = {
    time_in: string;
    break_out: string;
    break_in: string;
    time_out: string;
};

export type DayMinutes = {
    worked: number;
    break: number;
    late: number;
    undertime: number;
    overtime: number;
    isIncomplete: boolean;
};

const NORMAL_DAY = 480;
const DEFAULT_BREAK = 60;
const HOURS_WITHOUT_BREAK = 300;
const DAY = 1440;
const HALF_DAY = 720;

export const toMinutes = (time: string): number =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));

const after = (previous: number, time: string): number => {
    const wait = (((toMinutes(time) - previous) % DAY) + DAY) % DAY;

    return previous + (wait === 0 ? DAY : wait);
};

/** When a shift ends, in minutes from midnight of the day it starts. */
export const shiftEnd = (shift: NonNullable<DaySchedule['shift']>): number =>
    after(toMinutes(shift.starts_at), shift.ends_at);

const place = (schedule: DaySchedule, times: DayTimes) => {
    const start = schedule.shift ? toMinutes(schedule.shift.starts_at) : null;

    if (!times.time_in) {
        const out = times.time_out ? toMinutes(times.time_out) : null;

        return {
            in: null,
            out:
                out !== null && start !== null && out <= start
                    ? out + DAY
                    : out,
            recordedBreak: null,
        };
    }

    let timeIn = toMinutes(times.time_in);

    if (start !== null && timeIn < start - HALF_DAY) {
        timeIn += DAY;
    } else if (start !== null && start < 240 && timeIn > start + HALF_DAY) {
        timeIn -= DAY;
    }

    const hasBreak = times.break_out && times.break_in;
    const breakStart = hasBreak ? after(timeIn, times.break_out) : null;
    const breakEnd =
        breakStart === null ? null : after(breakStart, times.break_in);

    return {
        in: timeIn,
        out: times.time_out ? after(breakEnd ?? timeIn, times.time_out) : null,
        recordedBreak:
            breakStart === null || breakEnd === null
                ? null
                : breakEnd - breakStart,
    };
};

const usualBreak = (
    present: number,
    minutes: number,
    shiftLength = Infinity,
): number => {
    const limit =
        shiftLength <= 360 ? Math.floor(shiftLength / 2) : HOURS_WITHOUT_BREAK;

    return present > limit ? minutes : 0;
};

const clamp = (value: number, min: number, max: number): number =>
    Math.min(Math.max(value, min), max);

export const calculateDay = (
    schedule: DaySchedule,
    times: DayTimes,
): DayMinutes => {
    const { in: timeIn, out, recordedBreak } = place(schedule, times);
    const { shift } = schedule;
    const isIncomplete = timeIn === null || out === null;

    if (!shift || schedule.is_day_off) {
        if (timeIn === null || out === null) {
            return {
                worked: 0,
                break: 0,
                late: 0,
                undertime: 0,
                overtime: 0,
                isIncomplete,
            };
        }

        const pause =
            recordedBreak ??
            usualBreak(out - timeIn, shift?.break_minutes ?? DEFAULT_BREAK);
        const total = Math.max(0, out - timeIn - pause);

        return {
            worked: Math.min(total, NORMAL_DAY),
            break: pause,
            late: 0,
            undertime: 0,
            overtime: Math.max(0, total - NORMAL_DAY),
            isIncomplete,
        };
    }

    const start = toMinutes(shift.starts_at);
    const end = shiftEnd(shift);
    const length = end - start;
    const paid = Math.max(0, length - shift.break_minutes);
    const grace = shift.grace_minutes;
    const pastGrace = (minutes: number) => (minutes > grace ? minutes : 0);

    let late =
        timeIn === null ? 0 : pastGrace(clamp(timeIn - start, 0, length));
    const workFrom = start + late;
    let undertime = out === null ? 0 : end - clamp(out, start, end);
    let worked = 0;
    let pause = 0;
    let overtime = 0;

    if (timeIn !== null && out !== null) {
        const present = Math.max(
            0,
            Math.min(out, end) - Math.max(timeIn, start),
        );
        pause =
            recordedBreak ?? usualBreak(present, shift.break_minutes, length);
        worked = clamp(Math.min(out, end) - workFrom - pause, 0, paid);
        overtime = Math.max(0, out - Math.max(end, timeIn));

        const unusedBreak = Math.max(0, shift.break_minutes - pause);
        const offUndertime = Math.min(unusedBreak, undertime);
        undertime -= offUndertime;

        if (recordedBreak === null) {
            late -= Math.min(unusedBreak - offUndertime, late);
        } else {
            undertime += Math.max(0, recordedBreak - shift.break_minutes);
        }
    }

    late = Math.min(late, paid);
    undertime = Math.min(undertime, paid);

    if (schedule.is_half_day_leave) {
        const leave = Math.floor(paid / 2);

        if (late > undertime) {
            late = pastGrace(Math.max(0, late - leave));
        } else {
            undertime = Math.max(0, undertime - leave);
        }
    }

    return { worked, break: pause, late, undertime, overtime, isIncomplete };
};
