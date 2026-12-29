/** Pending stands out because it waits for the reader. */
export function LeaveStatusText({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    if (status === 'pending') {
        return <span className="font-medium text-gold-ink">{label}</span>;
    }

    return status === 'approved' ? (
        label
    ) : (
        <span className="text-muted-foreground">{label}</span>
    );
}
