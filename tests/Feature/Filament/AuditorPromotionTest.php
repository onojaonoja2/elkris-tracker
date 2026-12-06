<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditorPromotionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_an_auditor_directly(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Direct Auditor',
                'email' => 'direct-auditor@example.com',
                'password' => 'secret-password',
                'role' => 'auditor',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'direct-auditor@example.com',
            'role' => 'auditor',
        ]);
    }

    public function test_general_manager_can_create_an_auditor_directly(): void
    {
        $generalManager = User::factory()->generalManager()->create();
        $this->actingAs($generalManager);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'GM Auditor',
                'email' => 'gm-auditor@example.com',
                'password' => 'secret-password',
                'role' => 'auditor',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'gm-auditor@example.com',
            'role' => 'auditor',
        ]);
    }

    public function test_general_accountant_cannot_create_an_auditor_directly(): void
    {
        $generalAccountant = User::factory()->generalAccountant()->create();
        $this->actingAs($generalAccountant);

        $this->assertArrayNotHasKey('auditor', UserForm::getCreateRoleOptions());
    }

    public function test_admin_can_assign_auditor_directly_on_edit(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $sales->id])
            ->fillForm([
                'role' => 'auditor',
                'password' => 'secret-password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('auditor', $sales->fresh()->role);
    }

    public function test_admin_can_promote_an_accountant_to_auditor(): void
    {
        $admin = User::factory()->admin()->create();
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $accountant->id])
            ->assertActionVisible('promoteToAuditor')
            ->callAction('promoteToAuditor');

        $this->assertSame('auditor', $accountant->fresh()->role);
    }

    public function test_general_manager_can_promote_a_general_accountant_to_auditor(): void
    {
        $generalManager = User::factory()->generalManager()->create();
        $generalAccountant = User::factory()->generalAccountant()->create();

        $this->actingAs($generalManager);

        Livewire::test(EditUser::class, ['record' => $generalAccountant->id])
            ->assertActionVisible('promoteToAuditor')
            ->callAction('promoteToAuditor');

        $this->assertSame('auditor', $generalAccountant->fresh()->role);
    }

    public function test_general_accountant_cannot_promote_to_auditor(): void
    {
        $generalAccountant = User::factory()->generalAccountant()->create();
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($generalAccountant);

        Livewire::test(EditUser::class, ['record' => $accountant->id])
            ->assertActionHidden('promoteToAuditor');
    }

    public function test_only_accountants_and_general_accountants_can_be_promoted(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $sales->id])
            ->assertActionHidden('promoteToAuditor');
    }
}
