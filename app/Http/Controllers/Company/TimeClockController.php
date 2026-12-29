<?php

namespace App\Http\Controllers\Company;

use App\Enums\AuditAction;
use App\Enums\AuditModule;
use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\TimeClockRequest;
use App\Models\Company;
use App\Models\TimeClockSetting;
use App\Models\WorkSite;
use App\Support\Audit\Audit;
use App\Support\TimeClock\OfficeNetwork;
use App\Support\TimeClock\TimeClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The owner's settings for timing in and out from the employee portal.
 */
class TimeClockController extends Controller
{
    use ShowsToasts;

    public function edit(Request $request): Response
    {
        $company = $request->user()->company ?? abort(403);
        $saved = TimeClock::setting($company);

        return Inertia::render('company/time-clock', [
            'isReady' => TimeClock::isReady(),
            'isSaved' => $saved !== null,
            'settings' => $saved === null ? TimeClock::defaults() : [
                'is_enabled' => $saved->is_enabled,
                'outside_rule' => $saved->outside_rule->value,
                'sites' => TimeClock::sites($company)->map(fn (WorkSite $site) => $site->only(['id', 'name', 'latitude', 'longitude', 'radius_m']))->values(),
                'networks' => $saved->networks,
            ],
            'network' => OfficeNetwork::of($request->ip()),
        ]);
    }

    public function update(TimeClockRequest $request): RedirectResponse
    {
        $company = $request->company();
        /** @var array{is_enabled: bool, outside_rule: string, sites: list<array{id?: int|null, name: string, latitude: float, longitude: float, radius_m: int}>, networks: list<string>} $values */
        $values = $request->validated();

        DB::transaction(function () use ($company, $values): void {
            Company::query()->whereKey($company->id)->lockForUpdate()->first();

            $setting = TimeClock::setting($company) ?? new TimeClockSetting;
            $setting->company()->associate($company);
            $setting->fill(['is_enabled' => $values['is_enabled'], 'outside_rule' => $values['outside_rule'], 'networks' => $values['networks']]);
            $isNew = ! $setting->exists;
            $changes = [];

            foreach (['is_enabled' => 'On', 'outside_rule' => 'Outside the work sites', 'networks' => 'Office networks'] as $field => $label) {
                if ($setting->isDirty($field)) {
                    $changes[] = ['label' => $label];
                }
            }

            $setting->save();

            if ($this->saveSites($company, $values['sites'])) {
                $changes[] = ['label' => 'Work sites'];
            }

            // Only names what changed. Places and addresses stay out of the log.
            if ($isNew || $changes !== []) {
                Audit::record(
                    AuditModule::Company, $isNew ? AuditAction::Added : AuditAction::Changed,
                    'Saved the time clock settings. Employees '.($setting->is_enabled ? 'can' : 'cannot').' time in from the portal.',
                    $setting, $isNew ? [] : $changes,
                );
            }
        });

        return $this->backWithToast(__('Time clock saved.'));
    }

    /**
     * Update, add and remove work sites. True when anything changed.
     *
     * @param  list<array{id?: int|null, name: string, latitude: float, longitude: float, radius_m: int}>  $rows
     */
    private function saveSites(Company $company, array $rows): bool
    {
        $held = TimeClock::sites($company)->keyBy('id');
        $isChanged = false;

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $site = $held->pull((int) $id) ?? new WorkSite;
            unset($row['id']);
            $site->fill([...$row, 'latitude' => round((float) $row['latitude'], 7), 'longitude' => round((float) $row['longitude'], 7)]);
            $site->company()->associate($company);
            $isChanged = $isChanged || $site->isDirty();
            $site->save();
        }

        foreach ($held as $site) {
            $site->delete();
            $isChanged = true;
        }

        return $isChanged;
    }
}
