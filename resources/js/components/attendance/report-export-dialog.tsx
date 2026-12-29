import { Download } from 'lucide-react';
import { useState } from 'react';
import { Field, SelectInput } from '@/components/data/field';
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
import { formatRange } from '@/lib/dates';
import { exportMethod } from '@/routes/attendance/reports';
import type { ListFilters, ReportPeriod } from '@/types';

export function ReportExportDialog({
    total,
    period,
    filters,
}: {
    total: number;
    period: ReportPeriod;
    filters: ListFilters;
}) {
    const [open, setOpen] = useState(false);
    const [content, setContent] = useState('totals');
    const [format, setFormat] = useState('xlsx');

    const url = exportMethod.url({
        query: {
            from: period.start,
            to: period.end,
            format,
            ...(filters.search && { search: filters.search }),
            ...(filters.department && { department: filters.department }),
            ...(content === 'daily' && { daily: '1' }),
        },
    });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button type="button" variant="outline" disabled={total === 0}>
                    <Download />
                    Export
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Export attendance</DialogTitle>
                    <DialogDescription>
                        {formatRange(period.start, period.end)},{' '}
                        {total === 1 ? '1 employee' : `${total} employees`} in
                        the current list, from all pages. Times are in minutes
                        in Excel and CSV, and in hours and minutes in the PDF.
                    </DialogDescription>
                </DialogHeader>
                <Field id="export_content" label="Contents">
                    {(control) => (
                        <SelectInput
                            {...control}
                            value={content}
                            onValueChange={setContent}
                            options={[
                                {
                                    value: 'totals',
                                    label: 'Totals per employee',
                                },
                                {
                                    value: 'daily',
                                    label: 'Every day of each employee',
                                },
                            ]}
                        />
                    )}
                </Field>
                <Field id="export_format" label="File type">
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
