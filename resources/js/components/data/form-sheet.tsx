import type { ReactNode, SubmitEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { useReturnFocus } from '@/hooks/use-return-focus';

/**
 * Side panel for adding and editing. The content unmounts when it closes, so a
 * form component rendered inside starts fresh every time.
 */
export function FormSheet({
    open,
    onOpenChange,
    title,
    description,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    children: ReactNode;
}) {
    const returnFocus = useReturnFocus();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                className="w-full gap-0 sm:max-w-lg"
                {...returnFocus}
                {...(description ? {} : { 'aria-describedby': undefined })}
            >
                <SheetHeader className="border-b px-5 py-4 pr-12">
                    <SheetTitle>{title}</SheetTitle>
                    {description && (
                        <SheetDescription>{description}</SheetDescription>
                    )}
                </SheetHeader>
                {children}
            </SheetContent>
        </Sheet>
    );
}

/** The form inside a FormSheet: scrolling fields with the buttons below them. */
export function SheetForm({
    onSubmit,
    processing,
    submitLabel = 'Save',
    children,
}: {
    onSubmit: (form: HTMLFormElement) => void;
    processing: boolean;
    submitLabel?: string;
    children: ReactNode;
}) {
    return (
        <form
            noValidate
            className="flex min-h-0 flex-1 flex-col"
            onSubmit={(event: SubmitEvent<HTMLFormElement>) => {
                event.preventDefault();
                onSubmit(event.currentTarget);
            }}
        >
            <div className="flex flex-1 flex-col gap-5 overflow-y-auto px-5 py-5">
                {children}
            </div>
            <SheetFooter className="flex-row justify-end border-t px-5 py-4">
                <SheetClose asChild>
                    <Button type="button" variant="outline">
                        Cancel
                    </Button>
                </SheetClose>
                <Button type="submit" disabled={processing}>
                    {processing && <Spinner />}
                    {submitLabel}
                </Button>
            </SheetFooter>
        </form>
    );
}

/** After a failed save, move the keyboard focus to the first wrong field. */
export function focusFirstError(form: HTMLElement): void {
    // Wait for the errors to render.
    setTimeout(() => {
        form.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, 50);
}
