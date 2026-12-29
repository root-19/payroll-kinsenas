import { Pencil, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

export function RowActions({
    name,
    onEdit,
    onDelete,
}: {
    name: string;
    onEdit: () => void;
    onDelete: () => void;
}) {
    return (
        <>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="text-muted-foreground"
                aria-label={`Edit ${name}`}
                title="Edit"
                onClick={onEdit}
            >
                <Pencil />
            </Button>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                className="text-muted-foreground hover:text-destructive-foreground"
                aria-label={`Delete ${name}`}
                title="Delete"
                onClick={onDelete}
            >
                <Trash2 />
            </Button>
        </>
    );
}
