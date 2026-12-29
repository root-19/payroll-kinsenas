import { useState } from 'react';
import EmployeePhoneController from '@/actions/App/Http/Controllers/Employees/EmployeePhoneController';
import { ConfirmDelete } from '@/components/data/confirm-delete';
import { Section } from '@/components/employees/section';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/dates';

export type ClockPhoneState = {
    phone: { name: string; added_on: string; isUsable: boolean } | null;
    /** Whether the company uses the time clock now. */
    isOn: boolean;
};

/** Shows the phone an employee times in with, and lets the owner remove it. */
export function ClockPhone({
    employee,
    timeClock: { phone, isOn },
}: {
    employee: { id: number; name: string };
    timeClock: ClockPhoneState;
}) {
    const [removing, setRemoving] = useState(false);

    if (phone === null && !isOn) {
        return null;
    }

    return (
        <Section
            title="Time clock phone"
            note="The one phone they can time in and out with."
        >
            <div className="grid justify-items-start gap-4 text-sm">
                <p>
                    {phone === null
                        ? 'None yet. They register it on the home page of the portal.'
                        : `${phone.name}, registered ${formatDate(phone.added_on)}.`}
                    {phone?.isUsable === false &&
                        ' The employee deleted its passkey, so it no longer works. Remove it to let them register again.'}
                </p>
                {phone && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setRemoving(true)}
                    >
                        Remove phone
                    </Button>
                )}
            </div>
            <ConfirmDelete
                open={removing}
                onOpenChange={setRemoving}
                name={`the phone of ${employee.name}`}
                url={EmployeePhoneController.destroy.url(employee.id)}
            >
                Use this when they lost or changed their phone. They can then
                register another one. Their earlier times stay.
            </ConfirmDelete>
        </Section>
    );
}
