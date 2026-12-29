import type { SVGAttributes } from 'react';
import { useId } from 'react';
import { cn } from '@/lib/utils';

/** Half a brain in gold, beside the half of the month that is still open. */
export function KinsenaMark(props: SVGAttributes<SVGElement>) {
    const id = useId();
    const gradientId = `${id}gold`;
    const foldsId = `${id}folds`;

    return (
        <svg viewBox="0 0 32 32" fill="none" aria-hidden="true" {...props}>
            <linearGradient id={gradientId} x1="0" y1="0.1" x2="1" y2="0.9">
                <stop style={{ stopColor: 'var(--k-gold-from)' }} />
                <stop offset="0.5" style={{ stopColor: 'var(--k-gold-via)' }} />
                <stop offset="1" style={{ stopColor: 'var(--k-gold-to)' }} />
            </linearGradient>
            {/* The folds are cut out, so any background shows through. */}
            <mask id={foldsId}>
                <path d="M0 0h32v32H0Z" fill="#fff" />
                <path
                    d="M14.5 10.6h-1.6a2.6 2.6 0 0 1-2.6-2.6M5.6 13.4a3.6 3.6 0 0 1 4.9 2.2M14.5 19.6h-1.8a2.8 2.8 0 0 0-2.8 2.8"
                    stroke="#000"
                    strokeWidth="1.7"
                    strokeLinecap="round"
                />
            </mask>
            <path
                d="M14.5 5.4a3 3 0 0 0-5.7-1.1 3.7 3.7 0 0 0-4.4 4.6 4.1 4.1 0 0 0-1.9 6.4 4.3 4.3 0 0 0 1.2 6.8 4 4 0 0 0 4.3 5 3.5 3.5 0 0 0 6.5-1Z"
                fill={`url(#${gradientId})`}
                mask={`url(#${foldsId})`}
            />
            <path
                d="M18.5 4.2a12 12 0 0 1 0 23.6Z"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinejoin="round"
            />
        </svg>
    );
}

export function Logo({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-2.5 text-lg font-semibold tracking-[-0.03em] text-ink',
                className,
            )}
        >
            <KinsenaMark className="size-7" />
            Kinsena
        </span>
    );
}
