@extends('layouts.mobile')

@section('heading', 'Laporan')
@section('back', route('app.home'))

@php
    $work = $summary['work'];
    $facts = $summary['event'];
    $money = $summary['finance']['totals'];
@endphp

@section('content')
    <section class="app-hero app-hero-report is-{{ $work['health']['tone'] }}">
        <p class="app-hero-date">Laporan kondisi · {{ $summary['generated_at'] }}</p>
        <h2 class="app-hero-title">{{ $work['health']['label'] }}</h2>
        <p class="app-hero-reason">{{ $work['health']['reason'] }}</p>
        <div class="app-ring-row">
            <div class="app-ring" style="--value: {{ $work['percent'] ?? 0 }}" role="img" aria-label="Pekerjaan selesai {{ $work['percent'] ?? 0 }} persen">
                <strong>{{ $work['percent'] === null ? '–' : $work['percent'].'%' }}</strong>
                <small>selesai</small>
            </div>
            <div class="app-hero-stats is-stacked">
                <div><strong>{{ $facts['countdown'] }}</strong><span>{{ $facts['next_session']['title'] ?? 'acara' }}</span></div>
                <div><strong>{{ $summary['elapsed_percent'] }}%</strong><span>waktu persiapan terpakai</span></div>
                <div @class(['is-alert' => $work['overdue'] > 0])><strong>{{ $work['overdue'] }}</strong><span>tugas terlambat</span></div>
            </div>
        </div>
    </section>

    <section class="app-section">
        <h3 class="app-section-title">Per seksi</h3>
        <div class="app-card app-list">
            @foreach ($summary['divisions'] as $division)
                <div class="app-budget">
                    <div class="app-budget-head">
                        <strong>{{ $division['name'] }}</strong>
                        <span class="app-chip is-{{ $division['health']['tone'] }}">{{ $division['health']['label'] }}</span>
                    </div>
                    <div @class(['app-meter', 'is-danger' => $division['health']['tone'] === 'danger', 'is-warning' => $division['health']['tone'] === 'warning', 'is-success' => $division['health']['tone'] === 'success'])>
                        <span style="width: {{ $division['percent'] ?? 0 }}%"></span>
                    </div>
                    <small>{{ $division['percent'] === null ? 'Belum ada tugas' : $division['percent'].'% · '.$division['done'].' dari '.$division['total'].' tugas' }}@if ($division['overdue'] > 0) · <b class="is-danger">{{ $division['overdue'] }} terlambat</b>@endif</small>
                </div>
            @endforeach
        </div>
    </section>

    @if ($summary['attention']['overdue']['total'] > 0)
        <section class="app-section">
            <h3 class="app-section-title is-danger">Terlambat <span class="app-count">{{ $summary['attention']['overdue']['total'] }}</span></h3>
            <div class="app-card app-list">
                @foreach (array_slice($summary['attention']['overdue']['items'], 0, 8) as $task)
                    <div class="app-row">
                        <span class="app-row-body">
                            <strong>{{ $task['title'] }}</strong>
                            <small>{{ $task['division'] }}@if ($task['owner']) · {{ $task['owner'] }}@endif · {{ $task['due_label'] }}</small>
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="app-section">
        <h3 class="app-section-title">Keuangan</h3>
        <div class="app-card app-money">
            <div><small>Saldo</small><strong>{{ $money['balance_label'] }}</strong></div>
            <div><small>Masuk</small><strong>{{ $money['income_label'] }}</strong></div>
            <div><small>Terpakai</small><strong>{{ $money['spent_label'] }}</strong></div>
            <div><small>Anggaran</small><strong>{{ $money['planned_label'] }}</strong></div>
        </div>
        @if ($summary['finance']['over'] !== [])
            <p class="app-muted-line is-danger">{{ count($summary['finance']['over']) }} pos melebihi anggaran: {{ collect($summary['finance']['over'])->pluck('title')->join(', ') }}</p>
        @endif
    </section>

    <section class="app-section">
        <h3 class="app-section-title">Rapat</h3>
        <div class="app-card app-money">
            <div><small>Sudah</small><strong>{{ $summary['meetings']['held'] }} rapat</strong></div>
            <div><small>Akan datang</small><strong>{{ $summary['meetings']['upcoming'] }} rapat</strong></div>
            <div><small>Tindak lanjut terbuka</small><strong>{{ $summary['meetings']['follow_ups']['open'] }}</strong></div>
            <div><small>Notulen belum ada</small><strong>{{ count($summary['meetings']['without_minutes']) }}</strong></div>
        </div>
        @if ($summary['meetings']['next'])
            <a href="{{ route('app.schedule') }}" class="app-row app-card">
                <span class="app-row-icon"><x-mobile.icon name="calendar" /></span>
                <span class="app-row-body"><strong>{{ $summary['meetings']['next']['title'] }}</strong><small>{{ $summary['meetings']['next']['date_label'] }} · {{ $summary['meetings']['next']['time_label'] }}</small></span>
            </a>
        @endif
    </section>

    @if ($summary['committee']['missing_roles'] !== [] || $summary['committee']['without_coordinator'] !== [])
        <section class="app-section">
            <h3 class="app-section-title">Kepanitiaan</h3>
            <div class="app-card app-detail-block is-warning">
                @if ($summary['committee']['missing_roles'] !== [])
                    <p><b>Jabatan belum terisi:</b> {{ implode(', ', $summary['committee']['missing_roles']) }}</p>
                @endif
                @if ($summary['committee']['without_coordinator'] !== [])
                    <p><b>Seksi tanpa koordinator:</b> {{ implode(', ', $summary['committee']['without_coordinator']) }}</p>
                @endif
            </div>
        </section>
    @endif

    <a href="{{ $webUrl }}" class="app-btn app-btn-ghost" data-open-web>Laporan lengkap dengan grafik di versi web</a>
@endsection
