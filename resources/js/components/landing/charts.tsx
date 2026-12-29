import type { KeyboardEvent, PointerEvent, ReactNode } from 'react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

export type ChartPoint = { label: string; value: number };

type ChartProps = {
    title: string;
    data: ChartPoint[];
    format: (value: number) => string;
};

type AxisProps = ChartProps & {
    max: number;
    ticks: number[];
    formatTick?: (value: number) => string;
    className?: string;
};

/** Pointer position or arrow keys pick the point the tooltip describes. */
function useActivePoint(count: number) {
    const [active, setActive] = useState<number | null>(null);

    return {
        active,
        handlers: {
            onPointerMove: (event: PointerEvent<HTMLDivElement>) => {
                const box = event.currentTarget.getBoundingClientRect();
                const ratio = (event.clientX - box.left) / box.width;
                setActive(
                    Math.min(count - 1, Math.max(0, Math.floor(ratio * count))),
                );
            },
            onPointerLeave: () => setActive(null),
            onFocus: () => setActive((current) => current ?? count - 1),
            onBlur: () => setActive(null),
            onKeyDown: (event: KeyboardEvent<HTMLDivElement>) => {
                const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];

                if (step) {
                    event.preventDefault();
                    setActive((current) =>
                        Math.min(
                            count - 1,
                            Math.max(0, (current ?? count - 1) + step),
                        ),
                    );
                }
            },
        },
    };
}

const summarise = ({ title, data, format }: ChartProps): string =>
    `${title}. ${data.map(({ label, value }) => `${label} ${format(value)}`).join(', ')}.`;

function Tooltip({
    point,
    position,
    format,
}: {
    point: ChartPoint;
    position: number;
    format: ChartProps['format'];
}) {
    return (
        <div
            className="pointer-events-none absolute -top-2 z-10 rounded-lg border border-line bg-raised px-3 py-2 text-xs whitespace-nowrap shadow-soft"
            style={{
                left: `${position}%`,
                translate: `${-position}% -100%`,
            }}
        >
            <span className="font-semibold tabular-nums">
                {format(point.value)}
            </span>{' '}
            <span className="text-ink-soft">{point.label}</span>
        </div>
    );
}

function Plot({
    chart,
    count,
    children,
}: {
    chart: AxisProps;
    count: number;
    children: (active: number | null) => ReactNode;
}) {
    const { active, handlers } = useActivePoint(count);
    const formatTick = chart.formatTick ?? chart.format;

    return (
        <div className={cn('flex gap-3', chart.className)}>
            <div
                className="relative w-9 shrink-0 text-right text-[11px] text-ink-soft tabular-nums"
                aria-hidden="true"
            >
                {chart.ticks.map((tick) => (
                    <span
                        key={tick}
                        className="absolute right-0 translate-y-1/2"
                        style={{ bottom: `${(tick / chart.max) * 100}%` }}
                    >
                        {formatTick(tick)}
                    </span>
                ))}
            </div>
            <div
                role="img"
                tabIndex={0}
                aria-label={summarise(chart)}
                className="relative flex-1 rounded-sm"
                {...handlers}
            >
                {chart.ticks.map((tick) => (
                    <span
                        key={tick}
                        className="absolute inset-x-0 border-t border-line"
                        style={{ bottom: `${(tick / chart.max) * 100}%` }}
                    />
                ))}
                {children(active)}
                {active !== null && (
                    <Tooltip
                        point={chart.data[active]}
                        position={((active + 0.5) / count) * 100}
                        format={chart.format}
                    />
                )}
            </div>
        </div>
    );
}

function XAxis({ data }: { data: ChartPoint[] }) {
    return (
        <div className="@container mt-2 pl-12" aria-hidden="true">
            <div className="flex text-[11px] text-ink-soft">
                {data.map(({ label }, index) => (
                    <span
                        key={label}
                        className={cn(
                            'flex min-w-0 flex-1 justify-center',
                            data.length > 8 &&
                                index % 2 === 0 &&
                                '@max-sm:invisible',
                        )}
                    >
                        {label}
                    </span>
                ))}
            </div>
        </div>
    );
}

export function ColumnChart(props: AxisProps) {
    const { data, max } = props;

    return (
        <div>
            <Plot chart={props} count={data.length}>
                {(active) => (
                    <div className="absolute inset-0 flex">
                        {data.map(({ label, value }, index) => (
                            <span
                                key={label}
                                className="flex h-full flex-1 items-end justify-center px-[3px]"
                            >
                                <span
                                    className={cn(
                                        'w-full max-w-6 rounded-t-[4px] bg-mark transition-opacity duration-200',
                                        active !== null &&
                                            active !== index &&
                                            'opacity-40',
                                    )}
                                    style={{
                                        height: `${(value / max) * 100}%`,
                                    }}
                                />
                            </span>
                        ))}
                    </div>
                )}
            </Plot>
            <XAxis data={data} />
        </div>
    );
}

export function LineChart(props: AxisProps) {
    const { data, max } = props;
    const x = (index: number) => ((index + 0.5) / data.length) * 100;
    const y = (value: number) => 100 - (value / max) * 100;
    const line = data
        .map(({ value }, index) => `${x(index)},${y(value)}`)
        .join(' ');

    return (
        <div>
            <Plot chart={props} count={data.length}>
                {(active) => {
                    const marker = active ?? data.length - 1;

                    return (
                        <>
                            <svg
                                viewBox="0 0 100 100"
                                preserveAspectRatio="none"
                                className="absolute inset-0 size-full"
                                aria-hidden="true"
                            >
                                <polygon
                                    points={`${x(0)},100 ${line} ${x(data.length - 1)},100`}
                                    className="fill-mark/10"
                                />
                                <polyline
                                    points={line}
                                    fill="none"
                                    className="stroke-mark"
                                    strokeWidth="2"
                                    strokeLinejoin="round"
                                    strokeLinecap="round"
                                    vectorEffect="non-scaling-stroke"
                                />
                            </svg>
                            {active !== null && (
                                <span
                                    className="absolute inset-y-0 w-px bg-ink/30"
                                    style={{ left: `${x(active)}%` }}
                                />
                            )}
                            <span
                                className="absolute size-2.5 -translate-1/2 rounded-full bg-mark ring-2 ring-panel"
                                style={{
                                    left: `${x(marker)}%`,
                                    top: `${y(data[marker].value)}%`,
                                }}
                            />
                        </>
                    );
                }}
            </Plot>
            <XAxis data={data} />
        </div>
    );
}

/** Ranked horizontal bars. Every value is printed, so no tooltip is needed. */
export function BarList({
    data,
    format,
    className,
}: Omit<ChartProps, 'title'> & { className?: string }) {
    const max = Math.max(...data.map(({ value }) => value));

    return (
        <ul className={cn('space-y-3.5', className)}>
            {data.map(({ label, value }) => (
                <li key={label}>
                    <div className="flex justify-between gap-4 text-sm">
                        <span className="text-ink-soft">{label}</span>
                        <span className="font-semibold tabular-nums">
                            {format(value)}
                        </span>
                    </div>
                    <div className="mt-1.5 h-2" aria-hidden="true">
                        <div
                            className="h-full rounded-r-[4px] bg-mark"
                            style={{ width: `${(value / max) * 100}%` }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}

export function DataTable({
    title,
    data,
    format,
    columns,
}: ChartProps & { columns: [string, string] }) {
    return (
        <table className="w-full text-sm">
            <caption className="sr-only">{title}</caption>
            <thead>
                <tr className="text-left text-ink-soft">
                    <th scope="col" className="pb-2 font-medium">
                        {columns[0]}
                    </th>
                    <th scope="col" className="pb-2 text-right font-medium">
                        {columns[1]}
                    </th>
                </tr>
            </thead>
            <tbody>
                {data.map(({ label, value }) => (
                    <tr key={label} className="border-t border-line">
                        <th
                            scope="row"
                            className="py-1.5 text-left font-normal"
                        >
                            {label}
                        </th>
                        <td className="py-1.5 text-right tabular-nums">
                            {format(value)}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
