export type Loan = {
    id: number;
    employee_id: number;
    employee: string;
    name: string;
    label: string | null;
    type: string;
    type_label: string;
    amount: string;
    amortization: string;
    balance: string;
    starts_on: string;
    is_paused: boolean;
    state: 'active' | 'paused' | 'paid';
};

export const loanStates: Record<Loan['state'], string> = {
    active: 'Being deducted',
    paused: 'Paused',
    paid: 'Fully paid',
};
