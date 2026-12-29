import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { show as dailyAttendance } from '@/routes/attendance/daily';
import { Card, textLink } from './card';
import type { AttendanceToday } from './types';

const MAX_DOTS = 60;

const KINDS = [
    { key: 'present', label: 'Present', dot: 'bg-foreground' },
    { key: 'late', label: 'Late', dot: 'bg-gold' },
    { key: 'absent', label: 'Absent', dot: 'border-2 border-gold-ink' },
    {
        key: 'onLeave',
        label: 'On leave',
        dot: 'border border-foreground/50 bg-foreground/25',
    },
    { key: 'off', label: 'Day off', dot: 'bg-foreground/15' },
    {
        key: 'unrecorded',
        label: 'Not recorded',
        dot: 'border border-foreground/50',
    },
] as const;

/** One dot per person. Outlines only until something is recorded today. */
export function AttendanceCard({
    attendance,
    headcount,
    className,
}: {
    attendance: AttendanceToday | null;
    headcount: number;
    className?: string;
}) {
    const total = attendance?.total ?? headcount;
    const recorded = attendance ?? {
        present: 0,
        late: 0,
        absent: 0,
        onLeave: 0,
        off: 0,
    };
    const { present, late, absent, onLeave, off } = recorded;
    const counts = {
        present,
        late,
        absent,
        onLeave,
        off,
        unrecorded: total - present - late - absent - onLeave - off,
    };
    const dots = KINDS.flatMap(({ key, dot }) =>
        Array.from({ length: counts[key] }, () => dot),
    );
    const hidden = Math.max(dots.length - MAX_DOTS, 0);

    return (
        <Card
            title="Attendance today"
            aside={attendance ? `${total} employees` : `${headcount} active`}
            className={className}
        >
            {total > 0 && (
                <div
                    aria-hidden="true"
                    className="mt-4 flex flex-wrap items-center gap-1.5"
                >
                    {dots.slice(0, MAX_DOTS).map((dot, index) => (
                        <span
                            key={index}
                            className={cn('size-4 rounded-full', dot)}
                        />
                    ))}
                    {hidden > 0 && (
                        <span className="text-[13px] text-muted-foreground tabular-nums">
                            and {hidden} more
                        </span>
                    )}
                </div>
            )}
            {attendance ? (
                <ul className="mt-4 flex flex-wrap gap-x-4 gap-y-1.5 text-[13px]">
                    {KINDS.filter(
                        ({ key }) =>
                            counts[key] > 0 ||
                            key === 'present' ||
                            key === 'late' ||
                            key === 'absent',
                    ).map(({ key, label, dot }) => (
                        <li key={key} className="flex items-center gap-1.5">
                            <span
                                aria-hidden="true"
                                className={cn('size-2.5 rounded-full', dot)}
                            />
                            {label}{' '}
                            <span className="font-medium tabular-nums">
                                {counts[key]}
                            </span>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="mt-4 text-[13px] text-muted-foreground">
                    No attendance recorded yet.
                </p>
            )}
            {total > 0 && (
                <p className="mt-3 text-[13px]">
                    <Link href={dailyAttendance()} className={textLink}>
                        {attendance ? 'Open today' : 'Record today'}
                    </Link>
                </p>
            )}
        </Card>
    );
}
