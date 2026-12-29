import { Link } from '@inertiajs/react';
import { MessageSquare } from 'lucide-react';
import { useState } from 'react';
import type { Entry } from '@/components/attendance/daily-entry';
import { scheduleOf, withStatus } from '@/components/attendance/daily-entry';
import {
    ScheduleText,
    shiftTimes,
} from '@/components/attendance/schedule-text';
import { SelectInput } from '@/components/data/field';
import { EmployeePhoto } from '@/components/employees/employee-photo';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import type { DayTimes } from '@/lib/attendance';
import { calculateDay } from '@/lib/attendance';
import { formatMinutes } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { show as employeeReport } from '@/routes/attendance/reports';
import type { DailyRow as Row, SelectOption } from '@/types';

const NOT_RECORDED = 'none';

const TIMES: { key: keyof DayTimes; label: string }[] = [
    { key: 'time_in', label: 'Time in' },
    { key: 'break_out', label: 'Break start' },
    { key: 'break_in', label: 'Break end' },
    { key: 'time_out', label: 'Time out' },
];

export const DAILY_TRACKS =
    '@min-[70.5rem]:grid-cols-[1rem_minmax(11rem,1.6fr)_minmax(8.75rem,1fr)_8.5rem_repeat(4,5.75rem)_minmax(8rem,1.2fr)_2.25rem]';

export function DailyRow({
    row,
    entry,
    isUnsaved,
    isSelected,
    errors,
    statuses,
    now,
    onSelect,
    onChange,
}: {
    row: Row;
    entry: Entry;
    isUnsaved: boolean;
    isSelected: boolean;
    /** By field name. */
    errors: Record<string, string>;
    statuses: SelectOption[];
    now: number;
    onSelect: (selected: boolean) => void;
    onChange: (entry: Entry) => void;
}) {
    const [wantsRemarks, setWantsRemarks] = useState(false);
    const schedule = scheduleOf(row, entry);
    const showRemarks =
        wantsRemarks || entry.remarks !== '' || Boolean(errors.remarks);
    const invalid = (key: string) => ({
        'aria-invalid': errors[key] ? (true as const) : undefined,
        'aria-describedby': errors[key] ? `errors-${row.id}` : undefined,
    });

    return (
        <div
            role="group"
            aria-label={row.name}
            className={cn(
                'relative grid grid-cols-2 gap-3 py-3 pr-4 pl-11 @xl:grid-cols-4 @min-[70.5rem]:items-center @min-[70.5rem]:gap-x-2.5 @min-[70.5rem]:gap-y-1.5 @min-[70.5rem]:py-2 @min-[70.5rem]:pl-4',
                DAILY_TRACKS,
            )}
        >
            <Checkbox
                aria-label={`Select ${row.name}`}
                className="absolute top-5 left-4 @min-[70.5rem]:static"
                checked={isSelected}
                onCheckedChange={(checked) => onSelect(checked === true)}
            />
            <div className="col-span-full flex min-w-0 items-center gap-3 @xl:col-span-2 @min-[70.5rem]:col-span-1">
                <EmployeePhoto name={row.name} url={row.photo_url} />
                <div className="min-w-0 text-sm">
                    <Link
                        href={employeeReport(row.id)}
                        className="font-medium wrap-anywhere underline-offset-4 hover:underline"
                    >
                        {row.name}
                    </Link>
                    <p className="truncate text-muted-foreground">
                        {[row.employee_number, row.position]
                            .filter(Boolean)
                            .join(', ')}
                    </p>
                </div>
            </div>
            <div className="@xl:col-span-1">
                <ScheduleText schedule={schedule} />
            </div>
            <SelectInput
                aria-label={`Status of ${row.name}`}
                value={entry.status || NOT_RECORDED}
                onValueChange={(value) =>
                    onChange(
                        withStatus(
                            entry,
                            value === NOT_RECORDED
                                ? ''
                                : (value as Entry['status']),
                            schedule,
                            now,
                        ),
                    )
                }
                options={[
                    { value: NOT_RECORDED, label: 'Not recorded' },
                    ...statuses,
                ]}
                {...invalid('status')}
            />
            {TIMES.map(({ key, label }) =>
                entry.status === 'present' ? (
                    <div key={key} className="grid gap-1">
                        <label
                            htmlFor={`${key}-${row.id}`}
                            className="text-sm text-muted-foreground @min-[70.5rem]:sr-only"
                        >
                            {label}
                        </label>
                        <Input
                            id={`${key}-${row.id}`}
                            type="time"
                            value={entry[key]}
                            onChange={(event) =>
                                onChange({
                                    ...entry,
                                    [key]: event.target.value,
                                })
                            }
                            className="px-2 text-sm tabular-nums [&::-webkit-calendar-picker-indicator]:hidden"
                            {...invalid(key)}
                        />
                    </div>
                ) : (
                    <span
                        key={key}
                        className="hidden @min-[70.5rem]:block"
                        aria-hidden="true"
                    />
                ),
            )}
            <div className="col-span-full flex flex-wrap items-baseline justify-between gap-x-3 text-sm @min-[70.5rem]:col-span-1 @min-[70.5rem]:block">
                <Results row={row} entry={entry} />
                <p
                    className={
                        isUnsaved ? 'text-gold-ink' : 'text-muted-foreground'
                    }
                >
                    {isUnsaved ? 'Not saved' : row.record && 'Saved'}
                </p>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="absolute top-2 right-2 text-muted-foreground @min-[70.5rem]:static"
                aria-label={`Remarks for ${row.name}`}
                aria-expanded={showRemarks}
                title="Remarks"
                onClick={() => setWantsRemarks(!wantsRemarks)}
            >
                <MessageSquare />
            </Button>
            {showRemarks && (
                <Input
                    aria-label={`Remarks for ${row.name}`}
                    placeholder="Remarks"
                    maxLength={255}
                    value={entry.remarks}
                    onChange={(event) =>
                        onChange({ ...entry, remarks: event.target.value })
                    }
                    className="col-span-full @min-[70.5rem]:col-start-2 @min-[70.5rem]:-col-end-2"
                    {...invalid('remarks')}
                />
            )}
            {row.new_schedule && !entry.use_new_schedule && (
                <p className="col-span-full text-sm text-muted-foreground @min-[70.5rem]:col-start-2">
                    The schedule changed after this day was saved
                    {row.new_schedule.shift &&
                        ` (now ${shiftTimes(row.new_schedule.shift)})`}
                    .{' '}
                    <button
                        type="button"
                        className="text-foreground underline underline-offset-4"
                        onClick={() =>
                            onChange({ ...entry, use_new_schedule: true })
                        }
                    >
                        Use the new schedule
                    </button>
                </p>
            )}
            {Object.keys(errors).length > 0 && (
                <div
                    id={`errors-${row.id}`}
                    className="col-span-full @min-[70.5rem]:col-start-2"
                >
                    {Object.entries(errors).map(([key, message]) => (
                        <InputError key={key} message={message} />
                    ))}
                </div>
            )}
        </div>
    );
}

function Results({ row, entry }: { row: Row; entry: Entry }) {
    if (entry.status !== 'present') {
        return null;
    }

    const schedule = scheduleOf(row, entry);
    const day = calculateDay(schedule, entry);
    const decision =
        row.record?.overtime_minutes === day.overtime &&
        row.record.overtime_status;
    const parts = [
        day.late > 0 && `Late ${formatMinutes(day.late)}`,
        day.undertime > 0 && `Undertime ${formatMinutes(day.undertime)}`,
        day.overtime > 0 &&
            `Overtime ${formatMinutes(day.overtime)}${decision ? `, ${decision}` : ''}`,
    ].filter(Boolean);

    if (day.isIncomplete) {
        parts.push(entry.time_in ? 'No time out' : 'No time in');
    } else if (parts.length === 0) {
        parts.push(
            schedule.shift && !schedule.is_day_off
                ? 'On time'
                : `Worked ${formatMinutes(day.worked)}`,
        );
    }

    return (
        <ul>
            {parts.map((part) => (
                <li key={String(part)}>{part}</li>
            ))}
        </ul>
    );
}
