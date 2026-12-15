<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AddAgent extends Page
{
    protected static string $routePath = '/add-agent';

    protected static ?string $slug = 'add-agent';

    protected static ?string $title = 'Add Agent';

    protected static ?string $navigationLabel = 'Add Agent';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected string $view = 'filament.pages.add-agent';

    /**
     * @return array<int, array{role: string, label: string, description: string, url: string}>
     */
    public function cards(): array
    {
        $available = UserForm::getCreateRoleOptions();

        $cards = [
            'area_sales_manager' => [
                'role' => 'area_sales_manager',
                'label' => 'Area Sales Manager (ASM)',
                'description' => 'Create an Area Sales Manager and assign the states they cover.',
                'url' => UserResource::getUrl('create', ['role' => 'area_sales_manager']),
            ],
            'community_sales_representative' => [
                'role' => 'community_sales_representative',
                'label' => 'Community Sales Representative (CSR)',
                'description' => 'Register a field-based CSR for a state and assigned cities. CSRs continue to use the existing customer, order and EPA workflows.',
                'url' => UserResource::getUrl('create', ['role' => 'community_sales_representative']),
            ],
            'merchandiser' => [
                'role' => 'merchandiser',
                'label' => 'Merchandiser',
                'description' => 'Register a merchandiser for a state and assigned cities. Merchandisers are assigned separately to a distributor or team lead.',
                'url' => UserResource::getUrl('create', ['role' => 'merchandiser']),
            ],
        ];

        return array_values(array_filter(
            $cards,
            fn (array $card): bool => array_key_exists($card['role'], $available),
        ));
    }

    public static function canAccess(): bool
    {
        return auth()->check() && UserResource::canCreate() && static::hasAgentCategory();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static function hasAgentCategory(): bool
    {
        $available = UserForm::getCreateRoleOptions();

        return array_key_exists('area_sales_manager', $available)
            || array_key_exists('community_sales_representative', $available)
            || array_key_exists('merchandiser', $available);
    }
}
