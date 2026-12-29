export type PayPeriod = {
    start: string;
    end: string;
    payday: string;
    usualPayday: string;
    /** Weekday or holiday that moved the payday, if it moved. */
    movedFor: string | null;
};

export type PresetValue = string | number | boolean | number[] | null;

/** A suggested record. It is stored only after the user saves the review. */
export type Preset = {
    key: string;
    values: Record<string, PresetValue>;
    hint: string | null;
    selected: boolean;
};

export type SetupStep = { label: string; action: string; href: string };
