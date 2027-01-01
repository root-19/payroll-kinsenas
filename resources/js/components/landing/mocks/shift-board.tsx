import { cn } from '@/lib/utils';

type Shift = {
    name: string;
    source: string;
    start: number;
    end: number;
    overtime?: number;
};

/** Hours since midnight. The board runs from 5 AM to 11 PM. */
const OPEN = 5;
const CLOSE = 23;
const marks = [6, 10, 14, 18, 22];

const shifts: Shift[] = [
    {
        name: 'Ramon Dizon',
        source: 'At a work site',
        start: 6,
        end: 14,
        overtime: 2,
    },
    { name: 'Noel Bautista', source: 'At a work site', start: 7, end: 16 },
    { name: 'Grace Uy', source: 'Office network', start: 8, end: 17 },
    { name: 'Tess Aquino', source: 'Office network', start: 9, end: 18 },
    {
        name: 'Liza Manalo',
        source: 'Daily sheet',
        start: 13,
        end: 21,
        overtime: 1,
    },
];

const percent = (hour: number): string =>
    `${((hour - OPEN) / (CLOSE - OPEN)) * 100}%`;

const clock = (hour: number): string =>
    `${hour % 12 || 12} ${hour < 12 ? 'AM' : 'PM'}`;

export function ShiftBoard() {
    return (
        <figure className="rounded-3xl border border-line bg-panel p-5 shadow-soft sm:p-7">
            <figcaption className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-2">
                <span className="font-semibold">Today, sample data</span>
                <span className="flex gap-4 text-[13px] text-ink-soft">
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-[3px] bg-ink/30" />
                        Regular
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-[3px] bg-mark" />
                        Approved overtime
                    </span>
                </span>
            </figcaption>
            <div className="mt-7 sm:pl-36">
                <div
                    className="relative h-5 text-[11px] text-ink-soft"
                    aria-hidden="true"
                >
                    {marks.map((hour) => (
                        <span
                            key={hour}
                            className="absolute -translate-x-1/2 whitespace-nowrap"
                            style={{ left: percent(hour) }}
                        >
                            {clock(hour)}
                        </span>
                    ))}
                </div>
            </div>
            <ul>
                {shifts.map(({ name, source, start, end, overtime = 0 }) => (
                    <li
                        key={name}
                        className="border-t border-line py-3 sm:flex sm:items-center 2xl:py-4"
                    >
                        <span className="flex justify-between sm:block sm:w-36 sm:shrink-0">
                            <span className="text-sm font-semibold">
                                {name}
                            </span>
                            <span className="block text-[13px] text-ink-soft">
                                {source}
                            </span>
                        </span>
                        <span className="relative mt-2 block h-6 flex-1 sm:mt-0 2xl:h-8">
                            <span
                                className={cn(
                                    'absolute inset-y-0 bg-ink/30',
                                    overtime ? 'rounded-l-md' : 'rounded-md',
                                )}
                                style={{
                                    left: percent(start),
                                    right: `calc(100% - ${percent(end)})`,
                                }}
                            />
                            {overtime > 0 && (
                                <span
                                    className="absolute inset-y-0 rounded-r-md bg-mark"
                                    style={{
                                        left: `calc(${percent(end)} + 2px)`,
                                        right: `calc(100% - ${percent(end + overtime)})`,
                                    }}
                                />
                            )}
                            <span className="sr-only">
                                {clock(start)} to {clock(end)}
                                {overtime > 0 &&
                                    `, plus ${overtime} hours approved overtime`}
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
        </figure>
    );
}
