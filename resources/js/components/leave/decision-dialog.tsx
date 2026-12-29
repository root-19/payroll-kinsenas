import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Field } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { textareaClass } from '@/components/leave/textarea';

/** Confirms a decision on a request, with a note where one is useful. */
export function DecisionDialog({
    open,
    onOpenChange,
    title,
    children,
    url,
    submitLabel,
    note,
    pastLimit = false,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    children: ReactNode;
    url: string;
    submitLabel: string;
    note?: { label: string; optional?: boolean };
    pastLimit?: boolean;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{children}</DialogDescription>
                </DialogHeader>
                <DecisionForm
                    {...{ url, submitLabel, note, pastLimit }}
                    onDone={() => onOpenChange(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

function DecisionForm({
    url,
    submitLabel,
    note,
    pastLimit,
    onDone,
}: {
    url: string;
    submitLabel: string;
    note?: { label: string; optional?: boolean };
    pastLimit: boolean;
    onDone: () => void;
}) {
    const form = useForm({ note: '', past_limit: pastLimit });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <form
            noValidate
            className="grid gap-5"
            onSubmit={(event) => {
                event.preventDefault();
                const element = event.currentTarget;

                form.post(url, {
                    preserveScroll: true,
                    onSuccess: onDone,
                    onError: () => focusFirstError(element),
                });
            }}
        >
            {note && (
                <Field
                    id="note"
                    label={note.label}
                    optional={note.optional}
                    error={errors.note}
                >
                    {(control) => (
                        <textarea
                            {...control}
                            rows={3}
                            maxLength={500}
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            className={textareaClass}
                        />
                    )}
                </Field>
            )}
            <InputError
                message={errors.status ?? errors.past_limit}
                role="alert"
            />
            <DialogFooter>
                <DialogClose asChild>
                    <Button type="button" variant="outline">
                        Go back
                    </Button>
                </DialogClose>
                <Button type="submit" disabled={form.processing}>
                    {form.processing && <Spinner />}
                    {submitLabel}
                </Button>
            </DialogFooter>
        </form>
    );
}
