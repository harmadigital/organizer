{{-- Top of every app screen: back + title on inner screens, the event in use on the main ones, and the lonceng. --}}
<header class="app-top">
    @if ($back !== '')
        <a href="{{ $back }}" class="app-top-back" aria-label="Kembali">
            <x-mobile.icon name="chevron-left" />
        </a>
        <h1 class="app-top-title">{{ $heading }}</h1>
    @elseif ($shell['event'] ?? null)
        <button type="button" class="app-top-event" data-sheet-open="events" aria-label="Ganti event">
            <img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" class="app-top-logo" />
            <span class="app-top-event-text">
                <small>{{ $heading !== '' ? $heading : config('app.brand.name') }}</small>
                <strong>{{ $shell['event']->name }}</strong>
            </span>
            @if (count($shell['events']) > 1)
                <x-mobile.icon name="chevron-down" class="app-icon app-icon-sm" />
            @endif
        </button>
    @else
        <div class="app-top-event">
            <img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" class="app-top-logo" />
            <span class="app-top-event-text"><small>{{ config('app.brand.name') }}</small><strong>{{ $heading !== '' ? $heading : 'Panitia' }}</strong></span>
        </div>
    @endif
    <a href="{{ route('app.notifications') }}" @class(['app-top-bell', 'is-active' => request()->routeIs('app.notifications')]) aria-label="Notifikasi{{ $bellUnread > 0 ? ', '.$bellUnread.' belum dibaca' : '' }}">
        <x-mobile.icon name="bell" />
        @if ($bellUnread > 0)
            <span class="app-badge">{{ $bellUnread > 9 ? '9+' : $bellUnread }}</span>
        @endif
    </a>
</header>
