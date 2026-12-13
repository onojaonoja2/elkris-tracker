@php $detail = $this->entityDetail(); @endphp

@if ($detail)
    <div
        class="fixed inset-0 z-[100] overflow-y-auto bg-gray-950/60 p-4"
        role="dialog"
        aria-modal="true"
        wire:click.self="closeEntityDetail"
        x-on:keydown.escape.window="$wire.closeEntityDetail()"
    >
        <div
            class="relative mx-auto my-6 w-full max-w-7xl overflow-hidden rounded-xl bg-white shadow-2xl dark:bg-gray-900"
            wire:click.stop
        >
            <div class="flex items-center justify-between gap-4 border-b border-gray-200 bg-gray-50 px-5 py-3 dark:border-gray-700 dark:bg-gray-800">
                <p class="text-sm font-semibold text-gray-900 dark:text-white">Performance Details</p>

                <button
                    type="button"
                    wire:click="closeEntityDetail"
                    class="inline-flex items-center rounded-lg px-2 py-1 text-sm font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                >
                    <x-heroicon-o-x-mark class="h-5 w-5" />
                    <span class="sr-only">Close</span>
                </button>
            </div>

            <div class="max-h-[80vh] overflow-y-auto p-5">
                @include('filament.partials.sales-command-entity-detail', ['detail' => $detail])
            </div>
        </div>
    </div>
@endif
