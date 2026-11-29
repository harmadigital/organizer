@extends('layouts.mobile')

@section('heading', 'Laporan Kegiatan')
@section('back', route('app.home'))

@php($report = $global['report'])

@section('content')
    <section class="app-section">
        <h3 class="app-section-title">Laporan umum</h3>
        <div class="app-card app-report">
            <div class="app-report-head">
                <span class="app-row-icon is-report"><x-mobile.icon name="file" /></span>
                <div class="app-row-body">
                    <strong>{{ $event->name }}</strong>
                    <small>{{ $report ? 'Ditulis '.($report['author'] ?? '-').', '.$report['updated_label'] : 'Belum ditulis. Ringkasan hasil kegiatan secara keseluruhan untuk LPJ.' }}</small>
                </div>
            </div>
            @if ($report)
                <dl class="app-report-body">
                    <dt>Ringkasan</dt><dd class="app-pre">{{ $report['summary'] }}</dd>
                    @if ($report['achievements'])
                        <dt>Capaian</dt><dd class="app-pre">{{ $report['achievements'] }}</dd>
                    @endif
                    @if ($report['obstacles'])
                        <dt>Kendala</dt><dd class="app-pre">{{ $report['obstacles'] }}</dd>
                    @endif
                    @if ($report['recommendations'])
                        <dt>Rekomendasi</dt><dd class="app-pre">{{ $report['recommendations'] }}</dd>
                    @endif
                </dl>
            @endif
            @if ($canWrite)
                <button type="button" class="app-btn" data-sheet-open="global">{{ $report ? 'Ubah laporan umum' : 'Tulis laporan umum' }}</button>
            @endif
        </div>
    </section>

    <section class="app-section">
        <h3 class="app-section-title">Laporan per acara <span class="app-count">{{ collect($acara)->whereNotNull('report')->count() }}/{{ count($acara) }}</span></h3>
        <div class="app-report-list">
            @forelse ($acara as $row)
                <div class="app-card app-report">
                    <div class="app-report-head">
                        <span class="app-row-icon is-report"><x-mobile.icon name="calendar" /></span>
                        <div class="app-row-body">
                            <strong>{{ $row['title'] }}</strong>
                            <small>{{ collect([$row['date_label'], $row['time_label'], $row['location']])->filter()->join(' · ') }}</small>
                        </div>
                        <span @class(['app-chip', 'is-success' => $row['report'] !== null])>{{ $row['report'] ? 'Sudah' : 'Belum' }}</span>
                    </div>
                    @if ($row['report'])
                        <dl class="app-report-body">
                            @if ($row['report']['attendance'] !== null)
                                <dt>Jumlah hadir</dt><dd>{{ number_format($row['report']['attendance'], 0, ',', '.') }} orang</dd>
                            @endif
                            <dt>Jalannya acara</dt><dd class="app-pre">{{ $row['report']['summary'] }}</dd>
                            @if ($row['report']['notes'])
                                <dt>Catatan</dt><dd class="app-pre">{{ $row['report']['notes'] }}</dd>
                            @endif
                        </dl>
                        @if ($row['report']['photos'] !== [])
                            <div class="app-report-photos">
                                @foreach ($row['report']['photos'] as $photo)
                                    <div class="app-report-photo" data-report-photo>
                                        <img src="{{ $photo['url'] }}" alt="{{ $photo['title'] }}" loading="lazy" />
                                        @if ($canWrite)
                                            <button type="button" class="app-thumb-remove" data-remove-url="{{ $photo['delete_url'] }}" data-remove-confirm="Hapus foto ini dari laporan?" aria-label="Hapus foto">×</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                    @if ($canWrite)
                        <button type="button" class="app-btn {{ $row['report'] ? 'is-light' : '' }}" data-sheet-open="acara-{{ $row['id'] }}">{{ $row['report'] ? 'Ubah laporan acara' : 'Tulis laporan acara' }}</button>
                    @endif
                </div>
            @empty
                <div class="app-card app-empty">Event ini tidak punya rangkaian acara.</div>
            @endforelse
        </div>
    </section>

    @if ($canWrite)
        <section class="app-sheet" id="sheet-global" role="dialog" aria-modal="true" aria-labelledby="sheet-global-title" hidden>
            <div class="app-sheet-handle"></div>
            <h2 class="app-sheet-title" id="sheet-global-title">Laporan umum</h2>
            <p class="app-sheet-sub">Hasil kegiatan secara keseluruhan, masuk ke LPJ.</p>
            <form action="{{ $global['save_url'] }}" data-app-form data-success="Laporan umum tersimpan." novalidate>
                <label class="app-field">
                    <span>Ringkasan hasil kegiatan</span>
                    <textarea name="summary" rows="4" maxlength="10000" required placeholder="Contoh: Ibadah dan perayaan Natal berjalan lancar, dihadiri sekitar 1.200 jemaat.">{{ $report['summary'] ?? '' }}</textarea>
                    <em data-error-for="summary"></em>
                </label>
                <label class="app-field">
                    <span>Capaian dibanding tujuan <small>(boleh kosong)</small></span>
                    <textarea name="achievements" rows="3" maxlength="10000">{{ $report['achievements'] ?? '' }}</textarea>
                </label>
                <label class="app-field">
                    <span>Kendala <small>(boleh kosong)</small></span>
                    <textarea name="obstacles" rows="3" maxlength="10000">{{ $report['obstacles'] ?? '' }}</textarea>
                </label>
                <label class="app-field">
                    <span>Rekomendasi <small>(boleh kosong)</small></span>
                    <textarea name="recommendations" rows="3" maxlength="10000">{{ $report['recommendations'] ?? '' }}</textarea>
                </label>
                <button type="submit" class="app-btn">Simpan laporan umum</button>
            </form>
        </section>

        @foreach ($acara as $row)
            <section class="app-sheet" id="sheet-acara-{{ $row['id'] }}" role="dialog" aria-modal="true" aria-labelledby="sheet-acara-{{ $row['id'] }}-title" hidden>
                <div class="app-sheet-handle"></div>
                <h2 class="app-sheet-title" id="sheet-acara-{{ $row['id'] }}-title">{{ $row['title'] }}</h2>
                <p class="app-sheet-sub">{{ $row['date_label'] }} · laporan acara untuk LPJ.</p>
                <form action="{{ $row['save_url'] }}" data-app-form data-success="Laporan acara tersimpan." novalidate>
                    <label class="app-field">
                        <span>Jumlah hadir <small>(boleh kosong)</small></span>
                        <input type="text" name="attendance" inputmode="numeric" value="{{ $row['report']['attendance'] ?? '' }}" placeholder="Contoh: 1200" />
                        <em data-error-for="attendance"></em>
                    </label>
                    <label class="app-field">
                        <span>Jalannya acara</span>
                        <textarea name="summary" rows="4" maxlength="5000" required placeholder="Contoh: Dimulai 18.05, liturgi lengkap, persembahan kasih terkumpul.">{{ $row['report']['summary'] ?? '' }}</textarea>
                        <em data-error-for="summary"></em>
                    </label>
                    <label class="app-field">
                        <span>Catatan <small>(boleh kosong)</small></span>
                        <textarea name="notes" rows="3" maxlength="5000">{{ $row['report']['notes'] ?? '' }}</textarea>
                    </label>
                    @include('mobile.partials.photo-picker', ['label' => 'Tambah foto acara'])
                    <div class="app-thumbs" data-photo-preview></div>
                    <em data-error-for="files"></em>
                    <button type="submit" class="app-btn">Simpan laporan acara</button>
                </form>
            </section>
        @endforeach
    @endif
@endsection
