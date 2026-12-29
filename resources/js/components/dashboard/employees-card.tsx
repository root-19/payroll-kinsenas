import { Link } from '@inertiajs/react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create, index } from '@/routes/employees';
import { Card, peso, textLink } from './card';
import type { PayrollEstimate } from './types';

export function EmployeesCard({
    payroll: { employees, headcount },
    selectedId,
    onSelect,
    hasCompany,
    className,
}: {
    payroll: PayrollEstimate;
    selectedId?: number;
    onSelect: (id: number) => void;
    hasCompany: boolean;
    className?: string;
}) {
    return (
        <Card
            title="Employees"
            aside={
                hasCompany ? (
                    <Link href={index()} className={textLink}>
                        {headcount} active
                    </Link>
                ) : (
                    '0 active'
                )
            }
            className={cn('flex flex-1 flex-col pb-2 sm:pb-2', className)}
        >
            {employees.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center gap-4 py-12 text-center">
                    <p className="max-w-[44ch] text-sm text-balance text-muted-foreground">
                        {hasCompany
                            ? 'No active employees yet. Each person you add shows here with their estimated net pay.'
                            : 'You can add employees after you save your company profile.'}
                    </p>
                    {hasCompany && (
                        <Button asChild>
                            <Link href={create()}>Add your first employee</Link>
                        </Button>
                    )}
                </div>
            ) : (
                <table className="mt-1 w-full table-fixed text-sm @4xl:text-[15px]">
                    <caption className="pb-3 text-left text-[13px] text-muted-foreground">
                        Estimated pay for a full month
                    </caption>
                    <thead className="text-xs text-muted-foreground">
                        <tr>
                            <th className="pb-2 text-left font-normal">Name</th>
                            <th className="hidden w-[21%] pb-2 text-right font-normal @xl:table-cell">
                                Gross
                            </th>
                            <th className="hidden w-[21%] pb-2 text-right font-normal @xl:table-cell">
                                Deductions
                            </th>
                            <th className="w-28 pb-2 text-right font-normal @xl:w-[21%]">
                                Net pay
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {employees.map((employee) => {
                            const isSelected = employee.id === selectedId;

                            return (
                                <tr
                                    key={employee.id}
                                    className="relative border-t transition-colors hover:bg-foreground/4"
                                >
                                    <td className="py-2 pr-3">
                                        <button
                                            type="button"
                                            aria-pressed={isSelected}
                                            title="Show payslip"
                                            onClick={() =>
                                                onSelect(employee.id)
                                            }
                                            className="flex w-full min-w-0 items-center gap-2.5 text-left outline-none after:absolute after:inset-0 after:rounded-md focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                        >
                                            <Avatar className="size-9">
                                                {employee.photo && (
                                                    <AvatarImage
                                                        src={employee.photo}
                                                        alt=""
                                                        className="object-cover"
                                                    />
                                                )}
                                                <AvatarFallback
                                                    className={cn(
                                                        'bg-foreground/8 text-[11px] font-semibold',
                                                        isSelected &&
                                                            'gold-fill text-[#0b0b0b]',
                                                    )}
                                                >
                                                    {employee.initials}
                                                </AvatarFallback>
                                            </Avatar>
                                            <span className="min-w-0">
                                                <span className="block truncate font-semibold">
                                                    {employee.name}
                                                </span>
                                                <span className="block truncate text-[13px] text-muted-foreground">
                                                    {employee.position ??
                                                        'No position'}
                                                </span>
                                            </span>
                                        </button>
                                    </td>
                                    <td className="hidden text-right tabular-nums @xl:table-cell">
                                        {peso(employee.pay.gross)}
                                    </td>
                                    <td className="hidden text-right text-muted-foreground tabular-nums @xl:table-cell">
                                        {peso(employee.pay.deductions)}
                                    </td>
                                    <td className="text-right font-semibold tabular-nums">
                                        {peso(employee.pay.net)}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            )}
        </Card>
    );
}
