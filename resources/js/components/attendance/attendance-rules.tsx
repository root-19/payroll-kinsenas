/** Matches AttendanceCalculator.php. */
export function AttendanceRules() {
    return (
        <details className="text-sm">
            <summary className="w-fit cursor-pointer rounded font-medium underline-offset-4 outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                How the minutes are counted
            </summary>
            <ul className="mt-2 grid max-w-[90ch] list-disc gap-1 pl-5 text-muted-foreground">
                <li>
                    Within the grace period of the shift counts as on time.
                    After it, late is counted from the start of the shift.
                </li>
                <li>
                    Leaving before the shift ends is undertime. So is a break
                    longer than the one in the shift.
                </li>
                <li>
                    Without break times, the break of the shift is taken off
                    once someone was in for more than 5 hours, or for more than
                    half of a shift of up to 6 hours.
                </li>
                <li>
                    Time after the shift is overtime, and it counts once you
                    approve it. It does not cancel late or undertime.
                </li>
                <li>
                    Rest days, non-working holidays and days without a shift
                    have no late or undertime. Overtime starts after 8 hours.
                </li>
                <li>
                    A night shift is recorded on the day it starts. Half-day
                    leave covers half of the shift.
                </li>
            </ul>
        </details>
    );
}
