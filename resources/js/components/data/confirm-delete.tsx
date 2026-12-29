import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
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
import { useReturnFocus } from '@/hooks/use-return-focus';

/** Asks before deleting. The server answers with a toast either way. */
export function ConfirmDelete({
    open,
    onOpenChange,
    name,
    url,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    name: string;
    url: string;
    children?: ReactNode;
}) {
    const [processing, setProcessing] = useState(false);
    const returnFocus = useReturnFocus();

    const destroy = () => {
        router.delete(url, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md" {...returnFocus}>
                <DialogHeader>
                    <DialogTitle className="pr-6 leading-snug wrap-anywhere">
                        Delete {name}?
                    </DialogTitle>
                    <DialogDescription>
                        {children ?? 'You cannot undo this.'}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={processing}
                        onClick={destroy}
                    >
                        {processing && <Spinner />}
                        Delete
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
