import { useCallback, useLayoutEffect, useSyncExternalStore } from 'react';

export type LandingTheme = 'dark' | 'light';

/**
 * Theme for the marketing pages only. It has its own storage key, so it never
 * touches the appearance setting the signed-in app uses. Dark is the default.
 */
const STORAGE_KEY = 'landing-theme';
const listeners = new Set<() => void>();

const readTheme = (): LandingTheme =>
    document.documentElement.dataset.landingTheme === 'light'
        ? 'light'
        : 'dark';

const applyTheme = (theme: LandingTheme): void => {
    if (theme === 'light') {
        document.documentElement.dataset.landingTheme = 'light';
    } else {
        delete document.documentElement.dataset.landingTheme;
    }

    listeners.forEach((listener) => listener());
};

const subscribe = (listener: () => void) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

const useIsomorphicLayoutEffect =
    typeof window === 'undefined' ? () => {} : useLayoutEffect;

export function useLandingTheme() {
    const theme = useSyncExternalStore<LandingTheme>(
        subscribe,
        readTheme,
        () => 'dark',
    );

    // The Blade head script covers full page loads. This covers arriving here
    // through a client-side Inertia visit.
    useIsomorphicLayoutEffect(() => {
        if (localStorage.getItem(STORAGE_KEY) === 'light') {
            applyTheme('light');
        }
    }, []);

    const toggleTheme = useCallback(() => {
        const next = readTheme() === 'light' ? 'dark' : 'light';
        localStorage.setItem(STORAGE_KEY, next);
        applyTheme(next);
    }, []);

    return { theme, toggleTheme } as const;
}
