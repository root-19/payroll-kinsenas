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
import { exportMethod } from '@/routes/reports';

/** Downloads the report as it is on screen, with every page of the list. */
export function ExportDialog({
    report,
    title,
    total,
    hasNumbers,
}: {
    report: string;
    title: string;
    total: number;
    /** The report has government numbers, which are masked unless asked for. */
    hasNumbers: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [format, setFormat] = useState('pdf');
    const [numbers, setNumbers] = useState(false);
    const query = Object.fromEntries(
        new URLSearchParams(usePage().url.split('?')[1] ?? ''),
    );
    delete query.page;

    const url = exportMethod.url(report, {
        query: { ...query, format, ...(numbers && { numbers: '1' }) },
    });

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setNumbers(false);
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" disabled={total === 0}>
                    <Download />
                    Export
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Export {title}</DialogTitle>
                    <DialogDescription>
                        {total === 1 ? '1 row' : `${total} rows`}, from all
                        pages, with the period and filters on screen.
                    </DialogDescription>
                </DialogHeader>
                <Field id="report_format" label="File type">
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={format}
                            onValueChange={setFormat}
                            options={[
                                { value: 'pdf', label: 'PDF' },
                                { value: 'xlsx', label: 'Excel (.xlsx)' },
                                { value: 'csv', label: 'CSV' },
                            ]}
                        />
                    )}
                </Field>
                {hasNumbers && (
                    <CheckboxField
                        id="report_numbers"
                        label="Show government numbers in full"
                        hint="Otherwise only the last four digits are in the file."
                        checked={numbers}
                        onCheckedChange={setNumbers}
                    />
                )}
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
