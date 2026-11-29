@extends('layouts.mobile')

@section('heading', 'Tugas')

@section('content')
    <nav class="app-tabs" aria-label="Pilih daftar tugas">
        <a href="{{ route('app.tasks') }}" @class(['is-active' => ! $showTeam]) @if (! $showTeam) aria-current="page" @endif>Tugas saya</a>
        <a href="{{ route('app.tasks', ['tab' => 'tim']) }}" @class(['is-active' => $showTeam]) @if ($showTeam) aria-current="page" @endif>Tugas tim</a>
    </nav>

    @if (! $showTeam)
        <div class="app-page-head">
            <p>{{ $total > 0 ? $total.' tugas belum selesai. Ketuk lingkaran untuk menandai selesai.' : 'Semua tugas Anda sudah selesai.' }}</p>
        </div>

        @forelse ($groups as $label => $tasks)
            <section class="app-section">
                <h3 @class(['app-section-title', 'is-danger' => $label === 'Terlambat'])>{{ $label }} <span class="app-count">{{ count($tasks) }}</span></h3>
                @foreach ($tasks as $task)
                    @include('mobile.partials.task-row', ['task' => $task])
                @endforeach
            </section>
        @empty
            <div class="app-empty">
                <span class="app-done-icon is-lg"><x-mobile.icon name="check" /></span>
                <strong>Tidak ada tugas yang menunggu</strong>
                <p>Tugas baru dari seksi Anda akan muncul di sini, dan Anda juga diberi tahu lewat lonceng.</p>
            </div>
        @endforelse
    @elseif ($team === [] || $team['tasks'] === [])
        <div class="app-empty">
            <x-mobile.icon name="users" />
            <strong>Belum ada tugas tim yang terbuka</strong>
            <p>Tugas dari semua seksi di {{ $shell['event']?->name ?? 'event Anda' }} akan muncul di sini.</p>
        </div>
    @else
        <div class="app-page-head">
            <p>{{ count($team['tasks']) }} tugas terbuka di {{ $shell['event']->name }}. Buka tugas untuk melihat dan menulis komentar.</p>
        </div>

        <div class="app-filter" role="group" aria-label="Saring per seksi" data-team-filter>
            <button type="button" class="is-active" data-filter="">Semua <span>{{ count($team['tasks']) }}</span></button>
            @foreach ($team['divisions'] as $division)
                <button type="button" data-filter="{{ $division['key'] }}">{{ $division['name'] }} <span>{{ $division['count'] }}</span></button>
            @endforeach
        </div>

        <section class="app-section" data-team-list>
            @foreach ($team['tasks'] as $task)
                @include('mobile.partials.task-row', ['task' => $task])
            @endforeach
        </section>
    @endif
@endsection

