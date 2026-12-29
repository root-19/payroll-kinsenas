import { formatTime } from '@/lib/dates';
import type { DaySchedule } from '@/types';

export const shiftTimes = (shift: {
    starts_at: string;
    ends_at: string;
}): string => `${formatTime(shift.starts_at)} to ${formatTime(shift.ends_at)}`;

/** Rest day, holiday and leave of a day, in words. Empty on ordinary days. */
export const dayNotes = (schedule: DaySchedule): string =>
    [
        schedule.is_rest_day && 'Rest day',
        schedule.holiday &&
            `${schedule.holiday.name} (${schedule.holiday.label.toLowerCase()})`,
        schedule.leave &&
            `${schedule.leave}${schedule.is_half_day_leave ? ', half day' : ''}`,
    ]
        .filter(Boolean)
        .join('. ');

export function ScheduleText({ schedule }: { schedule: DaySchedule }) {
    const notes = dayNotes(schedule);

    return (
        <div className="min-w-0 text-sm">
            {schedule.shift ? (
                <span title={schedule.shift.name}>
                    {shiftTimes(schedule.shift)}
                </span>
            ) : (
                <span className="text-gold-ink">No shift</span>
            )}
            {notes && <p className="text-muted-foreground">{notes}</p>}
        </div>
    );
}
