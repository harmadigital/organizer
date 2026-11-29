@extends('layouts.mobile')

@section('heading', 'Akun')

@section('content')
    <section class="app-card app-profile">
        <span class="app-avatar">{{ \Illuminate\Support\Str::of($user->name)->explode(' ')->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->join('') }}</span>
        <div>
            <h2>{{ $user->name }}</h2>
            <p>{{ $user->username }}</p>
        </div>
    </section>

    @if ($shell['event'])
        <section class="app-section">
            <h3 class="app-section-title">Peran di {{ $shell['event']->name }}</h3>
            <div class="app-card app-list">
                @forelse ($roles as $role)
                    <div class="app-row"><span class="app-row-body"><strong>{{ $role }}</strong></span></div>
                @empty
                    <div class="app-row"><span class="app-row-body"><small>Belum ada jabatan aktif.</small></span></div>
                @endforelse
            </div>
        </section>
    @endif

    {{-- Install status of this phone, checked in the browser by app.js --}}
    <section class="app-section">
        <h3 class="app-section-title">Aplikasi di HP ini</h3>
        <div class="app-card app-install-card" data-install-card>
            <div class="app-install-card-head">
                <img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" />
                <div>
                    <strong>{{ config('app.brand.name') }}</strong>
                    <span class="app-chip" data-install-chip>Memeriksa…</span>
                </div>
            </div>
            <p data-install-detail>Memeriksa status pemasangan di HP ini…</p>
            <div class="app-install-card-actions">
                <button type="button" class="app-btn app-btn-sm" data-install-now hidden>Pasang sekarang</button>
                <button type="button" class="app-btn app-btn-sm app-btn-soft" data-install-how data-sheet-open="install-android" hidden>Cara pasang</button>
                <button type="button" class="app-btn app-btn-sm app-btn-soft" data-install-reinstall data-sheet-open="reinstall-android" hidden>Pasang ulang</button>
            </div>
        </div>
    </section>

    <section class="app-section">
        <h3 class="app-section-title">Lainnya</h3>
        <div class="app-card app-list">
            @if (count($shell['events']) > 1)
                <button type="button" class="app-row" data-sheet-open="events">
                    <span class="app-row-icon"><x-mobile.icon name="swap" /></span>
                    <span class="app-row-body"><strong>Ganti event</strong><small>{{ count($shell['events']) }} event berjalan</small></span>
                    <x-mobile.icon name="chevron-right" class="app-icon app-icon-sm" />
                </button>
            @endif
            <a href="{{ route('app.web') }}" class="app-row">
                <span class="app-row-icon"><x-mobile.icon name="laptop" /></span>
                <span class="app-row-body"><strong>Buka versi web</strong><small>Fitur lengkap; paling nyaman di laptop atau komputer</small></span>
                <x-mobile.icon name="chevron-right" class="app-icon app-icon-sm" />
            </a>
        </div>
    </section>

    <form method="POST" action="{{ route('logout') }}" data-app-logout>
        @csrf
        <input type="hidden" name="app" value="1" />
        <button type="submit" class="app-btn app-btn-danger-soft"><x-mobile.icon name="logout" /> Keluar</button>
    </form>
    <p class="app-muted-line app-center">Saat keluar, data aplikasi di HP ini ikut dibersihkan.</p>
@endsection
