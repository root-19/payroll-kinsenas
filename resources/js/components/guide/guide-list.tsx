import { Check } from 'lucide-react';
import { FormSheet } from '@/components/data/form-sheet';
import { Button } from '@/components/ui/button';
import { guidesFor } from '@/content/guides';
import type { GuideProgress } from '@/lib/guide-progress';

/** All guides, with what is done and where each one was left. */
export default function GuideList({
    isOpen,
    isEmployee,
    hasCompany,
    progress,
    onOpenChange,
    onStart,
}: {
    isOpen: boolean;
    isEmployee: boolean;
    hasCompany: boolean;
    progress: GuideProgress;
    onOpenChange: (isOpen: boolean) => void;
    onStart: (guideId: string, stepId?: string) => void;
}) {
    const guides = guidesFor(isEmployee);
    const doneCount = guides.filter(({ id }) =>
        progress.done.includes(id),
    ).length;

    return (
        <FormSheet
            open={isOpen}
            onOpenChange={onOpenChange}
            title="Guide"
            description={
                isEmployee
                    ? 'Short tours of the portal. Nothing is sent for you.'
                    : 'Short tours on the real pages. Nothing is saved or sent for you.'
            }
        >
            <div data-guide className="flex-1 overflow-y-auto">
                <p className="border-b px-5 py-3 text-sm text-muted-foreground">
                    {doneCount} of {guides.length} done
                </p>
                <ul className="divide-y">
                    {guides.map(
                        ({ id, title, summary, steps, needsCompany }) => {
                            const isDone = progress.done.includes(id);
                            const at = steps.findIndex(
                                (step) => step.id === progress.at[id],
                            );
                            const isStarted = at > 0;
                            const isLocked =
                                needsCompany === true && !hasCompany;

                            return (
                                <li
                                    key={id}
                                    className="grid gap-x-4 gap-y-2 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                                >
                                    <div>
                                        <h3 className="flex items-center gap-2 font-medium">
                                            {title}
                                            {isDone && (
                                                <span className="inline-flex items-center gap-1 text-sm font-normal text-gold-ink">
                                                    <Check
                                                        className="size-4"
                                                        aria-hidden="true"
                                                    />
                                                    Done
                                                </span>
                                            )}
                                        </h3>
                                        <p className="mt-0.5 text-sm text-muted-foreground">
                                            {isLocked
                                                ? 'Opens after you save the company profile in Start here.'
                                                : summary}
                                        </p>
                                        {isStarted && (
                                            <p className="mt-0.5 text-sm text-gold-ink">
                                                You are at step {at + 1} of{' '}
                                                {steps.length}.
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {isStarted && !isLocked && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                aria-label={`Continue: ${title}`}
                                                onClick={() =>
                                                    onStart(id, steps[at].id)
                                                }
                                            >
                                                Continue
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant={
                                                isStarted ? 'ghost' : 'outline'
                                            }
                                            disabled={isLocked}
                                            aria-label={`${isStarted || isDone ? 'Start again' : 'Start'}: ${title}`}
                                            onClick={() => onStart(id)}
                                        >
                                            {isStarted || isDone
                                                ? 'Start again'
                                                : 'Start'}
                                        </Button>
                                    </div>
                                </li>
                            );
                        },
                    )}
                </ul>
            </div>
        </FormSheet>
    );
}
