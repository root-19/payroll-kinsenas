import { useSyncExternalStore } from 'react';

export type GuideProgress = {
    done: string[];
    /** The step each started guide is at. */
    at: Record<string, string>;
    /** The first guide was offered once. */
    offered: boolean;
};

/** The guide that runs in this tab. */
export type RunningGuide = {
    guide: string;
    step: string;
    /** Real addresses of pages with an id in them, to be able to go back. */
    urls: Record<string, string>;
};

const EMPTY: GuideProgress = { done: [], at: {}, offered: false };
const NOBODY: GuideProgress = { ...EMPTY, offered: true };

const listeners = new Set<() => void>();
const parsed = new Map<string, { raw: string | null; value: unknown }>();
// Browsers can refuse storage. The guides then work without remembering.
const fallback = new Map<string, string>();

const progressKey = (userId: number) => `kinsena:guides:${userId}`;
const runningKey = (userId: number) => `kinsena:guide:${userId}`;

function read<T>(storage: () => Storage, key: string, empty: T): T {
    let raw: string | null = fallback.get(key) ?? null;

    try {
        raw ??= storage().getItem(key);
    } catch {
        // Not allowed.
    }

    const known = parsed.get(key);

    // The same object as long as nothing changed, as React needs.
    if (known && known.raw === raw) {
        return known.value as T;
    }

    let value = empty;

    try {
        value = raw === null ? empty : (JSON.parse(raw) as T);
    } catch {
        // Damaged: start over.
    }

    parsed.set(key, { raw, value });

    return value;
}

function write(storage: () => Storage, key: string, value: unknown): void {
    const raw = value === null ? null : JSON.stringify(value);

    try {
        if (raw === null) {
            storage().removeItem(key);
        } else {
            storage().setItem(key, raw);
        }
        fallback.delete(key);
    } catch {
        if (raw === null) {
            fallback.delete(key);
        } else {
            fallback.set(key, raw);
        }
    }

    listeners.forEach((listener) => listener());
}

const local = () => window.localStorage;
const session = () => window.sessionStorage;

export const getProgress = (userId: number): GuideProgress => ({
    ...EMPTY,
    ...read(local, progressKey(userId), EMPTY),
});

export const changeProgress = (
    userId: number,
    changes: Partial<GuideProgress>,
): void =>
    write(local, progressKey(userId), { ...getProgress(userId), ...changes });

export const getRunning = (userId: number): RunningGuide | null =>
    read<RunningGuide | null>(session, runningKey(userId), null);

export const setRunning = (
    userId: number,
    running: RunningGuide | null,
): void => write(session, runningKey(userId), running);

function subscribe(listener: () => void) {
    listeners.add(listener);
    window.addEventListener('storage', listener);

    return () => {
        listeners.delete(listener);
        window.removeEventListener('storage', listener);
    };
}

export const useGuideProgress = (userId: number): GuideProgress =>
    useSyncExternalStore(
        subscribe,
        () => read(local, progressKey(userId), EMPTY),
        () => NOBODY,
    );

export const useRunningGuide = (userId: number): RunningGuide | null =>
    useSyncExternalStore(
        subscribe,
        () => getRunning(userId),
        () => null,
    );
