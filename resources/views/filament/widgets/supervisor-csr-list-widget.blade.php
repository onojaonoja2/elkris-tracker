<x-filament-widgets::widget class="fi-wi-table">
    <x-filament::tabs class="mb-4">
        <x-filament::tabs.item
            wire:click="setStatusTab('active')"
            :active="$statusTab === 'active'"
        >
            Active CSRs
        </x-filament::tabs.item>

        <x-filament::tabs.item
            wire:click="setStatusTab('suspended')"
            :active="$statusTab === 'suspended'"
        >
            Suspended CSRs
        </x-filament::tabs.item>
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-widgets::widget>
