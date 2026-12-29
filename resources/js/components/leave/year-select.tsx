import { router } from '@inertiajs/react';
import { SelectInput } from '@/components/data/field';
import type { SelectOption } from '@/types';

export function YearSelect({
    url,
    year,
    years,
}: {
    url: string;
    year: string;
    years: SelectOption[];
}) {
    return (
        <SelectInput
            aria-label="Year"
            className="w-28"
            value={year}
            onValueChange={(value) =>
                router.get(url, { year: value }, { preserveScroll: true })
            }
            options={years}
        />
    );
}
