import { usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { CheckboxField, Field, SelectInput } from '@/components/data/field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { exportMethod } from '@/routes/employees';

export function ExportDialog({ total }: { total: number }) {
    const [open, setOpen] = useState(false);
    const [format, setFormat] = useState('xlsx');
    const [withPrivate, setWithPrivate] = useState(false);
    const [, queryString = ''] = usePage().url.split('?');

    // The list keeps its filters in the URL, and the export reads the same ones.
    const query = Object.fromEntries(new URLSearchParams(queryString));
    const url = exportMethod.url({
        query: { ...query, format, ...(withPrivate && { private: '1' }) },
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setWithPrivate(false);
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" variant="outline" disabled={total === 0}>
                    <Download />
                    Export
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Export employees</DialogTitle>
                    <DialogDescription>
                        {total === 1
                            ? 'The file will have the 1 employee in the current list.'
                            : `The file will have the ${total} employees in the current list, from all pages.`}
                    </DialogDescription>
                </DialogHeader>
                <Field id="export_format" label="File type">
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={format}
                            onValueChange={setFormat}
                            options={[
                                { value: 'xlsx', label: 'Excel (.xlsx)' },
                                { value: 'csv', label: 'CSV' },
                            ]}
                        />
                    )}
                </Field>
                <CheckboxField
                    id="export_private"
                    label="Include salary, government and bank details"
                    hint="The file is not encrypted. Anyone who opens it can read them."
                    checked={withPrivate}
                    onCheckedChange={setWithPrivate}
                />
                <DialogFooter>
                    <DialogClose asChild>
                        <Button type="button" variant="outline">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button asChild>
                        <a href={url} download onClick={() => setOpen(false)}>
                            Download
                        </a>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
