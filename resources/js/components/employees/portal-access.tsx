import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import PortalAccessController from '@/actions/App/Http/Controllers/Employees/PortalAccessController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import { Section } from '@/components/employees/section';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate } from '@/lib/dates';

export type PortalState = {
    state: 'none' | 'invited' | 'expired' | 'active' | 'disabled' | 'left';
    /** The email they sign in with. */
    email: string | null;
    expires_on: string | null;
    /** Where an invitation can be sent. Null when mail is not set up. */
    contact_email: string | null;
};

/** Invites one employee to the portal, and turns their access on or off. */
export function PortalAccess({
    employee,
    portal,
}: {
    employee: { id: number; name: string };
    portal: PortalState;
}) {
    // Only in memory: the server cannot show the link a second time.
    const [link, setLink] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [removing, setRemoving] = useState(false);
    const { state, email, expires_on, contact_email } = portal;

    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const invite = (byEmail: boolean) =>
        router.post(
            PortalAccessController.invite.url(employee.id),
            { email: byEmail },
            {
                ...options,
                onFlash: ({ portalLink }) => {
                    if (typeof portalLink === 'string') {
                        setLink(portalLink);
                    }
                },
            },
        );
    const enable = (enabled: boolean) =>
        router.patch(
            PortalAccessController.update.url(employee.id),
            { enabled },
            options,
        );
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(link ?? '');
            toast.success('Link copied.');
        } catch {
            toast.error('Could not copy. Select the link and copy it.');
        }
    };

    const canInvite = ['none', 'invited', 'expired'].includes(state);
    const hasLink = link !== null && state === 'invited';

    return (
        <Section
            title="Portal access"
            note="Lets them see their own payslips, attendance and leave, and file leave."
        >
            <div className="grid justify-items-start gap-4 text-sm">
                <p className="wrap-anywhere">
                    {
                        {
                            none: 'Not invited yet.',
                            invited: `Invited. The link works until ${expires_on && formatDate(expires_on)}.`,
                            expired: 'The invitation expired.',
                            active: `On. Signs in as ${email}.`,
                            disabled: `Off. ${email} cannot sign in.`,
                            left: 'Off, because this person left the company.',
                        }[state]
                    }
                </p>
                {hasLink && (
                    <div className="grid w-full gap-2 rounded-lg border border-gold-ink/40 p-3">
                        <p>
                            Send this link to {employee.name} only. It works
                            once, and it is not shown again after you leave this
                            page.
                        </p>
                        <div className="flex gap-2">
                            <Input
                                readOnly
                                aria-label="Invitation link"
                                value={link}
                                onFocus={(event) => event.target.select()}
                            />
                            <Button type="button" onClick={() => void copy()}>
                                Copy
                            </Button>
                        </div>
                    </div>
                )}
                <div className="flex flex-wrap gap-2">
                    {canInvite && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={busy}
                            onClick={() => invite(false)}
                        >
                            {state === 'none'
                                ? 'Create invitation link'
                                : 'Make a new link'}
                        </Button>
                    )}
                    {canInvite && contact_email && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={busy}
                            onClick={() => invite(true)}
                        >
                            Email a new link to {contact_email}
                        </Button>
                    )}
                    {(state === 'invited' || state === 'expired') && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={busy}
                            onClick={() =>
                                router.delete(
                                    PortalAccessController.revoke.url(
                                        employee.id,
                                    ),
                                    options,
                                )
                            }
                        >
                            Cancel invitation
                        </Button>
                    )}
                    {(state === 'active' || state === 'disabled') && (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={busy}
                                onClick={() => enable(state === 'disabled')}
                            >
                                {state === 'disabled'
                                    ? 'Turn on access'
                                    : 'Turn off access'}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                disabled={busy}
                                onClick={() => setRemoving(true)}
                            >
                                Remove login
                            </Button>
                        </>
                    )}
                </div>
            </div>
            <ConfirmDelete
                open={removing}
                onOpenChange={setRemoving}
                name={`the login of ${employee.name}`}
                url={PortalAccessController.destroy.url(employee.id)}
            >
                Use this when they forgot their password or lost their phone,
                then invite them again. Their employee record, attendance and
                leave stay.
            </ConfirmDelete>
        </Section>
    );
}
