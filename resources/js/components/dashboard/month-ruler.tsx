import { cn } from '@/lib/utils';

type Props = {
    daysInMonth: number;
    /** Day of the month. */
    today: number;
    paydays: number[];
    /** Last day of each cut-off period in this month. */
    cutoffDays: number[];
};

/** The month as a ruler: paydays on top, elapsed days of each cut-off below. */
export function MonthRuler({ daysInMonth, today, paydays, cutoffDays }: Props) {
    const days = Array.from({ length: daysInMonth }, (_, index) => index + 1);
    const ends = [...new Set([...cutoffDays, daysInMonth])].sort(
        (a, b) => a - b,
    );
    const segments = ends.map((end, index) => ({
        start: index === 0 ? 1 : ends[index - 1] + 1,
        end,
    }));

    return (
        <div aria-hidden="true" className="mt-4">
            <div className="flex h-9 items-end justify-between">
                {days.map((day) => {
                    const isPayday = paydays.includes(day);
                    const showsFirst =
                        day === 1 && !paydays.some((payday) => payday <= 2);

                    return (
                        <span
                            key={day}
                            className="relative flex w-px justify-center"
                        >
                            <span
                                className={cn(
                                    'w-px shrink-0',
                                    isPayday
                                        ? 'h-5 w-[2px] rounded-full bg-mark'
                                        : 'bg-foreground/25',
                                    !isPayday &&
                                        (day % 5 === 0 ? 'h-3' : 'h-2'),
                                    day === today &&
                                        !isPayday &&
                                        'h-4 bg-foreground',
                                )}
                            />
                            {(isPayday || showsFirst) && (
                                <span
                                    className={cn(
                                        'absolute text-[11px] font-semibold tabular-nums',
                                        isPayday
                                            ? 'bottom-6 text-gold-ink'
                                            : 'bottom-4 text-muted-foreground',
                                    )}
                                >
                                    {day}
                                </span>
                            )}
                        </span>
                    );
                })}
            </div>
            <div className="mt-2 flex gap-1">
                {segments.map(({ start, end }) => {
                    const length = end - start + 1;
                    const elapsed = Math.min(
                        Math.max(today - start + 1, 0),
                        length,
                    );

                    return (
                        <span
                            key={end}
                            className="relative h-2 rounded-full border border-foreground/35"
                            style={{ flex: length }}
                        >
                            {elapsed > 0 && (
                                <span
                                    className="absolute -inset-y-px -left-px rounded-full gold-mark"
                                    style={{
                                        width: `calc(${(elapsed / length) * 100}% + 2px)`,
                                    }}
                                />
                            )}
                        </span>
                    );
                })}
            </div>
        </div>
    );
}
