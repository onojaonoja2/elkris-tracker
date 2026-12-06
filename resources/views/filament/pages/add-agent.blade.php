<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-gray-900">Choose an agent category</h3>
            <p class="mt-1 text-sm text-gray-500">Both categories are registered through the same user creation process, but they have separate assignment and reporting rules.</p>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @forelse ($this->cards() as $card)
                <a
                    href="{{ $card['url'] }}"
                    class="group rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition hover:border-primary-400 hover:shadow-md"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h4 class="text-lg font-semibold text-gray-900">{{ $card['label'] }}</h4>
                            <p class="mt-2 text-sm text-gray-500">{{ $card['description'] }}</p>
                        </div>
                        <x-filament::icon
                            icon="heroicon-o-arrow-right"
                            class="mt-1 h-5 w-5 text-gray-400 transition group-hover:text-primary-600"
                        />
                    </div>
                </a>
            @empty
                <div class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-500">
                    You do not have permission to create agents.
                </div>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
