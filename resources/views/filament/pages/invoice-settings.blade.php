<x-filament-panels::page>
    {{ $this->form }}

    <div class="mt-6">
        <x-filament::button wire:click="save" icon="heroicon-o-check">
            Save Invoice Settings
        </x-filament::button>
    </div>
</x-filament-panels::page>
