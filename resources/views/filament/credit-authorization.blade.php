<div class="p-4">
    @if($record->credit_authorization_path)
        @php
            $authorizationUrl = \Illuminate\Support\Facades\Storage::disk('s3')->temporaryUrl(
                $record->credit_authorization_path,
                now()->addMinutes(15)
            );
            $isPdf = strtolower(pathinfo($record->credit_authorization_path, PATHINFO_EXTENSION)) === 'pdf';
        @endphp

        @if($isPdf)
            <iframe
                src="{{ $authorizationUrl }}"
                title="Credit Authorization Document"
                style="width: 100%; height: 80vh;"
                class="rounded-lg shadow-lg"
            ></iframe>
        @else
            <img
                src="{{ $authorizationUrl }}"
                alt="Credit Authorization Document"
                style="max-width: 100%; max-height: 80vh; object-fit: contain;"
                class="rounded-lg shadow-lg"
            />
        @endif

        <div class="mt-4 flex items-center justify-between">
            <p class="text-sm text-gray-500">
                Original file: {{ $record->credit_authorization_original_name ?? 'Credit Authorization Document' }}
            </p>
            <a
                href="{{ $authorizationUrl }}"
                download="{{ basename($record->credit_authorization_path) }}"
                class="inline-flex items-center px-3 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-500"
            >
                Download
            </a>
        </div>
    @else
        <p class="text-gray-500">No credit authorization document uploaded.</p>
    @endif
</div>
