import { m, useInView, useReducedMotion } from 'framer-motion';
import type { ReactNode } from 'react';
import { useLayoutEffect, useRef, useState } from 'react';

const useIsomorphicLayoutEffect =
    typeof window === 'undefined' ? () => {} : useLayoutEffect;

/**
 * Fades content in as it scrolls into view. The server renders it visible;
 * only blocks still below the fold once JavaScript runs are hidden first, so
 * nothing depends on JavaScript to be readable.
 */
export function Reveal({
    children,
    className,
    delay = 0,
}: {
    children: ReactNode;
    className?: string;
    delay?: number;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const inView = useInView(ref, { once: true, margin: '0px 0px -8% 0px' });
    const reduceMotion = useReducedMotion();
    const [armed, setArmed] = useState(false);

    useIsomorphicLayoutEffect(() => {
        const top = ref.current?.getBoundingClientRect().top ?? 0;

        if (!reduceMotion && top > window.innerHeight) {
            setArmed(true);
        }
    }, [reduceMotion]);

    const hidden = armed && !inView;

    return (
        <m.div
            ref={ref}
            className={className}
            initial={false}
            animate={hidden ? { opacity: 0, y: 24 } : { opacity: 1, y: 0 }}
            transition={
                hidden
                    ? { duration: 0 }
                    : { duration: 0.6, delay, ease: [0.22, 1, 0.36, 1] }
            }
        >
            {children}
        </m.div>
    );
}
