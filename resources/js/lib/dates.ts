/** Dates come from the server as YYYY-MM-DD, without a time zone. */
const parse = (date: string): Date => new Date(`${date}T00:00:00Z`);

const formatter = (options: Intl.DateTimeFormatOptions) => {
    const format = new Intl.DateTimeFormat('en-GB', {
        ...options,
        timeZone: 'UTC',
    });

    return (date: string): string => format.format(parse(date));
};

/** 29 December 2026 */
export const formatDate = formatter({
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

/** 29 Dec 2026 */
export const formatShortDate = formatter({
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

/** Tuesday */
export const formatWeekday = formatter({ weekday: 'long' });

const formatDay = formatter({ day: 'numeric' });

/** 29 Dec */
export const formatDayMonth = formatter({ day: 'numeric', month: 'short' });

/** December */
export const formatMonth = formatter({ month: 'long' });

/** December 2026 */
export const formatMonthYear = formatter({ month: 'long', year: 'numeric' });

/** 16 to 31 Dec 2026, or 26 Dec 2026 to 10 Jan 2027 */
export const formatRange = (start: string, end: string): string => {
    if (start.slice(0, 4) !== end.slice(0, 4)) {
        return `${formatShortDate(start)} to ${formatShortDate(end)}`;
    }

    return start.slice(0, 7) === end.slice(0, 7)
        ? `${formatDay(start)} to ${formatShortDate(end)}`
        : `${formatDayMonth(start)} to ${formatShortDate(end)}`;
};

export const daysBetween = (from: string, to: string): number =>
    Math.round((parse(to).getTime() - parse(from).getTime()) / 86_400_000);

/** today, tomorrow or in 5 days */
export const relativeDay = (today: string, date: string): string => {
    const days = daysBetween(today, date);

    if (days === 0) {
        return 'today';
    }

    return days === 1 ? 'tomorrow' : `in ${days} days`;
};

/** 08:00 to 8:00 AM */
export const formatTime = (time: string): string => {
    const [hours, minutes] = time.split(':');
    const hour = Number(hours);

    return `${hour % 12 || 12}:${minutes} ${hour < 12 ? 'AM' : 'PM'}`;
};

/** 450 to 7 h 30 min */
export const formatMinutes = (minutes: number): string => {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [
        hours > 0 && `${hours} h`,
        (rest > 0 || hours === 0) && `${rest} min`,
    ]
        .filter(Boolean)
        .join(' ');
};

/** ISO weekday numbers, as stored: 1 is Monday. */
export const WEEKDAYS = [
    { value: 1, short: 'Mon', long: 'Monday' },
    { value: 2, short: 'Tue', long: 'Tuesday' },
    { value: 3, short: 'Wed', long: 'Wednesday' },
    { value: 4, short: 'Thu', long: 'Thursday' },
    { value: 5, short: 'Fri', long: 'Friday' },
    { value: 6, short: 'Sat', long: 'Saturday' },
    { value: 7, short: 'Sun', long: 'Sunday' },
] as const;

/** Mon to Fri, or Mon, Wed, Fri */
export const formatWorkDays = (days: number[]): string => {
    const sorted = [...days].sort((a, b) => a - b);
    const names = sorted.map((day) => WEEKDAYS[day - 1].short);
    const isRun =
        sorted.length > 2 &&
        sorted.every((day, index) => day === sorted[0] + index);

    if (sorted.length === 7) {
        return 'Every day';
    }

    return isRun ? `${names[0]} to ${names.at(-1)}` : names.join(', ');
};

/** The date a number of days later, or earlier when negative. */
export const addDays = (date: string, days: number): string =>
    new Date(parse(date).getTime() + days * 86_400_000)
        .toISOString()
        .slice(0, 10);
