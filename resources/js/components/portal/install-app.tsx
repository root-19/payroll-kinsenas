import { Head } from '@inertiajs/react';
import { Download, X } from 'lucide-react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    installMethod,
    onInstallChange,
    promptInstall,
    registerPortalWorker,
} from '@/lib/install-app';

const HIDDEN_KEY = 'portal-install-hidden';

function wasHidden() {
    try {
        return localStorage.getItem(HIDDEN_KEY) === '1';
    } catch {
        return false;
    }
}

/**
 * How to install the portal here. The menu and the bar share the steps for
 * iPhones, which have to be done by hand.
 */
export function useInstallApp() {
    const method = useSyncExternalStore(
        onInstallChange,
        installMethod,
        () => null,
    );
    const [showsSteps, setShowsSteps] = useState(false);

    return {
        canInstall: method !== null,
        install: () =>
            method === 'ios' ? setShowsSteps(true) : void promptInstall(),
        showsSteps,
        setShowsSteps,
    };
}

type InstallApp = ReturnType<typeof useInstallApp>;

/** What makes the portal an app, for the portal only and not the owner pages. */
export function PortalAppHead() {
    useEffect(registerPortalWorker, []);

    return (
        <Head>
            <link
                head-key="manifest"
                rel="manifest"
                href="/portal-manifest.json"
            />
            <meta
                head-key="apple-title"
                name="apple-mobile-web-app-title"
                content="Kinsena"
            />
        </Head>
    );
}

export function InstallBar({ app }: { app: InstallApp }) {
    const [isHidden, setIsHidden] = useState(wasHidden);

    const hide = () => {
        setIsHidden(true);

        try {
            localStorage.setItem(HIDDEN_KEY, '1');
        } catch {
            // It comes back on the next visit.
        }
    };

    return (
        <>
            {app.canInstall && !isHidden && (
                <div className="flex items-center gap-3 border-b px-4 py-2.5 md:px-6">
                    <p className="min-w-0 flex-1 text-sm">
                        Put the portal on your home screen.
                    </p>
                    <Button type="button" size="sm" onClick={app.install}>
                        <Download />
                        Install
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        onClick={hide}
                        aria-label="Hide this"
                    >
                        <X />
                    </Button>
                </div>
            )}
            <Dialog open={app.showsSteps} onOpenChange={app.setShowsSteps}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Install on iPhone or iPad</DialogTitle>
                        <DialogDescription>
                            Your browser does this from its own menu.
                        </DialogDescription>
                    </DialogHeader>
                    <ol className="list-decimal space-y-2 pl-5 text-sm">
                        <li>Tap the Share button of your browser.</li>
                        <li>Choose Add to Home Screen.</li>
                        <li>Tap Add. Kinsena is now with your other apps.</li>
                    </ol>
                </DialogContent>
            </Dialog>
        </>
    );
}
