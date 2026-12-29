import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { featuredEmployee } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';

const timeline = [
    { date: 'Jul 2026', event: 'Promoted to Store manager' },
    { date: 'Jun 2026', event: 'Mid-year review completed' },
    { date: 'Mar 2024', event: 'Laptop and phone issued' },
    { date: 'Mar 2023', event: 'Regular contract signed' },
];

export function EmployeeRecord() {
    return (
        <figure className="flex h-full flex-col rounded-2xl border border-line bg-raised p-5 sm:p-6">
            <figcaption className="sr-only">Sample employee record</figcaption>
            <div className="flex items-center gap-4">
                <Avatar className="size-12">
                    <AvatarFallback className="bg-ink/10 font-semibold">
                        LM
                    </AvatarFallback>
                </Avatar>
                <div className="min-w-0">
                    <p className="font-semibold">{featuredEmployee.name}</p>
                    <p className="text-sm text-ink-soft">
                        {featuredEmployee.role}, {featuredEmployee.department}
                    </p>
                </div>
                <p className="ml-auto text-right text-sm">
                    <span className="block text-ink-soft">Salary</span>
                    <span className="font-semibold tabular-nums">
                        {formatPeso(featuredEmployee.salary)}
                    </span>
                </p>
            </div>
            <ol className="mt-6 flex flex-1 flex-col border-l border-line pl-5">
                {timeline.map(({ date, event }, index) => (
                    <li
                        key={event}
                        className="relative flex-1 pb-4 last:flex-none last:pb-0"
                    >
                        <span
                            aria-hidden="true"
                            className={`absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-raised ${index === 0 ? 'bg-mark' : 'bg-ink/40'}`}
                        />
                        <span className="text-[13px] text-ink-soft">
                            {date}
                        </span>
                        <span className="block text-[15px]">{event}</span>
                    </li>
                ))}
            </ol>
        </figure>
    );
}
