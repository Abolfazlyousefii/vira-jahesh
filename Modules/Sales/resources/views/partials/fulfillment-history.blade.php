<ol class="invoice-event-list">
    @foreach($history as $event)
        @php($at = \Illuminate\Support\Carbon::parse($event['at'])->timezone('Asia/Tehran'))
        <li>
            <span class="invoice-event-dot" aria-hidden="true"></span>
            <div class="invoice-event-text">
                <strong>{{ $event['label'] }}</strong>
                @if($event['actor'])<span>{{ $event['actor'] }}</span>@endif
            </div>
            <time datetime="{{ $at->toIso8601String() }}"><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($at)->format('Y/m/d · H:i') }}</bdi></time>
        </li>
    @endforeach
</ol>
