import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { WEEKDAYS } from '@/lib/dates';

export function WorkDaysPicker({
    value,
    onChange,
    ...props
}: {
    value: number[];
    onChange: (days: number[]) => void;
    id?: string;
    disabled?: boolean;
    'aria-label'?: string;
    'aria-describedby'?: string;
}) {
    return (
        <ToggleGroup
            type="multiple"
            variant="outline"
            aria-label="Work days"
            className="w-full"
            value={value.map(String)}
            onValueChange={(days: string[]) =>
                onChange(days.map(Number).sort((a, b) => a - b))
            }
            {...props}
        >
            {WEEKDAYS.map((day) => (
                <ToggleGroupItem
                    key={day.value}
                    value={String(day.value)}
                    aria-label={day.long}
                    className="flex-1 px-0 data-[state=on]:bg-primary data-[state=on]:text-primary-foreground"
                >
                    {day.short}
                </ToggleGroupItem>
            ))}
        </ToggleGroup>
    );
}
