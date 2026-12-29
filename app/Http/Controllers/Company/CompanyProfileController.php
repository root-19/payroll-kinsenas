<?php

namespace App\Http\Controllers\Company;

use App\Enums\BusinessType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Company\CompanyProfileRequest;
use App\Models\Company;
use App\Models\User;
use App\Support\SetupProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyProfileController extends Controller
{
    /**
     * Show the company profile form.
     */
    public function edit(Request $request): Response
    {
        $company = $request->user()->company;

        abort_if($company !== null && ! $company->isOwnedBy($request->user()), 403);

        return Inertia::render('company/profile', [
            'profile' => $company === null ? null : [
                ...$company->only([
                    'name', 'trade_name', 'business_type', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number',
                    'address', 'city', 'province', 'zip_code', 'email', 'phone',
                ]),
                'logo_url' => $company->logoUrl(),
            ],
            'accountEmail' => $request->user()->email,
            'businessTypes' => BusinessType::options(),
            'setupNext' => $company === null
                ? null
                : SetupProgress::next($company, $request->route()?->getName()),
        ]);
    }

    /**
     * Save the profile. The first save creates the company, with the user as
     * its owner.
     */
    public function update(CompanyProfileRequest $request): RedirectResponse
    {
        $created = DB::transaction(function () use ($request): bool {
            // Lock the user, so that a double submit cannot create two companies.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $company = $user->company ?? new Company;

            abort_if($company->exists && ! $company->isOwnedBy($user), 403);

            // The column is missing until the latest migration has been run.
            $withoutType = Schema::hasColumn('companies', 'business_type') ? [] : ['business_type'];

            $company->fill($request->safe()->except(['logo', 'remove_logo', ...$withoutType]));
            $company->owner_id = $user->id;

            $oldLogo = $company->logo_path;

            if ($request->hasFile('logo')) {
                $company->logo_path = $request->file('logo')->store('company-logos', Company::LOGO_DISK) ?: $oldLogo;
            } elseif ($request->boolean('remove_logo')) {
                $company->logo_path = null;
            }

            $company->save();

            if ($oldLogo !== null && $oldLogo !== $company->logo_path) {
                DB::afterCommit(fn () => Storage::disk(Company::LOGO_DISK)->delete($oldLogo));
            }

            if ($company->wasRecentlyCreated) {
                $user->company()->associate($company)->save();
            }

            return $company->wasRecentlyCreated;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $created
                ? __('Company created.')
                : __('Company profile saved.'),
        ]);

        return to_route('company.profile.edit');
    }

    /**
     * Show the logo of the user's own company.
     */
    public function logo(Request $request): StreamedResponse
    {
        $path = $request->user()->company?->logo_path;

        abort_if($path === null || ! Storage::disk(Company::LOGO_DISK)->exists($path), 404);

        return Storage::disk(Company::LOGO_DISK)->response($path, headers: [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
