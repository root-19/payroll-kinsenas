/** Chrome's event for installing a web app. Not in the DOM types yet. */
type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

/** How this browser can install the portal. Null when it cannot or already has. */
export type InstallMethod = 'prompt' | 'ios' | null;

let promptEvent: InstallPromptEvent | null = null;
let isInstalled = false;
const listeners = new Set<() => void>();
const changed = () => listeners.forEach((listener) => listener());

// The event can come before the page is drawn, so it is kept from the start.
if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        promptEvent = event as InstallPromptEvent;
        changed();
    });
    window.addEventListener('appinstalled', () => {
        promptEvent = null;
        isInstalled = true;
        changed();
    });
}

export function onInstallChange(listener: () => void) {
    listeners.add(listener);

    return () => void listeners.delete(listener);
}

export function installMethod(): InstallMethod {
    const isOpenAsApp =
        window.matchMedia('(display-mode: standalone)').matches ||
        ('standalone' in navigator && navigator.standalone === true);

    if (isInstalled || isOpenAsApp) {
        return null;
    }

    if (promptEvent !== null) {
        return 'prompt';
    }

    // iPhones have no install button, only the Share menu. An iPad says it is
    // a Mac, but no Mac has a touch screen.
    const isIos =
        /iPhone|iPad|iPod/.test(navigator.userAgent) ||
        (navigator.userAgent.includes('Macintosh') &&
            navigator.maxTouchPoints > 1);

    return isIos ? 'ios' : null;
}

/** Ask the browser to install the portal. The event works only once. */
export async function promptInstall() {
    const event = promptEvent;
    promptEvent = null;

    try {
        await event?.prompt();
        await event?.userChoice;
    } catch {
        // The browser refused; it offers the event again when it is ready.
    }

    changed();
}

export function registerPortalWorker() {
    if ('serviceWorker' in navigator) {
        // Only for the offline page, so the portal works without it.
        navigator.serviceWorker
            .register('/portal-sw.js', { scope: '/portal' })
            .catch(() => undefined);
    }
}
