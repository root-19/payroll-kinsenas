import type { ReportCutoff, ReportPeriod } from './attendance';

export type ReportColumnType =
    | 'text'
    | 'date'
    | 'count'
    | 'days'
    | 'minutes'
    | 'money'
    | 'private';

export type ReportColumn = {
    key: string;
    label: string;
    type: ReportColumnType;
};

export type ReportValue = string | number | null;

export type ReportRow = { id: number } & Record<string, ReportValue>;

export type ReportPeriodChoice = ReportPeriod & {
    kind: 'range' | 'month' | 'year';
    choices: ReportCutoff[];
};
