<?php

namespace Tests\Unit;

use App\Support\Attendance\ShiftShuffler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class ShiftShufflerTest extends TestCase
{
    /**
     * @param  array<int, int>  $needs
     * @param  list<int>  $closed
     * @param  array<int, array{int, int}>|null  $people
     * @return array<int, list<int|null>>
     */
    private function make(int $count, int $weeks, array $needs, bool $rotate = false, int $rest = 1, array $closed = [], int $seed = 1, int $firstWeekday = 1, ?array $people = null): array
    {
        $length = $weeks * 7 - $firstWeekday + 1;
        $weekdays = array_map(fn (int $day) => ($day + $firstWeekday - 1) % 7 + 1, range(0, $length - 1));

        return new ShiftShuffler(
            $people ?? array_fill(1, $count, [0, $length - 1]), $weekdays, array_keys($needs), $needs,
            random: new Randomizer(new Mt19937($seed)),
        )->make($rotate, $rest, $closed);
    }

    /**
     * @param  array<int, list<int|null>>  $grid
     * @return array<int, array<int, int>> Weeks on each shift, by person
     */
    private function weeksPerShift(array $grid): array
    {
        return array_map(function (array $cells): array {
            $weeks = array_map(fn (array $week) => array_values(array_unique(array_filter($week)))[0], array_chunk($cells, 7));

            return array_count_values($weeks);
        }, $grid);
    }

    /**
     * @return array<string, array{int, int, array<int, int>}>
     */
    public static function teams(): array
    {
        return [
            '12 people, 2 weeks' => [12, 2, [10 => 5, 20 => 5]],
            '12 people, 4 weeks' => [12, 4, [10 => 5, 20 => 5]],
            '13 people, 4 weeks' => [13, 4, [10 => 5, 20 => 5]],
            '15 people, 3 shifts' => [15, 3, [10 => 4, 20 => 4, 30 => 4]],
            'more needed at closing' => [12, 4, [10 => 3, 20 => 6]],
            '40 people, 8 weeks' => [40, 8, [10 => 16, 20 => 16]],
        ];
    }

    /**
     * @param  array<int, int>  $needs
     */
    #[DataProvider('teams')]
    public function test_a_shuffle_is_fair_covers_every_shift_and_gives_a_rest_day(int $count, int $weeks, array $needs): void
    {
        foreach ([1, 2, 3, 4, 5] as $seed) {
            $grid = $this->make($count, $weeks, $needs, seed: $seed);
            $this->assertCount($count, $grid);

            foreach (array_keys($needs) as $shift) {
                $turns = array_map(fn (array $weeks) => $weeks[$shift] ?? 0, $this->weeksPerShift($grid));
                $this->assertLessThanOrEqual(1, max($turns) - min($turns), "Turns on shift {$shift} differ, seed {$seed}");
                $this->assertLessThan($weeks, max($turns), "Someone is always on shift {$shift}");

                for ($day = 0; $day < $weeks * 7; $day++) {
                    $atWork = count(array_filter($grid, fn (array $cells) => $cells[$day] === $shift));
                    $this->assertGreaterThanOrEqual($needs[$shift], $atWork, "Short on day {$day}, seed {$seed}");
                }
            }

            foreach ($grid as $cells) {
                foreach (array_chunk($cells, 7) as $week) {
                    $this->assertCount(1, array_keys($week, ShiftShuffler::REST, true));
                }

                $this->assertDoesNotMatchRegularExpression('/x{7}/', implode('', array_map(fn ($cell) => $cell === 0 ? '-' : 'x', $cells)));
            }
        }
    }

    public function test_rotating_moves_everyone_to_the_next_shift_each_week(): void
    {
        foreach ($this->make(10, 4, [10 => 2, 20 => 2, 30 => 2], rotate: true) as $cells) {
            $weeks = array_map(fn (array $week) => array_values(array_unique(array_filter($week))), array_chunk($cells, 7));

            foreach ($weeks as $number => $shifts) {
                $this->assertCount(1, $shifts);
                $this->assertSame($number === 0 ? $shifts[0] : [10 => 20, 20 => 30, 30 => 10][$weeks[$number - 1][0]], $shifts[0]);
            }
        }
    }

    public function test_two_shuffles_differ(): void
    {
        $this->assertNotSame($this->make(12, 2, [10 => 5, 20 => 5], seed: 1), $this->make(12, 2, [10 => 5, 20 => 5], seed: 2));
    }

    public function test_a_short_first_week_changes_shifts_on_monday(): void
    {
        // From Thursday: four days, then a full week.
        foreach ($this->make(8, 2, [10 => 3, 20 => 3], rotate: true, firstWeekday: 4) as $cells) {
            $this->assertCount(11, $cells);
            $first = array_unique(array_filter(array_slice($cells, 0, 4)));
            $second = array_unique(array_filter(array_slice($cells, 4)));
            $this->assertCount(1, $first);
            $this->assertCount(1, $second);
            $this->assertNotSame(array_values($first), array_values($second));
        }
    }

    public function test_people_who_start_or_leave_midway_only_have_their_own_days(): void
    {
        $grid = $this->make(3, 2, [10 => 1, 20 => 1], people: [1 => [0, 13], 2 => [9, 13], 3 => [0, 3]]);

        $this->assertNotContains(null, $grid[1]);
        $this->assertSame(range(0, 8), array_keys($grid[2], null, true));
        $this->assertSame(range(4, 13), array_keys($grid[3], null, true));
    }

    public function test_closed_days_count_as_rest_days(): void
    {
        foreach ($this->make(6, 1, [10 => 2, 20 => 2], closed: [1]) as $cells) {
            $this->assertSame([0], array_keys($cells, ShiftShuffler::REST, true));
        }

        foreach ($this->make(6, 1, [10 => 2, 20 => 2], rest: 2, closed: [1]) as $cells) {
            $this->assertCount(2, array_keys($cells, ShiftShuffler::REST, true));
            $this->assertSame(ShiftShuffler::REST, $cells[0]);
        }
    }

    public function test_a_rest_day_comes_in_time_after_days_worked_before(): void
    {
        $before = [1 => 6, 2 => 6, 3 => 5, 4 => 4, 5 => 3, 6 => 2, 7 => 1, 8 => 0, 9 => 3, 10 => 4, 11 => 5, 12 => 2];
        $grid = new ShiftShuffler(
            array_fill(1, 12, [0, 13]), [...range(1, 7), ...range(1, 7)], [10, 20], [10 => 5, 20 => 5],
            workedBefore: $before, random: new Randomizer(new Mt19937(1)),
        )->make(false);

        foreach ($grid as $id => $cells) {
            $this->assertLessThanOrEqual(6, $before[$id] + (int) array_search(ShiftShuffler::REST, $cells, true));
        }
    }

    public function test_too_few_people_and_one_person_still_get_a_schedule(): void
    {
        $this->assertCount(14, $this->make(1, 2, [10 => 5, 20 => 5])[1]);
        $this->assertCount(2, $this->make(2, 1, [10 => 1, 20 => 1, 30 => 1]));
    }
}
