export function StatusText({ active }: { active: boolean }) {
    return active ? (
        'Active'
    ) : (
        <span className="text-muted-foreground">Inactive</span>
    );
}
