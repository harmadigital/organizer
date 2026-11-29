{{-- One meeting in the Rapat list. --}}
<a href="{{ $meeting['url'] }}" @class(['app-card', 'app-meeting', 'is-today' => $meeting['is_today']])>
    <span class="app-meeting-icon"><x-mobile.icon name="calendar" /></span>
    <span class="app-row-body">
        <strong>{{ $meeting['title'] }}</strong>
        <small>{{ $meeting['is_today'] ? 'Hari ini' : $meeting['date_label'] }} · {{ $meeting['time_label'] }}</small>
        <small>{{ $meeting['division'] }}@if ($meeting['location']) · {{ $meeting['location'] }}@endif</small>
        <span class="app-chips">
            @if ($meeting['has_minutes'])
                <span class="app-chip is-success">Notulen ada</span>
            @elseif (! $meeting['is_today'] && $meeting['present'] > 0)
                <span class="app-chip is-warning">Notulen belum</span>
            @endif
            @if ($meeting['present'] > 0)
                <span class="app-chip">{{ $meeting['present'] }} hadir</span>
            @endif
        </span>
    </span>
    <x-mobile.icon name="chevron-right" class="app-icon app-icon-sm" />
</a>
