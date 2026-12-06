<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin->value,
        ]);
    }

    public function manager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Manager->value,
        ]);
    }

    public function supervisor(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Supervisor->value,
            'supervisor_scope' => 'national',
        ]);
    }

    public function nationalSupervisor(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Supervisor->value,
            'supervisor_scope' => 'national',
        ]);
    }

    public function stateSupervisor(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Supervisor->value,
            'supervisor_scope' => 'state',
        ]);
    }

    public function regionalManager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::RegionalManager->value,
        ]);
    }

    public function areaSalesManager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::AreaSalesManager->value,
        ]);
    }

    public function lead(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Lead->value,
        ]);
    }

    public function rep(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Rep->value,
        ]);
    }

    public function fieldAgent(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::FieldAgent->value,
        ]);
    }

    public function communitySalesRepresentative(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::CommunitySalesRepresentative->value,
        ]);
    }

    public function merchandiser(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Merchandiser->value,
        ]);
    }

    public function openMarket(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::OpenMarket->value,
        ]);
    }

    public function retailMarket(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::RetailMarket->value,
        ]);
    }

    public function accountant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Accountant->value,
        ]);
    }

    public function generalAccountant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::GeneralAccountant->value,
        ]);
    }

    public function auditor(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Auditor->value,
        ]);
    }

    public function procurementOfficer(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::ProcurementOfficer->value,
        ]);
    }

    public function sales(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Sales->value,
        ]);
    }

    public function productionManagement(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::ProductionManagement->value,
        ]);
    }

    public function warehouseManager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::WarehouseManager->value,
        ]);
    }

    public function generalManager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::GeneralManager->value,
        ]);
    }

    public function hr(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Hr->value,
        ]);
    }
}
