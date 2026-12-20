@if($data['value'] !== null)
    <div class="v-metric">{{ number_format($data['value']) }} @if($data['unit'] ?? null)<small>{{ $data['unit'] }}</small>@endif</div>
@endif
<p class="s-muted">{{ $data['description'] }}</p>
@isset($data['route'])
    <a class="v-metric-link" href="{{ route($data['route'], $data['parameters'] ?? []) }}">{{ $data['label'] }} ←</a>
@endisset
