import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * Holds back links to other pages while a form has unsaved changes. The page
 * shows a dialog when `target` is set and calls `leave` or `stay`.
 */
export function useLeaveWarning(isDirty: boolean) {
    const [target, setTarget] = useState<string | null>(null);
    const leaving = useRef(false);

    useEffect(() => {
        if (!isDirty) {
            return;
        }

        const stopListening = router.on('before', (event) => {
            const { visit } = event.detail;

            if (leaving.current || visit.method !== 'get' || visit.prefetch) {
                return;
            }

            event.preventDefault();
            setTarget(String(visit.url));
        });

        // Closing the tab or typing another address.
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => {
            stopListening();
            window.removeEventListener('beforeunload', warn);
        };
    }, [isDirty]);

    return {
        target,
        stay: () => setTarget(null),
        leave: () => {
            if (target) {
                leaving.current = true;
                setTarget(null);
                router.visit(target);
            }
        },
    };
}
