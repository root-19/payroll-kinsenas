export type AttendanceStatus =
    | 'present'
    | 'absent'
    | 'rest_day'
    | 'holiday'
    | 'on_leave';

export type OvertimeStatus = 'pending' | 'approved' | 'declined';

/** What someone was scheduled for on one day. */
export type DaySchedule = {
    shift: {
        name: string;
        starts_at: string;
        ends_at: string;
        break_minutes: number;
        grace_minutes: number;
    } | null;
    is_rest_day: boolean;
    /** Rest day or non-working holiday. */
    is_day_off: boolean;
    holiday: { name: string; label: string } | null;
    leave: string | null;
    is_half_day_leave: boolean;
};

export type DailyRow = {
    id: number;
    employee_number: string;
    name: string;
    photo_url: string | null;
    department_id: number | null;
    position: string | null;
    schedule: DaySchedule;
    /** Set when the schedule changed after the day was recorded. */
    new_schedule: DaySchedule | null;
    record: {
        status: AttendanceStatus;
        time_in: string | null;
        break_out: string | null;
        break_in: string | null;
        time_out: string | null;
        remarks: string | null;
        overtime_minutes: number;
        overtime_status: OvertimeStatus | null;
    } | null;
    suggestion: {
        status: AttendanceStatus;
        time_in: string | null;
        time_out: string | null;
    } | null;
};

/** Minutes, except for the counts of days. */
export type AttendanceTotals = {
    days_present: number;
    days_absent: number;
    days_on_leave: number;
    half_days_on_leave: number;
    times_late: number;
    late: number;
    undertime: number;
    worked: number;
    overtime: number;
    overtime_pending: number;
    rest_day: number;
    regular_holiday: number;
    special_day: number;
    regular_holiday_rest_day: number;
    special_day_rest_day: number;
    days_missing: number;
    days_incomplete: number;
};

export type ReportPeriod = {
    start: string;
    end: string;
    error: string | null;
};

export type ReportCutoff = {
    start: string;
    end: string;
    /** Shown instead of the dates. */
    label?: string;
};
