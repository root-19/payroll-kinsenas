import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { useLeaveWarning } from '@/hooks/use-leave-warning';

export function LeaveDialog({
    warning,
    description = 'Your changes to this day will be lost.',
}: {
    warning: ReturnType<typeof useLeaveWarning>;
    description?: string;
}) {
    return (
        <Dialog
            open={warning.target !== null}
            onOpenChange={(open) => !open && warning.stay()}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Leave without saving?</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={warning.leave}
                    >
                        Leave
                    </Button>
                    <Button type="button" onClick={warning.stay}>
                        Keep editing
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
