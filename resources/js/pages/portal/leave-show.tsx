import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Page } from '@/components/data/page';
import { LeaveStatusText } from '@/components/leave/leave-status';
import { Detail, Details } from '@/components/portal/details';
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
import { toast } from 'sonner';
import { formatDate } from '@/lib/dates';
import { formatLeaveDates, formatLeaveDays } from '@/lib/leave';
import { attachment, cancel, index } from '@/routes/portal/leave';
import type { LeaveRow } from './leave';

type Props = {
    request: LeaveRow & {
        reason: string | null;
        attachment_name: string | null;
        filed_on: string | null;
        decided_on: string | null;
        decision_note: string | null;
    };
};

export default function PortalLeaveRequest({ request }: Props) {
    const [asking, setAsking] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    return (
        <>
            <Head title={`${request.type} request`} />
            <Page
                title={request.type}
                description={formatLeaveDates(request)}
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={index()}>All requests</Link>
                        </Button>
                        {request.can_cancel && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAsking(true)}
                            >
                                Cancel request
                            </Button>
                        )}
                    </>
                }
            >
                <div className="rounded-lg border bg-card p-5">
                    <Details>
                        <Detail label="Status">
                            <LeaveStatusText
                                status={request.status}
                                label={request.status_label}
                            />
                        </Detail>
                        <Detail label="Length">
                            {formatLeaveDays(request.days)},{' '}
                            {request.is_paid ? 'paid' : 'unpaid'}
                        </Detail>
                        <Detail label="Filed on">
                            {request.filed_on && formatDate(request.filed_on)}
                        </Detail>
                        {request.decided_on && (
                            <Detail label={`${request.status_label} on`}>
                                {formatDate(request.decided_on)}
                            </Detail>
                        )}
                        {request.decision_note && (
                            <Detail label="Note from your company">
                                {request.decision_note}
                            </Detail>
                        )}
                        <Detail label="Reason">
                            {request.reason || 'None given'}
                        </Detail>
                        {request.attachment_name && (
                            <Detail label="Attachment">
                                <a
                                    href={attachment.url(request.id)}
                                    className="underline underline-offset-4"
                                >
                                    {request.attachment_name}
                                </a>
                            </Detail>
                        )}
                    </Details>
                </div>
                {request.status === 'approved' && (
                    <p className="text-sm text-muted-foreground">
                        To change or cancel approved leave, ask your HR contact.
                    </p>
                )}
            </Page>
            <Dialog open={asking} onOpenChange={setAsking}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Cancel this request?</DialogTitle>
                        <DialogDescription>
                            You can file the same dates again later.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Keep it
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={cancelling}
                            onClick={() =>
                                router.post(
                                    cancel.url(request.id),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setCancelling(true),
                                        onError: ({ status }) =>
                                            toast.error(status),
                                        onFinish: () => {
                                            setCancelling(false);
                                            setAsking(false);
                                        },
                                    },
                                )
                            }
                        >
                            {cancelling && <Spinner />}
                            Cancel request
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
