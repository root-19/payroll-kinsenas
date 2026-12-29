import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { SetupStep } from './types';

/** Company setup in order, with the next step. Gone once all are done. */
export function SetupProgress({ steps }: { steps: SetupStep[] }) {
    const done = steps.filter((step) => step.done).length;
    const next = steps.find((step) => !step.done);

    if (!next) {
        return null;
    }

    const hasCompany = steps[0].done;

    return (
        <section
            aria-label="Company setup"
            className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl border px-4 py-3 text-sm sm:px-5"
        >
            <p>
                <span className="font-semibold">
                    Setup, {done} of {steps.length} done.
                </span>{' '}
                <span className="text-muted-foreground">
                    {hasCompany
                        ? `Next: ${next.label}`
                        : 'Save your company profile first. It opens the other steps.'}
                </span>
            </p>
            <div aria-hidden="true" className="flex min-w-40 flex-1 gap-1">
                {steps.map((step) => (
                    <span
                        key={step.key}
                        title={step.label}
                        className={cn(
                            'h-1.5 flex-1 rounded-full',
                            step.done ? 'bg-mark' : 'bg-foreground/15',
                        )}
                    />
                ))}
            </div>
            <Button
                asChild
                size="sm"
                variant={hasCompany ? 'outline' : 'default'}
            >
                <Link href={next.href}>{next.action}</Link>
            </Button>
        </section>
    );
}
