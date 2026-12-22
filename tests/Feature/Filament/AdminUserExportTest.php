<?php

namespace Tests\Feature\Filament;

use App\Filament\Exports\AdminUserExporter;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\Exports\Models\Export as ExportModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUserExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_see_the_export_users_action(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertActionVisible('export');
    }

    public function test_non_admin_roles_cannot_see_the_export_users_action(): void
    {
        foreach ([
            User::factory()->manager()->create(),
            User::factory()->supervisor()->create(),
        ] as $user) {
            $this->actingAs($user);

            Livewire::test(ListUsers::class)
                ->assertActionHidden('export');
        }
    }

    public function test_admin_user_exporter_has_the_four_requested_columns(): void
    {
        $columns = AdminUserExporter::getColumns();

        $this->assertSame(
            ['name', 'email', 'is_active', 'role'],
            array_map(fn ($column): string => $column->getName(), $columns),
        );

        $this->assertSame(
            ['Name', 'Email', 'Status', 'Primary Role'],
            array_map(fn ($column): string => $column->getLabel(), $columns),
        );
    }

    public function test_admin_user_exporter_formats_status_and_primary_role(): void
    {
        $activeUser = User::factory()->accountant()->create([
            'name' => 'Ada Accountant',
            'email' => 'ada@example.com',
            'is_active' => true,
        ]);

        $suspendedUser = User::factory()->communitySalesRepresentative()->create([
            'name' => 'Sam CSR',
            'email' => 'sam@example.com',
            'is_active' => false,
        ]);

        $exporter = new AdminUserExporter(
            new ExportModel,
            [
                'name' => 'Name',
                'email' => 'Email',
                'is_active' => 'Status',
                'role' => 'Primary Role',
            ],
            [],
        );

        $this->assertSame(
            ['Ada Accountant', 'ada@example.com', 'Active', 'Accountant'],
            $exporter($activeUser),
        );

        $this->assertSame(
            ['Sam CSR', 'sam@example.com', 'Suspended', 'Community Sales Rep'],
            $exporter($suspendedUser),
        );
    }
}
