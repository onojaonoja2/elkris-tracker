@foreach (['daily', 'weekly', 'monthly'] as $period)
    @php $bucket = $progress[$period] ?? null; @endphp
    <td class="px-3 py-3 text-right">
        {{ $bucket && $bucket->target !== null ? $money($bucket->target) : '-' }}
    </td>
    <td class="px-3 py-3 text-right">{{ $money($bucket->actual ?? 0) }}</td>
    <td class="px-3 py-3 text-right">{{ $percent($bucket->percentage ?? null) }}</td>
@endforeach
