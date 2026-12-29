<?php

namespace Tests\Feature\Company;

use App\Enums\BusinessType;
use App\Models\Company;
use App\Models\Position;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

class CompanyProfileTest extends CompanyTestCase
{
    public function test_the_first_save_creates_the_company_and_makes_the_user_its_owner(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('company.profile.edit'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('profile', null));

        $payload = ['name' => 'Bayani Trading Corp.', 'owner_id' => $this->user->id];
        $this->post(route('company.profile.update'), $payload)->assertSessionHasNoErrors();
        $this->post(route('company.profile.update'), [...$payload, 'city' => 'Pasig'])->assertSessionHasNoErrors();

        $company = $user->refresh()->company;
        $this->assertNotNull($company);
        $this->assertTrue($company->isOwnedBy($user));
        $this->assertSame('Pasig', $company->city);
        $this->assertSame(3, Company::query()->count());
    }

    public function test_only_the_owner_can_see_and_change_the_profile(): void
    {
        $member = User::factory()->create();
        $member->company()->associate($this->company)->save();

        $this->actingAs($member)->get(route('company.profile.edit'))->assertForbidden();
        $this->post(route('company.profile.update'), ['name' => 'Taken over'])->assertForbidden();
        $this->assertNotSame('Taken over', $this->company->refresh()->name);
    }

    public function test_government_numbers_are_optional_and_checked_by_digit_count(): void
    {
        $this->post(route('company.profile.update'), [
            'name' => 'A', 'tin' => '123-456-789-00000', 'sss_number' => '03-1234567-8',
            'philhealth_number' => '12-345678901-2', 'pagibig_number' => '1234 5678 9012',
        ])->assertSessionHasNoErrors();

        $this->post(route('company.profile.update'), [
            'name' => '', 'tin' => '12-34', 'sss_number' => 'abc1234567', 'philhealth_number' => '1',
            'pagibig_number' => '1', 'zip_code' => '12', 'email' => 'x', 'phone' => 'none',
        ])->assertSessionHasErrors([
            'name', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'zip_code', 'email', 'phone',
        ]);
    }

    public function test_logo_upload_replacement_and_removal(): void
    {
        Storage::fake('local');

        $this->post(route('company.profile.update'), ['name' => 'A', 'logo' => UploadedFile::fake()->image('logo.png', 200, 200)])
            ->assertSessionHasNoErrors();
        $first = $this->company->refresh()->logo_path;
        Storage::disk('local')->assertExists((string) $first);
        $this->get(route('company.logo'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->post(route('company.profile.update'), ['name' => 'A', 'logo' => UploadedFile::fake()->image('new.png')]);
        Storage::disk('local')->assertMissing((string) $first);

        // The route only ever serves the logo of the user's own company.
        $this->actingAs($this->otherCompany->owner()->sole())->get(route('company.logo'))->assertNotFound();

        $this->actingAs($this->user->refresh())->post(route('company.profile.update'), ['name' => 'A', 'remove_logo' => true]);
        $this->assertNull($this->company->refresh()->logo_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unsafe_or_large_logos_are_refused(): void
    {
        Storage::fake('local');

        foreach ([
            UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;'),
            UploadedFile::fake()->image('logo.png')->size(1500),
        ] as $file) {
            $this->post(route('company.profile.update'), ['name' => 'A', 'logo' => $file])->assertSessionHasErrors('logo');
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_deleting_a_company_removes_its_records(): void
    {
        Position::factory()->for($this->company)->create();
        Position::factory()->for($this->otherCompany)->create();

        $this->company->delete();

        $this->assertDatabaseCount('positions', 1);
        $this->assertDatabaseCount('departments', 1);
        $this->assertNull($this->user->refresh()->company_id);
    }

    public function test_deleting_the_only_account_deletes_the_company(): void
    {
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

        $this->assertModelMissing($this->company);
        $this->assertModelExists($this->otherCompany);
    }

    public function test_the_business_type_is_optional_and_must_be_on_the_list(): void
    {
        $this->post(route('company.profile.update'), ['name' => 'Acme', 'business_type' => 'retail'])->assertSessionHasNoErrors();
        $this->assertSame(BusinessType::Retail, $this->company->refresh()->business_type);

        $this->post(route('company.profile.update'), ['name' => 'Acme', 'business_type' => 'banking'])->assertSessionHasErrors('business_type');
        $this->post(route('company.profile.update'), ['name' => 'Acme', 'business_type' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->company->refresh()->business_type);
    }
}
