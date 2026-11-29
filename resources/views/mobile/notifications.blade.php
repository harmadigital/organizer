@extends('layouts.mobile')

@section('heading', 'Notifikasi')

@section('content')
    <div class="app-page-head app-page-head-row">
        <div>
            <h2>Notifikasi</h2>
            <p>{{ $unread > 0 ? $unread.' belum dibaca' : 'Semua sudah dibaca' }}</p>
        </div>
        @if ($unread > 0)
            <button type="button" class="app-btn app-btn-sm app-btn-soft" data-read-all="{{ route('notifications.read_all') }}">Tandai dibaca</button>
        @endif
    </div>

    @forelse ($groups as $day => $items)
        <section class="app-section">
            <h3 class="app-day">{{ $day }}</h3>
            <div class="app-card app-list">
                @foreach ($items as $notice)
                    <a href="{{ route('app.notifications.open', $notice['id']) }}" @class(['app-notice', 'is-unread' => $notice['is_unread']])>
                        <span class="app-notice-icon is-{{ $notice['kind']->tone() }}"><x-mobile.icon :name="$notice['kind']->appIcon()" /></span>
                        <span class="app-row-body">
                            <strong>{{ $notice['title'] }}</strong>
                            @if ($notice['line'])
                                <small>{{ $notice['line'] }}</small>
                            @endif
                            <small class="app-notice-meta">{{ $notice['event_name'] }} · {{ $notice['when'] }}</small>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @empty
        <div class="app-empty">
            <x-mobile.icon name="bell" />
            <strong>Belum ada notifikasi</strong>
            <p>Tugas baru, jadwal rapat, dan pengingat tenggat akan muncul di sini.</p>
        </div>
    @endforelse

    @if ($notices->hasMorePages())
        <a href="{{ $notices->nextPageUrl() }}" class="app-btn app-btn-ghost">Lebih lama</a>
    @endif
@endsection
