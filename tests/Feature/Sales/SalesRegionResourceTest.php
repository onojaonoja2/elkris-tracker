<?php

namespace Tests\Feature\Sales;

use App\Filament\Resources\SalesRegions\Pages\CreateSalesRegion;
use App\Filament\Resources\SalesRegions\Pages\EditSalesRegion;
use App\Filament\Resources\SalesRegions\SalesRegionResource;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SalesRegionResourceTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $north;

    private SalesRegion $south;

    private State $lagos;

    private State $kogi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();
        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();

        $southWest = Region::create(['name' => 'South West', 'code' => 'SW']);
        $northCentral = Region::create(['name' => 'North Central', 'code' => 'NC']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $southWest->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->kogi = State::create([
            'name' => 'Kogi',
            'code' => 'NG-KO',
            'region_id' => $northCentral->id,
            'sales_region_id' => $this->north->id,
        ]);

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_admin_can_create_a_zone_through_the_form(): void
    {
        Livewire::test(CreateSalesRegion::class)
            ->fillForm([
                'name' => 'Central Zone',
                'code' => 'CENTRAL',
                'states' => [$this->lagos->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $zone = SalesRegion::query()->where('code', 'CENTRAL')->firstOrFail();

        $this->assertDatabaseHas('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => $zone->id,
        ]);
    }

    public function test_admin_can_create_a_zone_with_attached_states(): void
    {
        $zone = SalesRegion::query()->create([
            'name' => 'Central Zone',
            'code' => 'CENTRAL',
        ]);

        Livewire::test(EditSalesRegion::class, ['record' => $zone->id])
            ->fillForm([
                'name' => 'Central Zone',
                'code' => 'CENTRAL',
                'states' => [$this->lagos->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => $zone->id,
        ]);
    }

    public function test_admin_can_move_states_between_zones(): void
    {
        Livewire::test(EditSalesRegion::class, ['record' => $this->north->id])
            ->fillForm([
                'name' => $this->north->name,
                'code' => $this->north->code,
                'states' => [$this->lagos->id, $this->kogi->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => $this->north->id,
        ]);
        $this->assertDatabaseHas('states', [
            'id' => $this->kogi->id,
            'sales_region_id' => $this->north->id,
        ]);
        $this->assertDatabaseMissing('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => $this->south->id,
        ]);
    }

    public function test_removing_a_state_from_a_zone_unassigns_it(): void
    {
        Livewire::test(EditSalesRegion::class, ['record' => $this->south->id])
            ->fillForm([
                'name' => $this->south->name,
                'code' => $this->south->code,
                'states' => [],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('states', [
            'id' => $this->lagos->id,
            'sales_region_id' => null,
        ]);
    }

    public function test_only_unused_zones_can_be_deleted(): void
    {
        $unused = SalesRegion::query()->create([
            'name' => 'Unused Zone',
            'code' => 'UNUSED',
        ]);

        $this->assertTrue(SalesRegionResource::canDelete($unused));
        $this->assertFalse(SalesRegionResource::canDelete($this->north));
        $this->assertFalse(SalesRegionResource::canDelete($this->south));
    }

    public function test_only_admin_and_general_manager_can_access_sales_zones(): void
    {
        $this->assertTrue(SalesRegionResource::canViewAny());
        $this->assertTrue(SalesRegionResource::canCreate());

        $this->actingAs(User::factory()->sales()->create());

        $this->assertFalse(SalesRegionResource::canViewAny());
        $this->assertFalse(SalesRegionResource::canCreate());
    }
}
