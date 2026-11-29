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

    @if ($report)
        {{-- Laporan seksi: only in the evaluation phase --}}
        <section class="app-section" id="laporan">
            <div class="app-card app-report">
                <div class="app-report-head">
                    <span class="app-row-icon is-report"><x-mobile.icon name="file" /></span>
                    <div class="app-row-body">
                        <strong>Laporan {{ $report['division'] }}</strong>
                        <small>{{ $report['summary'] ? 'Sudah ditulis' : 'Belum ditulis. Ceritakan hasil kerja seksi untuk evaluasi dan LPJ.' }}</small>
                    </div>
                </div>
                @if ($report['summary'])
                    <dl class="app-report-body">
                        <dt>Yang sudah dikerjakan</dt><dd class="app-pre">{{ $report['summary'] }}</dd>
                        @if ($report['obstacles'])
                            <dt>Kendala</dt><dd class="app-pre">{{ $report['obstacles'] }}</dd>
                        @endif
                        @if ($report['recommendations'])
                            <dt>Saran untuk tahun depan</dt><dd class="app-pre">{{ $report['recommendations'] }}</dd>
                        @endif
                    </dl>
                @endif
                @if ($report['photos'] !== [])
                    <div class="app-report-photos">
                        @foreach ($report['photos'] as $photo)
                            <div class="app-report-photo" data-report-photo>
                                <img src="{{ $photo['url'] }}" alt="{{ $photo['title'] }}" loading="lazy" />
                                @if ($report['can_write'])
                                    <button type="button" class="app-thumb-remove" data-remove-url="{{ $photo['delete_url'] }}" data-remove-confirm="Hapus foto ini dari laporan?" aria-label="Hapus foto">×</button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($report['can_write'])
                    <button type="button" class="app-btn" data-sheet-open="report">{{ $report['summary'] ? 'Ubah laporan' : 'Tulis laporan' }}</button>
                @endif
            </div>
        </section>

        @if ($report['can_write'])
            <section class="app-sheet" id="sheet-report" role="dialog" aria-modal="true" aria-labelledby="sheet-report-title" hidden>
                <div class="app-sheet-handle"></div>
                <h2 class="app-sheet-title" id="sheet-report-title">Laporan {{ $report['division'] }}</h2>
                <p class="app-sheet-sub">Dipakai untuk rapat evaluasi dan LPJ.</p>
                <form action="{{ $report['save_url'] }}" data-app-form data-success="Laporan tersimpan." novalidate>
                    <label class="app-field">
                        <span>Yang sudah dikerjakan</span>
                        <textarea name="summary" rows="4" maxlength="5000" required placeholder="Contoh: Liturgi dicetak 800 eksemplar, gladi bersih dua kali.">{{ $report['summary'] }}</textarea>
                        <em data-error-for="summary"></em>
                    </label>
                    <label class="app-field">
                        <span>Kendala <small>(boleh kosong)</small></span>
                        <textarea name="obstacles" rows="3" maxlength="5000">{{ $report['obstacles'] }}</textarea>
                    </label>
                    <label class="app-field">
                        <span>Saran untuk tahun depan <small>(boleh kosong)</small></span>
                        <textarea name="recommendations" rows="3" maxlength="5000">{{ $report['recommendations'] }}</textarea>
                    </label>
                    @include('mobile.partials.photo-picker', ['label' => 'Tambah foto kegiatan'])
                    <div class="app-thumbs" data-photo-preview></div>
                    <em data-error-for="files"></em>
                    <button type="submit" class="app-btn">Simpan laporan</button>
                </form>
            </section>
        @endif
    @endif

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
@endsection
