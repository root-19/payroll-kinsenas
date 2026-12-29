<?php

namespace App\Support\Attendance;

use Random\Randomizer;

/**
 * Proposes who works which shift, and who rests when, for a number of weeks.
 *
 * Shifts change on Mondays. Everyone keeps the same rest days in every week,
 * so nobody works more than six days in a row, and the rest days are spread
 * so that each shift has the people it needs on each day. Days worked right
 * before the period count too.
 *
 * Several proposals are made, and the best one is kept.
 */
final class ShiftShuffler
{
    public const int REST = 0;

    /** @var array<int, array<int, int>> Work shift ID by person and week */
    private array $shifts = [];

    /** @var array<int, list<int>> Rest weekdays by person */
    private array $rest = [];

    /** @var array<int, array<int, int>> People at work by day and shift */
    private array $atWork = [];

    /**
     * @param  array<int, array{int, int}>  $people  First and last day of work by person, as indexes of the days
     * @param  list<int>  $weekdays  ISO weekday of each day
     * @param  list<int>  $shiftIds
     * @param  array<int, int>  $needs  People needed per day by shift ID
     * @param  array<int, array<int, bool>>  $tooClose  Whether a shift starts too soon after another on the day before
     * @param  array<int, int>  $workedBefore  Days in a row that a person worked right before the first day
     */
    public function __construct(
        private readonly array $people,
        private readonly array $weekdays,
        private readonly array $shiftIds,
        private readonly array $needs,
        private readonly array $tooClose = [],
        private readonly array $workedBefore = [],
        private readonly Randomizer $random = new Randomizer,
    ) {}

    /**
     * @param  bool  $rotate  Everyone moves to the next shift each week, instead of a random one
     * @param  int  $restDays  Days off per week
     * @param  list<int>  $closedDays  Weekdays on which nobody works
     * @return array<int, list<int|null>> By person and day: a shift ID, REST, or null when not employed
     */
    public function make(bool $rotate, int $restDays = 1, array $closedDays = []): array
    {
        $choices = self::restChoices($restDays, $closedDays);
        $best = null;
        $lowest = PHP_INT_MAX;

        $started = hrtime(true);

        // For large teams, half a second is enough. They hardly gain from more.
        for ($try = 0; $try < 12 && ($try === 0 || hrtime(true) - $started < 500_000_000); $try++) {
            $this->shifts = $rotate ? $this->rotated() : $this->shuffled();
            $cost = $this->spreadRestDays($choices);

            if ($cost < $lowest) {
                [$best, $lowest] = [$this->grid(), $cost];
            }
        }

        return $best ?? [];
    }

    /**
     * @return array<int, array<int, int>>
     */
    private function rotated(): array
    {
        $shifts = [];

        foreach ($this->shufflePeople() as $place => $id) {
            foreach ($this->weeksOf($id) as $week) {
                $shifts[$id][$week] = $this->shiftIds[($place + $week) % count($this->shiftIds)];
            }
        }

        return $shifts;
    }

    /**
     * Fill the places of each week with the people who had that shift least,
     * then trade places as long as that spreads the shifts more evenly.
     *
     * @return array<int, array<int, int>>
     */
    private function shuffled(): array
    {
        $shifts = [];
        $had = array_fill_keys(array_keys($this->people), array_fill_keys($this->shiftIds, 0));
        $teams = [];

        for ($week = 0; $week <= $this->weekOf(count($this->weekdays) - 1); $week++) {
            $waiting = array_values(array_filter($this->shufflePeople(), fn (int $id) => in_array($week, $this->weeksOf($id), true)));
            $teams[$week] = $waiting;

            foreach ($this->places(count($waiting)) as $shift => $places) {
                usort($waiting, fn (int $a, int $b) => $had[$a][$shift] <=> $had[$b][$shift]);

                foreach (array_splice($waiting, 0, $places) as $id) {
                    $shifts[$id][$week] = $shift;
                    $had[$id][$shift]++;
                }
            }
        }

        do {
            $traded = false;

            foreach ($teams as $week => $team) {
                foreach ($team as $index => $a) {
                    foreach (array_slice($team, $index + 1) as $b) {
                        [$mine, $theirs] = [$shifts[$a][$week], $shifts[$b][$week]];

                        // The change in the sum of squares, halved. Each trade
                        // lowers it, so this ends.
                        if ($mine !== $theirs && $had[$a][$theirs] - $had[$a][$mine] + $had[$b][$mine] - $had[$b][$theirs] + 2 < 0) {
                            [$shifts[$a][$week], $shifts[$b][$week]] = [$theirs, $mine];
                            $had[$a][$mine]--;
                            $had[$a][$theirs]++;
                            $had[$b][$theirs]--;
                            $had[$b][$mine]++;
                            $traded = true;
                        }
                    }
                }
            }
        } while ($traded);

        return $shifts;
    }

    /**
     * Divide the people over the shifts by how many each shift needs. Whoever
     * is left over goes to the shifts with the largest remainder.
     *
     * @return array<int, int> By shift ID
     */
    private function places(int $people): array
    {
        $total = array_sum($this->needs);
        $places = $left = [];

        foreach ($this->random->shuffleArray($this->shiftIds) as $shift) {
            $share = $people * $this->needs[$shift] / $total;
            $places[$shift] = (int) $share;
            $left[$shift] = $share - (int) $share;
        }

        arsort($left);

        foreach (array_slice(array_keys($left), 0, $people - array_sum($places)) as $shift) {
            $places[$shift]++;
        }

        return $places;
    }

    /**
     * Start with random rest days and let each person in turn move to the
     * days that suit the schedule best, until nobody has to move.
     *
     * @param  non-empty-list<list<int>>  $choices
     */
    private function spreadRestDays(array $choices): int
    {
        $this->rest = [];
        $this->atWork = array_fill(0, count($this->weekdays), array_fill_keys($this->shiftIds, 0));

        foreach (array_keys($this->people) as $id) {
            $this->rest[$id] = $choices[$this->random->getInt(0, count($choices) - 1)];
            $this->count($id, 1);
        }

        for ($round = 0, $moved = true; $moved && $round < 10; $round++) {
            $moved = false;

            foreach ($this->shufflePeople() as $id) {
                $this->count($id, -1);
                $before = $this->rest[$id];
                $best = $this->cost($id, $before);

                foreach ($choices as $choice) {
                    if (($cost = $this->cost($id, $choice)) < $best) {
                        [$this->rest[$id], $best] = [$choice, $cost];
                    }
                }

                $this->count($id, 1);
                $moved = $moved || $this->rest[$id] !== $before;
            }
        }

        $total = 0;

        foreach ($this->atWork as $day => $counts) {
            foreach ($counts as $shift => $count) {
                $total += $this->needs[$shift] > $count && ! $this->isClosed($day, $choices) ? 1000 * ($this->needs[$shift] - $count) ** 2 : 0;
                $total += $count ** 2;
            }
        }

        foreach (array_keys($this->people) as $id) {
            $workdays = $this->workdays($id, $this->rest[$id]);
            $total += $this->closeChanges($workdays) + $this->longStart($id, $workdays);
        }

        return $total;
    }

    /**
     * What it adds to the total when a person who is not counted yet takes
     * these rest days. Shortages weigh most, then short nights between two
     * shifts, then an even number of people on each day.
     *
     * @param  list<int>  $rest
     */
    private function cost(int $id, array $rest): int
    {
        $workdays = $this->workdays($id, $rest);
        $cost = $this->closeChanges($workdays) + $this->longStart($id, $workdays);

        foreach ($workdays as $day => $shift) {
            $count = $this->atWork[$day][$shift];
            $short = $this->needs[$shift] - $count;
            $cost += 2 * $count + 1 - ($short > 0 ? 1000 * (2 * $short - 1) : 0);
        }

        return $cost;
    }

    /**
     * @param  array<int, int>  $workdays  Shift ID by day
     */
    private function closeChanges(array $workdays): int
    {
        $cost = 0;

        foreach ($workdays as $day => $shift) {
            $cost += isset($workdays[$day + 1]) && ($this->tooClose[$shift][$workdays[$day + 1]] ?? false) ? 30 : 0;
        }

        return $cost;
    }

    /**
     * Someone who just worked for days has to rest soon enough. This weighs
     * more than a day with one person short.
     *
     * @param  array<int, int>  $workdays
     */
    private function longStart(int $id, array $workdays): int
    {
        $run = $this->workedBefore[$id] ?? 0;

        if ($run === 0) {
            return 0;
        }

        for ($day = 0; isset($workdays[$day]); $day++) {
            $run++;
        }

        return 3000 * max(0, $run - 6);
    }

    private function count(int $id, int $change): void
    {
        foreach ($this->workdays($id, $this->rest[$id]) as $day => $shift) {
            $this->atWork[$day][$shift] += $change;
        }
    }

    /**
     * @param  list<int>  $rest
     * @return array<int, int> Shift ID by day
     */
    private function workdays(int $id, array $rest): array
    {
        [$first, $last] = $this->people[$id];
        $days = [];

        for ($day = $first; $day <= $last; $day++) {
            if (! in_array($this->weekdays[$day], $rest, true)) {
                $days[$day] = $this->shifts[$id][$this->weekOf($day)];
            }
        }

        return $days;
    }

    /**
     * @return array<int, list<int|null>>
     */
    private function grid(): array
    {
        $grid = [];

        foreach ($this->people as $id => [$first, $last]) {
            $workdays = $this->workdays($id, $this->rest[$id]);

            foreach (array_keys($this->weekdays) as $day) {
                $grid[$id][] = $day < $first || $day > $last ? null : ($workdays[$day] ?? self::REST);
            }
        }

        return $grid;
    }

    /**
     * Get every set of rest days to choose from. Closed days come first; two
     * free days are kept together, as in a weekend.
     *
     * @param  list<int>  $closedDays
     * @return non-empty-list<list<int>>
     */
    private static function restChoices(int $restDays, array $closedDays): array
    {
        $open = array_values(array_diff(range(1, 7), $closedDays));

        if (count($closedDays) >= $restDays || $open === []) {
            return [$closedDays];
        }

        return array_map(fn (int $day) => [
            ...$closedDays,
            ...($restDays - count($closedDays) === 1 ? [$day] : [$day, $day % 7 + 1]),
        ], $open);
    }

    /**
     * @param  non-empty-list<list<int>>  $choices
     */
    private function isClosed(int $day, array $choices): bool
    {
        return array_all($choices, fn (array $rest) => in_array($this->weekdays[$day], $rest, true));
    }

    /**
     * @return list<int>
     */
    private function shufflePeople(): array
    {
        return $this->random->shuffleArray(array_keys($this->people));
    }

    /**
     * @return list<int>
     */
    private function weeksOf(int $id): array
    {
        return range($this->weekOf($this->people[$id][0]), $this->weekOf($this->people[$id][1]));
    }

    /**
     * Weeks start on Monday, so the first one may be short.
     */
    private function weekOf(int $day): int
    {
        return intdiv($day + $this->weekdays[0] - 1, 7);
    }
}
