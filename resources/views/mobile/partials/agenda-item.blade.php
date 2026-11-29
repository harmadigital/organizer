{{-- One meeting, acara or kegiatan: the date (large) on the left; the time badge, what and where on the right. --}}
@php($tag = $item['app_url'] ? 'a' : 'div')
<{{ $tag }} @if ($item['app_url']) href="{{ $item['app_url'] }}" @endif @class(['app-agenda', 'is-'.$item['type'], 'is-today' => $item['is_today']])>
    <span class="app-agenda-date" aria-label="{{ $item['weekday_label'] }} {{ $item['day_number'] }} {{ $item['month_label'] }}">
        <strong>{{ $item['day_number'] }}</strong>
        <span class="app-agenda-month">{{ $item['month_label'] }}</span>
    </span>
    <span class="app-agenda-body">
        <span class="app-agenda-badges">
            <span class="app-agenda-time"><x-mobile.icon name="clock" class="app-icon app-icon-xs" />{{ $item['time_label'] ?? 'Seharian' }}</span>
            @if ($item['is_today'])
                <span class="app-agenda-today">Hari ini</span>
            @endif
        </span>
        <strong>{{ $item['title'] }}</strong>
        <small>{{ $item['weekday_label'] }} · {{ $item['type_label'] }}</small>
        @if ($item['location'])
            <small class="app-agenda-where"><x-mobile.icon name="pin" class="app-icon app-icon-xs" />{{ $item['location'] }}</small>
        @endif
        @if ($showEvent ?? false)
            <small class="app-agenda-event">{{ $item['event_name'] }}</small>
        @endif
    </span>
    @if ($item['app_url'])
        <x-mobile.icon name="chevron-right" class="app-icon app-icon-sm app-agenda-go" />
    @endif
</{{ $tag }}>
