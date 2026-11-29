@extends('layouts.mobile')

@section('heading', $division->name)
@section('back', route('app.home'))

@section('content')
    <section class="app-hero app-hero-division">
        <p class="app-hero-date">Seksi saya</p>
        <h2 class="app-hero-title">{{ $division->name }}</h2>
        <div class="app-ring-row">
            <div class="app-ring" style="--value: {{ $progress['percent'] ?? 0 }}" role="img" aria-label="Progres {{ $progress['percent'] ?? 0 }} persen">
                <strong>{{ $progress['percent'] === null ? '–' : $progress['percent'].'%' }}</strong>
            </div>
            <div class="app-hero-stats is-stacked">
                <div><strong>{{ $counts['open'] }}</strong><span>belum selesai</span></div>
                <div @class(['is-alert' => $counts['late'] > 0])><strong>{{ $counts['late'] }}</strong><span>terlambat</span></div>
                <div><strong>{{ $counts['done'] }}</strong><span>selesai</span></div>
            </div>
        </div>
    </section>

    @if ($shell['photo_form'])
        <button type="button" class="app-big-btn is-photo" data-sheet-open="photo" data-photo-division-id="{{ $division->id }}">
            <x-mobile.icon name="camera" /><span>Foto dokumentasi {{ $division->name }}</span>
        </button>
    @endif

    <section class="app-section">
        <h3 class="app-section-title">Tugas seksi <span class="app-count">{{ count($openTasks) }}</span></h3>
        @forelse ($openTasks as $task)
            @include('mobile.partials.task-row', ['task' => $task])
        @empty
            <p class="app-muted-line">Tidak ada tugas seksi yang terbuka.</p>
        @endforelse
    </section>

    @if ($documents !== [])
        <section class="app-section">
            <h3 class="app-section-title">Dokumentasi terbaru</h3>
            <div class="app-card app-list">
                @foreach ($documents as $document)
                    <a href="{{ $document['url'] }}" class="app-row" @if ($document['is_link']) target="_blank" rel="noopener" @endif>
                        <span class="app-row-icon"><x-mobile.icon :name="$document['is_link'] ? 'link' : 'image'" /></span>
                        <span class="app-row-body"><strong>{{ $document['title'] }}</strong><small>{{ $document['when'] }}</small></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($members !== [])
        <section class="app-section">
            <h3 class="app-section-title">Anggota <span class="app-count">{{ count($members) }}</span></h3>
            <div class="app-card app-list">
                @foreach ($members as $member)
                    <div class="app-row">
                        <span class="app-avatar is-sm">{{ mb_substr($member['name'], 0, 1) }}</span>
                        <span class="app-row-body"><strong>{{ $member['name'] }}</strong><small>{{ $member['role'] }}</small></span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <a href="{{ $webUrl }}" class="app-btn app-btn-ghost" data-open-web>Program kerja lengkap di versi web</a>
@endsection
