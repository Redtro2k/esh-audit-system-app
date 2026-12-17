<?php

use App\Filament\Pages\Tenancy\RegisterDealer;
use App\Filament\Pages\NewLogin;
use App\Filament\Resources\Observations\ObservationResource;
use App\Filament\Resources\Observations\Pages\EditObservation;
use App\Filament\Resources\Teams\TeamResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\ConcernCategory;
use App\Models\Dealer;
use App\Models\Department;
use App\Models\Observation;
use App\Models\User;
use App\Support\AnalyticsObservationScope;
use App\Support\ObservationAnalyticsCache;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant(null, isQuiet: true);
});

afterEach(function () {
    Filament::setTenant(null, isQuiet: true);
});

test('GM login and tenant menu use assigned dealers only', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));
    $balintawak = Dealer::query()->create(['acronym' => 'TBK', 'name' => 'Toyota Balintawak']);
    $tne = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $tnesc = Dealer::query()->create(['acronym' => 'TNESC', 'name' => 'Toyota North Edsa Service Center']);
    $user->dealers()->attach([$tne->id, $tnesc->id]);

    expect($user->getTenants(Filament::getPanel('admin'))->modelKeys())->toBe([$tne->id, $tnesc->id])
        ->and(Filament::getUserDefaultTenant($user)->is($tne))->toBeTrue()
        ->and($user->canAccessTenant($balintawak))->toBeFalse();

    $this->actingAs($user)->get('/admin')->assertRedirect(Filament::getPanel('admin')->getUrl($tne));
    $this->get('/admin/dealer/'.$balintawak->id)->assertNotFound();
});

test('GM credentials redirect to an assigned tenant after login', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));
    Dealer::query()->create(['acronym' => 'TBK', 'name' => 'Toyota Balintawak']);
    $tne = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $user->dealers()->attach($tne);

    Livewire::test(NewLogin::class)
        ->fillForm(['login' => $user->username, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getPanel('admin')->getUrl($tne));

    $this->assertAuthenticatedAs($user);
});

test('accounts without dealer membership cannot enter the panel', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));

    Livewire::test(NewLogin::class)
        ->fillForm(['login' => $user->username, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasFormErrors(['login']);

    $this->assertGuest();
});

test('revoking membership immediately removes tenant access even with loaded relationships', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));
    $dealer = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa', 'created_by' => $user->id]);
    $user->dealers()->attach($dealer);
    $user->load('dealers');
    $user->dealers()->detach($dealer);

    expect($user->getTenants(Filament::getPanel('admin')))->toBeEmpty()
        ->and($user->canAccessTenant($dealer))->toBeFalse();
});

test('creating a dealer does not grant non-developers membership', function () {
    $user = User::factory()->create();
    $dealer = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa', 'created_by' => $user->id]);

    expect($user->getTenants(Filament::getPanel('admin')))->toBeEmpty()
        ->and($user->canAccessTenant($dealer))->toBeFalse();

    $user->assignRole(Role::findOrCreate('developer'));

    expect($user->canAccessTenant($dealer))->toBeTrue();
});

test('analytics caches are isolated when a user switches dealers', function () {
    $user = User::factory()->create();
    $tne = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $tnesc = Dealer::query()->create(['acronym' => 'TNESC', 'name' => 'Toyota North Edsa Service Center']);
    $user->dealers()->attach([$tne->id, $tnesc->id]);
    $this->actingAs($user);

    Filament::setTenant($tne, isQuiet: true);
    expect(ObservationAnalyticsCache::remember('tenancy-test', [], 60, fn () => 3))->toBe(3);

    Filament::setTenant($tnesc, isQuiet: true);
    expect(ObservationAnalyticsCache::remember('tenancy-test', [], 60, fn () => 7))->toBe(7);

    Filament::setTenant($tne, isQuiet: true);
    expect(ObservationAnalyticsCache::remember('tenancy-test', [], 60, fn () => 99))->toBe(3);
});

test('GM observation queries stay within assigned dealers without a panel scope', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));
    $assigned = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $other = Dealer::query()->create(['acronym' => 'TBK', 'name' => 'Toyota Balintawak']);
    $user->dealers()->attach($assigned);
    $category = ConcernCategory::query()->create(['name' => 'Safety']);
    $attributes = ['area' => 'Warehouse', 'pic_id' => $user->id, 'auditor_id' => $user->id, 'concern_type' => (string) $category->id, 'concern' => 'Check the loading dock.'];
    $allowed = Observation::query()->create([...$attributes, 'dealer_id' => $assigned->id]);
    Observation::query()->create([...$attributes, 'dealer_id' => $other->id]);
    $this->actingAs($user);

    expect(AnalyticsObservationScope::query()->pluck('id')->all())->toBe([$allowed->id])
        ->and(AnalyticsObservationScope::query($other->id)->exists())->toBeFalse()
        ->and(ObservationResource::applyObservationVisibility(Observation::query(), $user)->pluck('id')->all())->toBe([$allowed->id]);
});

test('analytics uses the active dealer even when multiple dealers are assigned', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('gm'));
    $tne = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $tnesc = Dealer::query()->create(['acronym' => 'TNESC', 'name' => 'Toyota North Edsa Service Center']);
    $user->dealers()->attach([$tne->id, $tnesc->id]);
    $category = ConcernCategory::query()->create(['name' => 'Safety']);
    $attributes = ['area' => 'Warehouse', 'pic_id' => $user->id, 'auditor_id' => $user->id, 'concern_type' => (string) $category->id, 'concern' => 'Check the loading dock.'];
    $first = Observation::query()->create([...$attributes, 'dealer_id' => $tne->id]);
    $second = Observation::query()->create([...$attributes, 'dealer_id' => $tnesc->id]);
    $this->actingAs($user);

    Filament::setTenant($tne, isQuiet: true);
    expect(AnalyticsObservationScope::query()->pluck('id')->all())->toBe([$first->id])
        ->and(AnalyticsObservationScope::query($tnesc->id)->exists())->toBeFalse();

    Filament::setTenant($tnesc, isQuiet: true);
    expect(AnalyticsObservationScope::query()->pluck('id')->all())->toBe([$second->id]);
});

test('observation edits cannot move tenants or assign a PIC from another dealer', function () {
    Storage::fake('public');
    $proof = UploadedFile::fake()->image('proof.jpg')->store('concerns', 'public');
    $department = Department::query()->create(['name' => 'Operations']);
    $auditor = User::factory()->create(['department_id' => $department->id]);
    $auditor->assignRole(Role::findOrCreate('auditor'));
    $tne = Dealer::query()->create(['acronym' => 'TNE', 'name' => 'Toyota North Edsa']);
    $tnesc = Dealer::query()->create(['acronym' => 'TNESC', 'name' => 'Toyota North Edsa Service Center']);
    $auditor->dealers()->attach([$tne->id, $tnesc->id]);
    $pic = User::factory()->create(['department_id' => $department->id]);
    $pic->assignRole(Role::findOrCreate('representative'));
    $pic->dealers()->attach($tne);
    $otherPic = User::factory()->create(['department_id' => $department->id]);
    $otherPic->assignRole('representative');
    $otherPic->dealers()->attach($tnesc);
    $category = ConcernCategory::query()->create(['name' => 'Safety']);
    $observation = Observation::query()->create([
        'area' => 'Warehouse', 'pic_id' => $pic->id, 'auditor_id' => $auditor->id,
        'dealer_id' => $tne->id, 'concern_type' => (string) $category->id, 'concern' => 'Check the loading dock.',
        'capture_concern' => [$proof],
    ]);
    $this->actingAs($auditor);
    Filament::bootCurrentPanel();
    Filament::setTenant($tne, isQuiet: true);

    $page = Livewire::test(EditObservation::class, ['record' => $observation->getRouteKey()])
        ->set('data.dealer_id', $tnesc->id)
        ->set('data.pic_id', $otherPic->id)
        ->call('save')
        ->assertHasFormErrors(['pic_id']);

    expect($observation->fresh()->pic_id)->toBe($pic->id);

    $page->set('data', array_replace($page->get('data'), [
        'dealer_id' => $tnesc->id,
        'pic_id' => $pic->id,
        'pic_assignment' => $tne->id.':'.$pic->id,
    ]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($observation->fresh()->dealer_id)->toBe($tne->id);
});

test('users can only switch to dealers they are allowed to access', function () {
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('auditor'));

    $assignedDealer = Dealer::query()->create(['acronym' => 'ALPHA', 'name' => 'Alpha Motors']);
    $alsoAssignedDealer = Dealer::query()->create(['acronym' => 'BRAVO', 'name' => 'Bravo Motors']);
    $unassignedDealer = Dealer::query()->create(['acronym' => 'CHARLIE', 'name' => 'Charlie Motors']);

    $user->dealers()->attach([$assignedDealer->id, $alsoAssignedDealer->id]);

    expect($user->getTenants(Filament::getPanel('admin'))->modelKeys())
        ->toBe([$assignedDealer->id, $alsoAssignedDealer->id])
        ->and($user->canAccessTenant($assignedDealer))->toBeTrue()
        ->and($user->canAccessTenant($unassignedDealer))->toBeFalse();
});

test('observations are scoped and associated with the active dealer', function () {
    $department = Department::query()->create(['name' => 'Operations']);
    $user = User::factory()->create(['department_id' => $department->id]);
    $user->assignRole(Role::findOrCreate('auditor'));

    $activeDealer = Dealer::query()->create(['acronym' => 'ALPHA', 'name' => 'Alpha Motors']);
    $otherDealer = Dealer::query()->create(['acronym' => 'BRAVO', 'name' => 'Bravo Motors']);
    $user->dealers()->attach([$activeDealer->id, $otherDealer->id]);
    $category = ConcernCategory::query()->create(['name' => 'Safety']);

    $this->actingAs($user);

    $activeObservation = Observation::query()->create([
        'area' => 'Alpha warehouse',
        'dealer_id' => $activeDealer->id,
        'pic_id' => $user->id,
        'auditor_id' => $user->id,
        'concern_type' => (string) $category->id,
        'concern' => 'Check the loading dock.',
    ]);
    $otherObservation = Observation::query()->create([
        'area' => 'Bravo warehouse',
        'dealer_id' => $otherDealer->id,
        'pic_id' => $user->id,
        'auditor_id' => $user->id,
        'concern_type' => (string) $category->id,
        'concern' => 'Check the loading dock.',
    ]);

    Filament::bootCurrentPanel();
    Filament::setTenant($activeDealer, isQuiet: true);

    expect(ObservationResource::getEloquentQuery()->pluck('id')->all())
        ->toBe([$activeObservation->id])
        ->and(ObservationResource::isScopedToTenant())->toBeTrue()
        ->and(TeamResource::isScopedToTenant())->toBeTrue()
        ->and(UserResource::isScopedToTenant())->toBeTrue();

    $createdObservation = Observation::query()->create([
        'area' => 'Automatically associated',
        'dealer_id' => $otherDealer->id,
        'pic_id' => $user->id,
        'auditor_id' => $user->id,
        'concern_type' => (string) $category->id,
        'concern' => 'This must remain with the active dealer.',
    ]);

    expect($createdObservation->dealer_id)->toBe($activeDealer->id)
        ->and(Observation::query()->withoutGlobalScopes()->findOrFail($otherObservation->id)->dealer_id)
        ->toBe($otherDealer->id);
});

test('only developers can register a new dealer tenant', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(RegisterDealer::canView())->toBeFalse();

    $user->assignRole(Role::findOrCreate('developer'));

    expect(RegisterDealer::canView())->toBeTrue();
});

test('dealer admins manage only users and observations within their active dealer', function () {
    $department = Department::query()->create(['name' => 'Operations']);
    $admin = User::factory()->create(['department_id' => $department->id]);
    $admin->assignRole(Role::findOrCreate('admin'));

    $activeDealer = Dealer::query()->create(['acronym' => 'ALPHA', 'name' => 'Alpha Motors']);
    $otherDealer = Dealer::query()->create(['acronym' => 'BRAVO', 'name' => 'Bravo Motors']);
    $admin->dealers()->attach($activeDealer);

    $member = User::factory()->create(['department_id' => $department->id]);
    $member->assignRole(Role::findOrCreate('auditor'));
    $member->dealers()->attach($activeDealer);

    $developer = User::factory()->create(['department_id' => $department->id]);
    $developer->assignRole(Role::findOrCreate('developer'));
    $developer->dealers()->attach($activeDealer);

    $otherDealerMember = User::factory()->create(['department_id' => $department->id]);
    $otherDealerMember->assignRole('auditor');
    $otherDealerMember->dealers()->attach($otherDealer);

    $category = ConcernCategory::query()->create(['name' => 'Safety']);
    $activeObservation = Observation::query()->create([
        'area' => 'Alpha warehouse',
        'dealer_id' => $activeDealer->id,
        'pic_id' => $member->id,
        'auditor_id' => $member->id,
        'concern_type' => (string) $category->id,
        'concern' => 'Check the loading dock.',
    ]);
    $otherObservation = Observation::query()->create([
        'area' => 'Bravo warehouse',
        'dealer_id' => $otherDealer->id,
        'pic_id' => $otherDealerMember->id,
        'auditor_id' => $otherDealerMember->id,
        'concern_type' => (string) $category->id,
        'concern' => 'Check the loading dock.',
    ]);

    $this->actingAs($admin);
    Filament::bootCurrentPanel();
    Filament::setTenant($activeDealer, isQuiet: true);

    $visibleUserIds = UserResource::getEloquentQuery()->pluck('id')->all();
    $visibleObservationIds = ObservationResource::getEloquentQuery()->pluck('id')->all();

    expect(UserResource::canManageUsers())->toBeFalse()
        ->and(UserResource::canManageTenantUsers())->toBeTrue()
        ->and(UserResource::canManageTenantUsers($developer))->toBeFalse()
        ->and(TeamResource::canCreate())->toBeTrue()
        ->and($visibleUserIds)->toContain($admin->id, $member->id)
        ->not->toContain($developer->id, $otherDealerMember->id)
        ->and($visibleObservationIds)->toContain($activeObservation->id)
        ->not->toContain($otherObservation->id)
        ->and(ObservationResource::canDelete($activeObservation))->toBeTrue()
        ->and(ObservationResource::canDelete($otherObservation))->toBeFalse();
});
