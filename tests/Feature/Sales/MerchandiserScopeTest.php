<?php

namespace Tests\Feature\Sales;

use App\Filament\Widgets\SupervisorMerchandiserListWidget;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Support\SalesScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MerchandiserScopeTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $north;

    private SalesRegion $south;

    private State $lagos;

    private State $kano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();
        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $this->south->id,
        ]);

        $this->kano = State::create([
            'name' => 'Kano',
            'code' => 'NG-KN',
            'region_id' => $region->id,
            'sales_region_id' => $this->north->id,
        ]);
    }

    public function test_merchandiser_scope_follows_the_supervisory_geography(): void
    {
        $lagosMerchandiser = User::factory()->merchandiser()->create(['state_id' => $this->lagos->id]);
        $kanoMerchandiser = User::factory()->merchandiser()->create(['state_id' => $this->kano->id]);

        $nationalSupervisor = User::factory()->nationalSupervisor()->create();
        $this->assertSame(
            [$lagosMerchandiser->id, $kanoMerchandiser->id],
            collect(SalesScope::for($nationalSupervisor)->merchandiserIds())->sort()->values()->all(),
        );

        $regionalManager = User::factory()->regionalManager()->create(['sales_region_id' => $this->south->id]);
        $this->assertSame([$lagosMerchandiser->id], SalesScope::for($regionalManager)->merchandiserIds());

        $asm = User::factory()->areaSalesManager()->create(['sales_region_id' => $this->south->id]);
        $asm->assignedStates()->attach($this->lagos);
        $this->assertSame([$lagosMerchandiser->id], SalesScope::for($asm)->merchandiserIds());

        $stateSupervisor = User::factory()->stateSupervisor()->create(['state_id' => $this->kano->id]);
        $this->assertSame([$kanoMerchandiser->id], SalesScope::for($stateSupervisor)->merchandiserIds());
    }

    public function test_supervisor_merchandiser_widget_only_lists_visible_merchandisers(): void
    {
        $lagosMerchandiser = User::factory()->merchandiser()->create([
            'name' => 'Lagos Merchandiser',
            'state_id' => $this->lagos->id,
        ]);
        $kanoMerchandiser = User::factory()->merchandiser()->create([
            'name' => 'Kano Merchandiser',
            'state_id' => $this->kano->id,
        ]);

        $this->actingAs(User::factory()->stateSupervisor()->create(['state_id' => $this->lagos->id]));

        Livewire::test(SupervisorMerchandiserListWidget::class)
            ->assertCanSeeTableRecords([$lagosMerchandiser])
            ->assertCanNotSeeTableRecords([$kanoMerchandiser]);
    }
}
