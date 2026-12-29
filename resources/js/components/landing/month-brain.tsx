import { useId } from 'react';
import { cn } from '@/lib/utils';

/** Finer folds than the logo has room for. */
const folds = [
    'M14.5 8.3h-1.2a2.5 2.5 0 0 1-2.5-2.5',
    'M7.5 5.6a2.7 2.7 0 0 0 1 2.7',
    'M4.7 9.6a3.3 3.3 0 0 1 4.2 1.3 2.4 2.4 0 0 0 2.1 1.1',
    'M14.5 14h-1.8a2.3 2.3 0 0 0-2.3 2.3',
    'M2.9 15.3a3.5 3.5 0 0 1 4.6-.4 2.8 2.8 0 0 1 .8 3.3',
    'M14.5 19.6h-.9a2.9 2.9 0 0 0-2.7 1.8 2.6 2.6 0 0 1-2.4 1.6H7.9',
    'M4.1 19.2a2.6 2.6 0 0 0 1.6 2',
    'M14.5 24.7h-.8a2.4 2.4 0 0 0-2.4 2.2',
    'M8.1 26.9a2.6 2.6 0 0 1 .7-1.7',
];

/** Rows of the second half of the month, shaped to fit the half circle. */
const weeks = [
    [16],
    [17, 18],
    [19, 20, 21],
    [22, 23, 24],
    [25, 26, 27],
    [28, 29],
    [30],
];

/**
 * The logo as a picture of the month: the first half done, in gold, and the
 * days left until the payday on the 30th.
 */
export function MonthBrain({ className }: { className?: string }) {
    const id = useId();
    const goldId = `${id}gold`;
    const foldsId = `${id}folds`;

    return (
        <svg
            viewBox="0.6 2 28.6 28"
            fill="none"
            aria-hidden="true"
            className={cn('month-brain', className)}
        >
            <linearGradient id={goldId} x1="0" y1="0.1" x2="1" y2="0.9">
                <stop style={{ stopColor: 'var(--k-gold-from)' }} />
                <stop offset="0.5" style={{ stopColor: 'var(--k-gold-via)' }} />
                <stop offset="1" style={{ stopColor: 'var(--k-gold-to)' }} />
            </linearGradient>
            <mask id={foldsId}>
                <path d="M0 0h32v32H0Z" fill="#fff" />
                {folds.map((fold, index) => (
                    <path
                        key={fold}
                        d={fold}
                        pathLength="1"
                        className="month-brain-fold"
                        style={{ animationDelay: `${index * 70}ms` }}
                        stroke="#000"
                        strokeWidth="0.8"
                        strokeLinecap="round"
                    />
                ))}
            </mask>
            <path
                d="M14.5 5.4a3 3 0 0 0-5.7-1.1 3.7 3.7 0 0 0-4.4 4.6 4.1 4.1 0 0 0-1.9 6.4 4.3 4.3 0 0 0 1.2 6.8 4 4 0 0 0 4.3 5 3.5 3.5 0 0 0 6.5-1Z"
                fill={`url(#${goldId})`}
                mask={`url(#${foldsId})`}
            />
            <path
                d="M17.6 3.4a12.7 12.7 0 0 1 0 25.2Z"
                stroke="currentColor"
                strokeWidth="0.32"
                strokeLinejoin="round"
            />
            {weeks.map((days, week) =>
                days.map((day, column) => {
                    const x = 20 + column * 3.35;
                    const y = 6.7 + week * 3.1;
                    const isPayday = day === 30;

                    return (
                        <g
                            key={day}
                            className="month-brain-day"
                            style={{
                                animationDelay: `${300 + (day - 16) * 45}ms`,
                            }}
                        >
                            {isPayday && (
                                <circle
                                    cx={x}
                                    cy={y}
                                    r="1.45"
                                    fill={`url(#${goldId})`}
                                />
                            )}
                            <text
                                x={x}
                                y={y + 0.5}
                                textAnchor="middle"
                                fontSize="1.4"
                                fontWeight={isPayday ? 700 : 500}
                                fill={isPayday ? '#0b0b0b' : 'currentColor'}
                                fillOpacity={isPayday ? 1 : 0.72}
                            >
                                {day}
                            </text>
                        </g>
                    );
                }),
            )}
        </svg>
    );
}
