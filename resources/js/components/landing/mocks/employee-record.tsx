import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { featuredEmployee } from '@/content/landing/sample-company';
import { formatPeso } from '@/lib/format';

const { name, number, role, department, salary } = featuredEmployee;

/** The sections of the employee page in the app, with sample values. */
const sections = [
    {
        title: 'Job',
        details: [
            ['Employment status', 'Regular'],
            ['Department', department],
            ['Date hired', '6 March 2023'],
        ],
    },
    {
        title: 'Salary',
        details: [
            ['Salary type', 'Monthly'],
            ['Rate', formatPeso(salary)],
        ],
    },
    {
        title: 'Government and bank',
        details: [
            ['TIN', '•••-•••-•••-000'],
            ['SSS number', '••-•••••••-•'],
            ['Bank or e-wallet', 'On file'],
        ],
    },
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
                    <p className="font-semibold">{name}</p>
                    <p className="text-sm text-ink-soft">
                        {number}. {role}
                    </p>
                </div>
                <span className="ml-auto rounded-full border border-line px-2.5 py-0.5 text-xs text-ink-soft">
                    Active
                </span>
            </div>
            {sections.map(({ title, details }) => (
                <div key={title} className="mt-5 border-t border-line pt-4">
                    <p className="text-sm font-semibold">{title}</p>
                    <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1.5 text-sm">
                        {details.map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="text-ink-soft">{label}</dt>
                                <dd className="text-right tabular-nums">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </div>
            ))}
        </figure>
    );
}
