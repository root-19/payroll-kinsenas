import { usePage } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    changeProgress,
    setRunning,
    useGuideProgress,
    useRunningGuide,
} from '@/lib/guide-progress';

const GuideList = lazy(() => import('@/components/guide/guide-list'));

/** The Guide button in the header, with everything the guides need. */
export function GuideButton() {
    const user = usePage().props.auth.user;

    return user ? <Guides userId={user.id} /> : null;
}

function Guides({ userId }: { userId: number }) {
    const { company, portalUser } = usePage().props;
    const isEmployee = portalUser !== null;
    const progress = useGuideProgress(userId);
    const running = useRunningGuide(userId);
    const [isOpen, setIsOpen] = useState(false);
    // Load the list only after it is asked for.
    const [wasOpened, setWasOpened] = useState(false);
    const [finished, setFinished] = useState<string | null>(null);
    const guideId = running?.guide;

    const openList = () => {
        // The list and a running guide do not go together.
        setRunning(userId, null);
        setFinished(null);
        setWasOpened(true);
        setIsOpen(true);
    };

    const start = (guide: string, step = '') => {
        setIsOpen(false);
        setFinished(null);
        changeProgress(userId, { offered: true });
        setRunning(userId, { guide, step, urls: {} });
    };

    useEffect(() => {
        if (!guideId) {
            return;
        }

        let isGone = false;
        let stop: (() => void) | undefined;

        import('@/components/guide/run-guide').then(
            ({ runGuide }) => {
                if (!isGone) {
                    stop = runGuide({
                        userId,
                        guideId,
                        isEmployee,
                        onFinish: setFinished,
                        onOpenGuide: (guide) => {
                            setRunning(userId, { guide, step: '', urls: {} });
                        },
                    });
                }
            },
            () => {
                setRunning(userId, null);
                toast.error('The guide could not load. Try again.');
            },
        );

        return () => {
            isGone = true;
            stop?.();
        };
    }, [userId, guideId, isEmployee]);

    const isOffered =
        !isEmployee && !progress.offered && !running && !isOpen && !finished;

    return (
        <>
            <Button
                id="guide-button"
                type="button"
                variant="ghost"
                size="sm"
                onClick={openList}
            >
                <BookOpen />
                Guide
            </Button>
            {wasOpened && (
                <Suspense>
                    <GuideList
                        isOpen={isOpen}
                        isEmployee={isEmployee}
                        hasCompany={company !== null}
                        progress={progress}
                        onOpenChange={setIsOpen}
                        onStart={start}
                    />
                </Suspense>
            )}
            {isOffered && (
                <Note
                    title="New to Kinsena?"
                    action="Start the guide"
                    onAction={() => start('start')}
                    dismiss="Not now"
                    onDismiss={() => changeProgress(userId, { offered: true })}
                >
                    A short guide shows how to set up your company, step by
                    step. You can also open it later from Guide at the top.
                </Note>
            )}
            {finished && !running && !isOpen && (
                <Note
                    title="Guide finished"
                    action="See all guides"
                    onAction={openList}
                    dismiss="Close"
                    onDismiss={() => setFinished(null)}
                >
                    Choose the next one, or come back to it later.
                </Note>
            )}
        </>
    );
}

/** A small card in the corner that blocks nothing. */
function Note({
    title,
    children,
    action,
    onAction,
    dismiss,
    onDismiss,
}: {
    title: string;
    children: string;
    action: string;
    onAction: () => void;
    dismiss: string;
    onDismiss: () => void;
}) {
    return (
        <section
            aria-label={title}
            data-guide
            className="guide-note fixed z-40 grid gap-3 rounded-lg border border-gold-ink/50 bg-popover p-4 text-sm text-popover-foreground shadow-lg print:hidden"
        >
            <div role="status" className="grid gap-1">
                <p className="font-medium">{title}</p>
                <p className="text-muted-foreground">{children}</p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button type="button" size="sm" onClick={onAction}>
                    {action}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={onDismiss}
                >
                    {dismiss}
                </Button>
            </div>
        </section>
    );
}
