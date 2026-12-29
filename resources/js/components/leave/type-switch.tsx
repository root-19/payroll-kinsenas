import { Button } from '@/components/ui/button';

/** Shows a long review one leave type at a time. */
export function TypeSwitch({
    types,
    value,
    onChange,
}: {
    types: { id: number; name: string; count: number }[];
    value: number;
    onChange: (id: number) => void;
}) {
    return (
        <div
            role="group"
            aria-label="Leave type"
            className="flex flex-wrap gap-2"
        >
            {types.map(({ id, name, count }) => (
                <Button
                    key={id}
                    type="button"
                    size="sm"
                    variant={id === value ? 'secondary' : 'outline'}
                    aria-pressed={id === value}
                    onClick={() => onChange(id)}
                >
                    {name}
                    <span className="font-normal text-muted-foreground tabular-nums">
                        {count}
                    </span>
                </Button>
            ))}
        </div>
    );
}
