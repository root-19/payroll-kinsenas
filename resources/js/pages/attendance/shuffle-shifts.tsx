import { Head, Link, router, useHttp } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { LeaveDialog } from '@/components/attendance/leave-dialog';
import { shiftTimes } from '@/components/attendance/schedule-text';
import {
    restShade,
    shiftShade,
    shortShift,
    WeekGrid,
} from '@/components/attendance/week-grid';
import { EmptyState } from '@/components/data/empty-state';
import { Field, SelectInput } from '@/components/data/field';
import { focusFirstError } from '@/components/data/form-sheet';
import { Page } from '@/components/data/page';
import { WorkDaysPicker } from '@/components/data/work-days-picker';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLeaveWarning } from '@/hooks/use-leave-warning';
import { addDays, formatRange, formatWeekday, WEEKDAYS } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { index as assignments } from '@/routes/attendance/shifts';
import { create, preview, store } from '@/routes/attendance/shifts/shuffle';
import { show as week } from '@/routes/attendance/shifts/week';
import { index as workShifts } from '@/routes/company/work-shifts';
import { create as addEmployee } from '@/routes/employees';

type Shift = {
    id: number;
    name: string;
    starts_at: string;
    ends_at: string;
    work_days: number[];
};

type Props = {
    /** False until the migration has been run. */
    isReady: boolean;
    employees: { id: number; name: string; department_id: number | null }[];
    departments: { id: number; name: string }[];
    shifts: Shift[];
    maxPeople: number;
    maxWeeks: number;
    today: string;
    suggested: { shift_ids: number[]; starts_on: string; every_day: boolean };
};

/** A shift, 0 for a rest day, or null when the person does not work here yet. */
type Cell = number | null;

type Row = {
    id: number;
    name: string;
    department: string | null;
    cells: Cell[];
};

type Warning = {
    type: 'close' | 'long' | 'leave' | 'notes';
    title: string;
    items: { employee_id: number | null; date: string | null; text: string }[];
};

type Preview = {
    start: string;
    end: string;
    rows: Row[];
    warnings: Warning[];
};

/** What the schedule on screen was made with. The form may have moved on. */
type Schedule = Preview & {
    shift_ids: number[];
    starts_on: string;
    weeks: number;
    needs: Record<string, number>;
};

type Errors = Record<string, string>;

const REST = 0;
const EVERYONE = 'all';
const EVERY_DAY: number[] = WEEKDAYS.map(({ value }) => value);

const weekdayOf = (date: string): number =>
    EVERY_DAY.find((day) => WEEKDAYS[day - 1].long === formatWeekday(date)) ??
    1;

const errorFor = (errors: Errors, field: string): string | undefined =>
    errors[field] ??
    Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

export default function ShuffleShifts(props: Props) {
    const { isReady, employees, shifts } = props;

    return (
        <>
            <Head title="Shuffle shifts" />
            <Page
                title="Shuffle shifts"
                description="Make a schedule in which people take turns on each shift and rest on different days. Nothing is saved until you choose Save schedule."
                actions={
                    <>
                        <Button asChild variant="outline">
                            <Link href={assignments()}>Shift assignment</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={week()}>Weekly schedule</Link>
                        </Button>
                    </>
                }
            >
                {!isReady ? (
                    <EmptyState title="Shuffling shifts isn’t available yet">
                        Run the latest database migration, then reload this
                        page. Assigning one shift at a time still works.
                    </EmptyState>
                ) : shifts.length < 2 ? (
                    <EmptyState
                        title="You need at least two active shifts"
                        actions={
                            <Button asChild>
                                <Link href={workShifts()}>Add work shifts</Link>
                            </Button>
                        }
                    >
                        Add an opening and a closing shift, for example.
                    </EmptyState>
                ) : employees.length === 0 ? (
                    <EmptyState
                        title="No employees yet"
                        actions={
                            <Button asChild>
                                <Link href={addEmployee()}>Add employee</Link>
                            </Button>
                        }
                    >
                        Add your employees first, then make their schedule.
                    </EmptyState>
                ) : (
                    <Planner {...props} />
                )}
            </Page>
        </>
    );
}

function Planner({
    employees,
    departments,
    shifts,
    maxPeople,
    maxWeeks,
    today,
    suggested,
}: Props) {
    const everyone = employees.map(({ id }) => id);
    const [who, setWho] = useState(EVERYONE);
    const [people, setPeople] = useState<number[]>(
        everyone.length <= maxPeople ? everyone : [],
    );
    const [shiftIds, setShiftIds] = useState(suggested.shift_ids);
    // Follows the number of people until the user types one.
    const [typedNeeds, setTypedNeeds] = useState<Record<string, string>>({});
    const [startsOn, setStartsOn] = useState(suggested.starts_on);
    const [weeks, setWeeks] = useState('2');
    const [mode, setMode] = useState('shuffle');
    const [restDays, setRestDays] = useState('1');
    const [openDays, setOpenDays] = useState<number[]>(
        suggested.every_day
            ? EVERY_DAY
            : EVERY_DAY.filter((day) =>
                  shifts.some(
                      ({ id, work_days }) =>
                          suggested.shift_ids.includes(id) &&
                          work_days.includes(day),
                  ),
              ),
    );
    const [schedule, setSchedule] = useState<Schedule | null>(null);
    const [errors, setErrors] = useState<Errors>({});
    const [checking, setChecking] = useState(false);
    const [saving, setSaving] = useState(false);
    const form = useRef<HTMLFormElement>(null);
    const result = useRef<HTMLElement>(null);
    const timer = useRef<number | undefined>(undefined);
    const latest = useRef(0);
    const maker = useHttp<Record<never, never>, Preview>({});
    const checker = useHttp<Record<never, never>, Preview>({});
    const warning = useLeaveWarning(schedule !== null && !saving);

    const listed = employees.filter(
        ({ department_id }) =>
            who === EVERYONE || String(department_id) === who,
    );
    const chosen = shifts.filter(({ id }) => shiftIds.includes(id));
    const workdays = Math.min(openDays.length, 7 - Number(restDays));
    const usualNeed = Math.max(
        1,
        Math.floor(
            (people.length * workdays) /
                Math.max(1, openDays.length) /
                Math.max(1, chosen.length),
        ),
    );
    const needOf = (id: number) => typedNeeds[id] ?? String(usualNeed);

    const make = async () => {
        const choices = {
            shift_ids: chosen.map(({ id }) => id),
            starts_on: startsOn,
            weeks: Number(weeks),
            needs: Object.fromEntries(
                chosen.map(({ id }) => [id, Number(needOf(id))]),
            ),
        };

        // A check of the old schedule must not land on the new one.
        window.clearTimeout(timer.current);
        latest.current++;
        setChecking(false);
        setErrors({});
        maker.transform(() => ({
            ...choices,
            employee_ids: people,
            mode,
            rest_days: Number(restDays),
            open_days: openDays,
        }));

        try {
            await maker.post(preview.url(), {
                onSuccess: (made) => {
                    setSchedule({ ...made, ...choices });
                    window.setTimeout(() =>
                        result.current?.scrollIntoView({
                            behavior: 'smooth',
                            block: 'start',
                        }),
                    );
                },
                onError: (found) => {
                    setErrors(found as Errors);

                    if (form.current) {
                        focusFirstError(form.current);
                    }
                },
            });
        } catch {
            toast.error('The schedule could not be made. Try again.');
        }
    };

    const change = (id: number, day: number, cell: number) => {
        if (!schedule) {
            return;
        }

        const changed = {
            ...schedule,
            rows: schedule.rows.map((row) =>
                row.id === id
                    ? {
                          ...row,
                          cells: row.cells.map((old, index) =>
                              index === day ? cell : old,
                          ),
                      }
                    : row,
            ),
        };

        setSchedule(changed);
        setChecking(true);
        window.clearTimeout(timer.current);
        const check = ++latest.current;
        timer.current = window.setTimeout(() => void look(changed, check), 500);
    };

    // The people per shift are counted here, the rest is checked there.
    const look = async (changed: Schedule, check: number) => {
        checker.transform(() => toSend(changed));

        try {
            await checker.post(preview.url(), {
                onSuccess: ({ warnings }) => {
                    if (check === latest.current) {
                        setSchedule((now) => now && { ...now, warnings });
                    }
                },
                onError: (found) => setErrors(found as Errors),
            });
        } catch {
            if (check === latest.current) {
                toast.error(
                    'The warnings could not be updated. Change a day again to retry.',
                );
            }
        } finally {
            if (check === latest.current) {
                setChecking(false);
            }
        }
    };

    const save = () => {
        if (!schedule) {
            return;
        }

        setErrors({});
        router.post(store.url(), toSend(schedule), {
            preserveScroll: true,
            preserveState: 'errors',
            onStart: () => setSaving(true),
            onError: (found) => {
                setErrors(found);
                toast.error(
                    Object.values(found)[0] ??
                        'The schedule could not be saved.',
                );
            },
            onFinish: () => setSaving(false),
        });
    };

    return (
        <>
            <form
                ref={form}
                className="grid items-start gap-x-8 gap-y-5 rounded-lg border bg-card p-4 sm:p-5 lg:grid-cols-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    void make();
                }}
            >
                <div className="grid gap-3">
                    <Field
                        id="who"
                        label="Who"
                        error={errorFor(errors, 'employee_ids')}
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={who}
                                onValueChange={(value) => {
                                    const ids = employees
                                        .filter(
                                            ({ department_id }) =>
                                                value === EVERYONE ||
                                                String(department_id) === value,
                                        )
                                        .map(({ id }) => id);

                                    setWho(value);
                                    setPeople(
                                        ids.length <= maxPeople ? ids : [],
                                    );
                                }}
                                options={[
                                    {
                                        value: EVERYONE,
                                        label: `All employees (${employees.length})`,
                                    },
                                    ...departments.map(({ id, name }) => ({
                                        value: String(id),
                                        label: name,
                                    })),
                                ]}
                            />
                        )}
                    </Field>
                    <fieldset className="min-w-0">
                        <legend className="sr-only">Employees</legend>
                        <div className="mb-1.5 flex justify-between gap-3 text-sm">
                            <span aria-live="polite">
                                {people.length} of {listed.length} chosen
                            </span>
                            <button
                                type="button"
                                className="rounded font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                onClick={() =>
                                    setPeople(
                                        people.length > 0
                                            ? []
                                            : listed
                                                  .slice(0, maxPeople)
                                                  .map(({ id }) => id),
                                    )
                                }
                            >
                                {people.length > 0
                                    ? 'Clear'
                                    : listed.length > maxPeople
                                      ? `Choose the first ${maxPeople}`
                                      : 'Choose all'}
                            </button>
                        </div>
                        <ul className="max-h-52 divide-y overflow-y-auto rounded-md border">
                            {listed.map(({ id, name }) => (
                                <li key={id}>
                                    <Label
                                        htmlFor={`person-${id}`}
                                        className="flex gap-3 px-3 py-2 font-normal"
                                    >
                                        <Checkbox
                                            id={`person-${id}`}
                                            checked={people.includes(id)}
                                            onCheckedChange={(checked) =>
                                                setPeople((now) =>
                                                    checked === true
                                                        ? [...now, id]
                                                        : now.filter(
                                                              (item) =>
                                                                  item !== id,
                                                          ),
                                                )
                                            }
                                        />
                                        {name}
                                    </Label>
                                </li>
                            ))}
                        </ul>
                    </fieldset>
                </div>

                <fieldset className="grid min-w-0 content-start gap-3">
                    <legend className="mb-1.5 text-sm leading-none font-medium">
                        Shifts
                    </legend>
                    <div className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2.5 text-sm">
                        <span className="text-muted-foreground">
                            Choose two or more
                        </span>
                        <span className="text-muted-foreground">
                            People needed per day
                        </span>
                        {shifts.map((shift) => {
                            const isChosen = shiftIds.includes(shift.id);

                            return (
                                <div key={shift.id} className="contents">
                                    <Label
                                        htmlFor={`shift-${shift.id}`}
                                        className="flex items-start gap-3 leading-5"
                                    >
                                        <Checkbox
                                            id={`shift-${shift.id}`}
                                            className="mt-0.5"
                                            checked={isChosen}
                                            onCheckedChange={(checked) =>
                                                setShiftIds((now) =>
                                                    checked === true
                                                        ? [...now, shift.id]
                                                        : now.filter(
                                                              (id) =>
                                                                  id !==
                                                                  shift.id,
                                                          ),
                                                )
                                            }
                                        />
                                        <span>
                                            {shift.name}
                                            <span className="block font-normal text-muted-foreground">
                                                {shiftTimes(shift)}
                                            </span>
                                        </span>
                                    </Label>
                                    <Input
                                        type="number"
                                        inputMode="numeric"
                                        min={1}
                                        max={maxPeople}
                                        required={isChosen}
                                        className="w-20 justify-self-end"
                                        aria-label={`People needed per day on ${shift.name}`}
                                        disabled={!isChosen}
                                        value={isChosen ? needOf(shift.id) : ''}
                                        onChange={(event) =>
                                            setTypedNeeds((now) => ({
                                                ...now,
                                                [shift.id]: event.target.value,
                                            }))
                                        }
                                    />
                                </div>
                            );
                        })}
                    </div>
                    <InputError
                        message={
                            errorFor(errors, 'shift_ids') ??
                            errorFor(errors, 'needs')
                        }
                    />
                    <Field
                        id="mode"
                        label="How people change shifts"
                        error={errors.mode}
                        hint={
                            mode === 'rotate'
                                ? 'Everyone moves to the next shift each Monday, in groups of the same size.'
                                : 'Each week is random, but everyone gets each shift about as often.'
                        }
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={mode}
                                onValueChange={setMode}
                                options={[
                                    { value: 'shuffle', label: 'Shuffle' },
                                    { value: 'rotate', label: 'Rotate' },
                                ]}
                            />
                        )}
                    </Field>
                </fieldset>

                <div className="grid content-start gap-4">
                    <div className="grid grid-cols-2 gap-4">
                        <Field
                            id="starts_on"
                            label="First day"
                            error={errors.starts_on}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="date"
                                    required
                                    value={startsOn}
                                    onChange={(event) =>
                                        setStartsOn(event.target.value)
                                    }
                                />
                            )}
                        </Field>
                        <Field id="weeks" label="Weeks" error={errors.weeks}>
                            {(control) => (
                                <SelectInput
                                    {...control}
                                    value={weeks}
                                    onValueChange={setWeeks}
                                    options={Array.from(
                                        { length: maxWeeks },
                                        (_, index) => ({
                                            value: String(index + 1),
                                            label:
                                                index === 0
                                                    ? '1 week'
                                                    : `${index + 1} weeks`,
                                        }),
                                    )}
                                />
                            )}
                        </Field>
                    </div>
                    {startsOn && weekdayOf(startsOn) !== 1 && (
                        <p className="-mt-2 text-sm text-muted-foreground">
                            Weeks run from Monday to Sunday, so the first one is
                            shorter.
                        </p>
                    )}
                    <Field
                        id="rest_days"
                        label="Rest days per person"
                        error={errors.rest_days}
                        hint="Spread over the week, so that not everyone is off on the same day."
                    >
                        {(control) => (
                            <SelectInput
                                {...control}
                                value={restDays}
                                onValueChange={setRestDays}
                                options={[
                                    { value: '1', label: '1 day a week' },
                                    { value: '2', label: '2 days a week' },
                                ]}
                            />
                        )}
                    </Field>
                    <Field
                        id="open_days"
                        label="Days you are open"
                        error={errorFor(errors, 'open_days')}
                    >
                        {({ id, 'aria-describedby': describedBy }) => (
                            <WorkDaysPicker
                                id={id}
                                aria-label="Days you are open"
                                aria-describedby={describedBy}
                                value={openDays}
                                onChange={setOpenDays}
                            />
                        )}
                    </Field>
                    <Button
                        type="submit"
                        className="justify-self-start"
                        disabled={maker.processing || saving}
                    >
                        {maker.processing
                            ? 'Making schedule'
                            : schedule
                              ? 'Shuffle again'
                              : 'Make schedule'}
                    </Button>
                    <InputError message={errors.schedule} />
                </div>
            </form>

            {schedule && (
                <section
                    ref={result}
                    aria-label="Schedule preview"
                    className="flex scroll-mt-4 flex-col gap-4"
                >
                    <Result
                        // A new schedule opens on its first week.
                        key={`${schedule.starts_on} ${schedule.weeks}`}
                        schedule={schedule}
                        shifts={shifts}
                        today={today}
                        checking={checking}
                        onChange={change}
                    />
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            onClick={save}
                            disabled={saving || maker.processing}
                        >
                            {saving ? 'Saving' : 'Save schedule'}
                        </Button>
                        <p className="max-w-[70ch] text-sm text-muted-foreground">
                            This replaces the shifts of these people for{' '}
                            {formatRange(schedule.start, schedule.end)}. The
                            shift they had before continues after that.
                        </p>
                    </div>
                </section>
            )}
            <LeaveDialog
                warning={warning}
                description="This schedule has not been saved and will be lost."
            />
        </>
    );
}

const toSend = ({ shift_ids, starts_on, weeks, rows }: Schedule) => ({
    shift_ids,
    starts_on,
    weeks,
    rows: rows.map(({ id, cells }) => ({ id, cells })),
});

function Result({
    schedule,
    shifts,
    today,
    checking,
    onChange,
}: {
    schedule: Schedule;
    shifts: Shift[];
    today: string;
    checking: boolean;
    onChange: (id: number, day: number, cell: number) => void;
}) {
    const { start, weeks, rows, warnings, needs } = schedule;
    const [shown, setShown] = useState(0);
    const chosen = schedule.shift_ids.flatMap(
        (id) => shifts.find((shift) => shift.id === id) ?? [],
    );
    const monday = addDays(start, 1 - weekdayOf(start));
    const dayOf = (date: string) =>
        Math.round((Date.parse(date) - Date.parse(start)) / 86_400_000);
    const weekDates = (number: number) =>
        EVERY_DAY.map((day) => addDays(monday, number * 7 + day - 1)).filter(
            (date) => date >= start,
        );
    const dates = weekDates(shown);
    const isMarked = (id: number, date: string) =>
        warnings.some(({ items }) =>
            items.some((item) => item.employee_id === id && item.date === date),
        );
    const atWork = (date: string, shift: number) =>
        rows.filter(({ cells }) => cells[dayOf(date)] === shift).length;
    // Nobody is short on a day that the company is closed.
    const isClosed = (date: string) =>
        chosen.every(({ id }) => atWork(date, id) === 0);
    const shortDates = Array.from({ length: weeks }, (_, number) =>
        weekDates(number).filter(
            (date) =>
                !isClosed(date) &&
                chosen.some(({ id }) => atWork(date, id) < needs[id]),
        ),
    );
    const shortCount = shortDates.flat().length;

    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                <h2 className="mr-auto text-lg font-semibold">
                    {formatRange(schedule.start, schedule.end)}
                </h2>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Previous week"
                    disabled={shown === 0}
                    onClick={() => setShown(shown - 1)}
                >
                    <ChevronLeft aria-hidden="true" />
                </Button>
                <p className="min-w-28 text-center text-sm" aria-live="polite">
                    Week {shown + 1} of {weeks}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    aria-label="Next week"
                    disabled={shown === weeks - 1}
                    onClick={() => setShown(shown + 1)}
                >
                    <ChevronRight aria-hidden="true" />
                </Button>
            </div>
            <p className="text-sm" role="status">
                {shortCount === 0 ? (
                    'Every shift has the people it needs.'
                ) : (
                    <span className="text-red-600 dark:text-red-400">
                        {shortCount === 1
                            ? '1 day is short of people'
                            : `${shortCount} days are short of people`}
                        {` (week ${shortDates
                            .flatMap((list, number) =>
                                list.length > 0 ? number + 1 : [],
                            )
                            .join(', ')}).`}
                    </span>
                )}
            </p>
            <WeekGrid
                label={`Schedule, week ${shown + 1} of ${weeks}`}
                dates={dates}
                today={today}
                rows={rows.map((row) => ({ ...row, detail: row.department }))}
                cell={(row, date) => {
                    const value = row.cells[dayOf(date)];

                    if (value === null) {
                        return null;
                    }

                    return (
                        <select
                            aria-label={`${row.name}, ${formatWeekday(date)}`}
                            className={cn(
                                'h-9 w-full cursor-pointer appearance-none truncate rounded-md border px-2 text-xs font-medium outline-none focus-visible:ring-2 focus-visible:ring-ring [&>option]:bg-background [&>option]:text-foreground',
                                value === REST
                                    ? restShade
                                    : shiftShade(
                                          schedule.shift_ids.indexOf(value),
                                      ),
                                isMarked(row.id, date) &&
                                    'ring-2 ring-red-600 dark:ring-red-400',
                            )}
                            value={value}
                            onChange={(event) =>
                                onChange(
                                    row.id,
                                    dayOf(date),
                                    Number(event.target.value),
                                )
                            }
                        >
                            {chosen.map(({ id, name }) => (
                                <option key={id} value={id}>
                                    {shortShift(name)}
                                </option>
                            ))}
                            <option value={REST}>Rest day</option>
                        </select>
                    );
                }}
                footer={chosen.map(({ id, name }) => ({
                    key: String(id),
                    label: shortShift(name),
                    cells: dates.map((date) => {
                        const count = atWork(date, id);
                        const missing = needs[id] - count;

                        return isClosed(date) ? (
                            <span className="text-muted-foreground">
                                Closed
                            </span>
                        ) : (
                            <span
                                className={cn(
                                    missing > 0 &&
                                        'font-medium text-red-600 dark:text-red-400',
                                )}
                            >
                                {count} of {needs[id]}
                                {missing > 0 && (
                                    <span className="block text-xs">
                                        {missing} short
                                    </span>
                                )}
                            </span>
                        );
                    }),
                }))}
            />
            {warnings.length > 0 && (
                <div
                    className={cn(
                        'grid gap-x-8 gap-y-4 text-sm transition-opacity lg:grid-cols-2',
                        checking && 'opacity-50',
                    )}
                    aria-busy={checking}
                >
                    {warnings.map((group) => (
                        <WarningGroup key={group.type} group={group} />
                    ))}
                </div>
            )}
        </>
    );
}

function WarningGroup({ group }: { group: Warning }) {
    const [all, setAll] = useState(false);
    const FIRST = 4;
    const items = all ? group.items : group.items.slice(0, FIRST);

    return (
        <div>
            <h3 className="font-medium">
                {group.title}
                {group.type !== 'notes' && ` (${group.items.length})`}
            </h3>
            <ul className="mt-1 grid gap-0.5 text-muted-foreground">
                {items.map(({ text }) => (
                    <li key={text}>{text}</li>
                ))}
            </ul>
            {group.items.length > FIRST && (
                <button
                    type="button"
                    className="mt-1 rounded font-medium underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    onClick={() => setAll(!all)}
                >
                    {all ? 'Show fewer' : `Show all ${group.items.length}`}
                </button>
            )}
        </div>
    );
}

ShuffleShifts.layout = {
    breadcrumbs: [
        { title: 'Shift Assignment', href: assignments() },
        { title: 'Shuffle shifts', href: create() },
    ],
};
