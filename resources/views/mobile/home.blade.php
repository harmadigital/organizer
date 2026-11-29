@extends('layouts.mobile')

@section('heading', 'Beranda')

@section('content')
    <section class="app-hero">
        <p class="app-hero-date">{{ $board['date_label'] }}</p>
        <h2 class="app-hero-title">{{ $board['greeting'] }},<br>{{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</h2>
        @if ($eventCard && $eventCard['next'])
            <div class="app-hero-countdown">
                <strong>{{ $eventCard['next']['countdown'] }}</strong>
                <span>{{ $eventCard['next']['title'] }} · {{ $eventCard['next']['date_label'] }}</span>
            </div>
        @endif
        <div class="app-hero-stats">
            <a href="{{ route('app.tasks') }}"><strong>{{ count($board['tasks']) }}</strong><span>tugas terbuka</span></a>
            <a href="{{ route('app.tasks') }}" @class(['is-alert' => $lateCount > 0])><strong>{{ $lateCount }}</strong><span>terlambat</span></a>
            <a href="{{ route('app.schedule') }}"><strong>{{ count($todayItems) }}</strong><span>agenda hari ini</span></a>
        </div>
    </section>

    @include('mobile.partials.install-banner')

    @foreach ($invitations as $invitation)
        <section class="app-card app-invite" data-invitation>
            <span class="app-row-icon"><x-mobile.icon name="users" /></span>
            <div class="app-row-body">
                <small>Undangan panitia</small>
                <strong>{{ $invitation['event'] }}</strong>
                <small>{{ $invitation['roles'] !== '' ? $invitation['roles'].' · ' : '' }}{{ $invitation['date_label'] }}</small>
                <div class="app-invite-actions">
                    <button type="button" class="app-btn app-btn-sm" data-respond="{{ $invitation['accept_url'] }}" data-respond-message="Selamat bergabung!">Terima</button>
                    <button type="button" class="app-btn app-btn-sm app-btn-soft" data-respond="{{ $invitation['decline_url'] }}" data-respond-confirm="Tolak undangan panitia {{ $invitation['event'] }}?" data-respond-message="Undangan ditolak.">Tolak</button>
                </div>
            </div>
        </section>
    @endforeach

    @if (! $board['serves'] && $invitations === [])
        <div class="app-empty">
            <x-mobile.icon name="users" />
            <strong>Anda belum menjadi panitia aktif</strong>
            <p>Setelah ditambahkan ke kepanitiaan dan menerima undangannya, tugas dan jadwal Anda muncul di sini.</p>
        </div>
    @endif

    @if ($features && ($features['cash'] || $features['meetings'] || $features['divisions'] !== [] || $features['report'] || $features['closeout'] !== [] || $features['activity']))
        <section class="app-section">
            <h3 class="app-section-title">Untuk peran Anda</h3>
            <div class="app-tiles">
                @if ($features['activity'])
                    <a href="{{ $features['activity']['url'] }}" class="app-tile is-report"><x-mobile.icon name="file" /><strong>Laporan Kegiatan</strong><small>{{ $features['activity']['has_global'] ? 'Laporan umum ada' : 'Laporan umum belum' }} · {{ $features['activity']['written'] }}/{{ $features['activity']['total'] }} acara</small></a>
                @endif
                @foreach ($features['closeout'] as $closeout)
                    <a href="{{ $closeout['url'] }}" class="app-tile is-report"><x-mobile.icon name="file" /><strong>Laporan {{ $closeout['name'] }}</strong><small>{{ $closeout['written'] ? 'Sudah ditulis · ubah' : 'Belum ditulis' }}</small></a>
                @endforeach
                @if ($features['cash'])
                    <a href="{{ $features['cash']['url'] }}" class="app-tile is-wallet"><x-mobile.icon name="wallet" /><strong>Kas</strong><small>Saldo &amp; catat uang</small></a>
                @endif
                @if ($features['meetings'])
                    <a href="{{ $features['meetings']['url'] }}" class="app-tile is-note"><x-mobile.icon name="note" /><strong>Rapat</strong><small>Hasil &amp; notulen</small></a>
                @endif
                @foreach ($features['divisions'] as $division)
                    <a href="{{ $division['url'] }}" class="app-tile is-users"><x-mobile.icon name="users" /><strong>{{ $division['name'] }}</strong><small>Seksi saya</small></a>
                @endforeach
                @if ($features['report'])
                    <a href="{{ $features['report']['url'] }}" class="app-tile is-chart"><x-mobile.icon name="chart" /><strong>Laporan</strong><small>Kondisi persiapan</small></a>
                @endif
            </div>
        </section>
    @endif

    @if ($board['serves'])
        <section class="app-section">
            <div class="app-section-head">
                <h3 class="app-section-title">Tugas saya</h3>
                @if (count($board['tasks']) > count($tasks))
                    <a href="{{ route('app.tasks') }}">Lihat semua</a>
                @endif
            </div>
            @forelse ($tasks as $task)
                @include('mobile.partials.task-row', ['task' => $task])
            @empty
                <div class="app-card app-done">
                    <span class="app-done-icon"><x-mobile.icon name="check" /></span>
                    <div><strong>Semua tugas beres</strong><small>Tugas baru dari seksi Anda muncul di sini.</small></div>
                </div>
            @endforelse
        </section>

        <section class="app-section">
            <div class="app-section-head">
                <h3 class="app-section-title">Hari ini</h3>
                <a href="{{ route('app.schedule') }}">Jadwal</a>
            </div>
            @forelse ($todayItems as $item)
                @include('mobile.partials.agenda-item', ['item' => $item, 'showEvent' => count($shell['events']) > 1])
            @empty
                <p class="app-muted-line">Tidak ada rapat atau kegiatan hari ini.</p>
            @endforelse
        </section>
    @endif
@endsection
