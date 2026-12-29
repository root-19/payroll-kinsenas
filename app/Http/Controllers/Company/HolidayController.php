<?php

namespace App\Http\Controllers\Company;

use App\Enums\HolidayType;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\SavesPresets;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\HolidayRequest;
use App\Models\Company;
use App\Models\Holiday;
use App\Support\PayPeriods;
use App\Support\PhilippineHolidays;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    use ListsRecords, SavesPresets, ShowsToasts;

    public function index(Request $request): Response
    {
        $company = $this->company($request);
        $thisYear = PayPeriods::today()->year;
        $search = $this->filter($request, 'search');
        $type = HolidayType::tryFrom($this->filter($request, 'type') ?? '')?->value;
        $year = (int) $this->filter($request, 'year');
        $year = $year >= 2000 && $year <= 2100 ? $year : $thisYear;

        $query = $company->holidays()->whereBetween('date', ["{$year}-01-01", "{$year}-12-31"]);
        $yearTotal = $query->count();
        $this->search($query, $search, ['name']);

        if ($type !== null) {
            $query->where('type', $type);
        }

        ['rows' => $rows, 'sort' => $sort, 'direction' => $direction] = $this->page(
            $request,
            $query,
            ['date', 'name'],
            fn (Holiday $holiday) => $holiday->only(['id', 'name', 'date', 'type']),
        );

        // Offer every year that has holidays, plus this year and the next.
        $years = $company->holidays()->pluck('date')
            ->map(fn (string $date) => (int) substr($date, 0, 4))
            ->merge([$year, $thisYear, $thisYear + 1])
            ->unique()->sort()->values();

        return Inertia::render('company/holidays', [
            'holidays' => $rows,
            'years' => $years,
            'yearTotal' => $yearTotal,
            'types' => HolidayType::options(),
            'presets' => $this->missingPresets(PhilippineHolidays::presets($year), $company->holidays(), $this->identity()),
            'proclamation' => PhilippineHolidays::proclamation($year),
            'filters' => ['year' => (string) $year, ...compact('search', 'type', 'sort', 'direction')],
        ]);
    }

    public function store(HolidayRequest $request): RedirectResponse
    {
        $request->company()->holidays()->create($request->validated());

        return $this->backWithToast(__('Holiday added.'));
    }

    public function update(HolidayRequest $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($request->validated());

        return $this->backWithToast(__('Holiday saved.'));
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return $this->backWithToast(__('Holiday deleted.'));
    }

    /**
     * Save the reviewed national holidays.
     */
    public function storePresets(Request $request): RedirectResponse
    {
        $added = $this->savePresets(
            $request,
            PhilippineHolidays::allPresets(),
            fn (Company $company) => $company->holidays(),
            HolidayRequest::class,
            $this->identity(),
        );

        return $this->backWithPresetToast($added, 'holiday', 'holidays');
    }

    /**
     * @return Closure(array<string, mixed>): list<string>
     */
    private function identity(): Closure
    {
        return fn (array $values) => ["{$values['date']} {$values['name']}"];
    }
}
