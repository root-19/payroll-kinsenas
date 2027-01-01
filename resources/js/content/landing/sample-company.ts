import {
    computePayroll,
    roundCentavo,
    splitCutoffs,
    sssSalaryCredit,
} from '@/lib/ph-payroll';

/**
 * A fictional company used by every product mock. The people and salaries are
 * invented; pay figures are computed, never typed in.
 */

/** Employer share for a month: SSS with EC, PhilHealth and Pag-IBIG. */
const employerShare = (salary: number): number => {
    const pay = computePayroll(salary);
    const credit = sssSalaryCredit(salary);

    return roundCentavo(
        credit * 0.1 + (credit >= 15_000 ? 30 : 10) + pay.philHealth + 200,
    );
};

/** The mocks show the second cut-off of a month paid twice. */
const secondCutoff = (amount: number): number => splitCutoffs(amount)[1];

export const cutoff = {
    period: '16 to 31 Dec 2026',
    payday: '31 December 2026',
    contributionMonth: 'December 2026',
};

export const employees = [
    {
        name: 'Liza Manalo',
        number: 'EMP-00012',
        role: 'Store manager',
        department: 'Sales',
        salary: 45_000,
    },
    {
        name: 'Ramon Dizon',
        number: 'EMP-00027',
        role: 'Line lead',
        department: 'Production',
        salary: 32_000,
    },
    {
        name: 'Grace Uy',
        number: 'EMP-00003',
        role: 'HR manager',
        department: 'Finance and HR',
        salary: 72_000,
    },
    {
        name: 'Noel Bautista',
        number: 'EMP-00041',
        role: 'Driver',
        department: 'Logistics',
        salary: 24_000,
    },
    {
        name: 'Tess Aquino',
        number: 'EMP-00019',
        role: 'Payroll officer',
        department: 'Finance and HR',
        salary: 38_000,
    },
].map((employee) => {
    const pay = computePayroll(employee.salary);
    const gross = secondCutoff(pay.gross);
    const sss = secondCutoff(pay.sss);
    const philHealth = secondCutoff(pay.philHealth);
    const pagIbig = secondCutoff(pay.pagIbig);
    const withholdingTax = secondCutoff(pay.withholdingTax);
    const deductions = roundCentavo(
        sss + philHealth + pagIbig + withholdingTax,
    );

    return {
        ...employee,
        pay,
        /** What the payroll run lists for the cut-off. */
        run: {
            gross,
            sss,
            philHealth,
            pagIbig,
            withholdingTax,
            deductions,
            net: roundCentavo(gross - deductions),
            employer: secondCutoff(employerShare(employee.salary)),
        },
    };
});

export const featuredEmployee = employees[0];
