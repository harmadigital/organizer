@extends('layouts.main_layout', ['title' => 'Penutupan · '.$event->name, 'breadcrum' => ['Event', $event->code, 'Penutupan']])

@section('content')
    <div class="ui-page" data-closeout-page>
        @include('events.partials.header')

        {{-- Checklist and LPJ --}}
        <div class="card ui-panel mb-6">
            <div class="card-header">
                <div class="card-title flex-column align-items-start">
                    <h3 class="mb-1">Penutupan Event</h3>
                    <span class="ui-panel-description mt-0">
                        @if ($closeout['is_reporting'])
                            Pengurus inti menulis laporan umum dan laporan tiap acara; setiap seksi menulis laporannya (semua bisa dari HP). Setelah lengkap, unduh LPJ lalu tandai event selesai dan arsipkan dari menu status di atas.
                        @else
                            Event sudah ditutup. Laporan seksi dan LPJ tetap bisa dibaca dan diunduh.
                        @endif
                    </span>
                </div>
                <div class="card-toolbar gap-2">
                    <a href="{{ route('events.closeout.lpj.docx', $event) }}" class="btn btn-sm btn-light-primary">
                        <i class="ki-duotone ki-document fs-3"><span class="path1"></span><span class="path2"></span></i> Unduh LPJ (Word)
                    </a>
                    <a href="{{ route('events.closeout.lpj', $event) }}" class="btn btn-sm btn-primary">
                        <i class="ki-duotone ki-file-down fs-3"><span class="path1"></span><span class="path2"></span></i> Unduh LPJ (PDF)
                    </a>
                </div>
            </div>
            <div class="card-body pt-5">
                <div class="row g-4">
                    @foreach ($closeout['checklist'] as $item)
                        <div class="col-6 col-lg-3">
                            <div @class(['ui-closeout-check', 'is-ok' => $item['ok']])>
                                <i @class(['ki-duotone fs-2', 'ki-check-circle text-success' => $item['ok'], 'ki-information-5 text-warning' => ! $item['ok']])><span class="path1"></span><span class="path2"></span><span class="path3"></span></i>
                                <div>
                                    <div class="fw-bold fs-5">{{ $item['value'] }}</div>
                                    <div class="text-muted fs-7">{{ $item['label'] }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Laporan umum: the whole event --}}
        @php($global = $closeout['event_report']['report'])
        <div class="card ui-panel mb-6">
            <div class="card-header">
                <div class="card-title flex-column align-items-start">
                    <h3 class="mb-1">Laporan Umum</h3>
                    <span class="ui-panel-description mt-0">Gambaran seluruh event: bagaimana berjalannya, capaian terhadap tujuan, kendala, dan rekomendasi. Ditulis pengurus inti.</span>
                </div>
                @if ($closeout['can_write_global'])
                    <div class="card-toolbar">
                        <button type="button" class="btn btn-sm btn-light-primary" data-report-edit data-report-modal="kt_modal_event_report"
                            data-url="{{ $closeout['event_report']['save_url'] }}" data-title="{{ $event->name }}"
                            data-values="{{ json_encode(['summary' => $global['summary'] ?? '', 'achievements' => $global['achievements'] ?? '', 'obstacles' => $global['obstacles'] ?? '', 'recommendations' => $global['recommendations'] ?? '']) }}">
                            {{ $global ? 'Ubah laporan umum' : 'Tulis laporan umum' }}
                        </button>
                    </div>
                @endif
            </div>
            <div class="card-body pt-4">
                @if ($global)
                    <div class="row g-5">
                        @foreach (['summary' => 'Ringkasan pelaksanaan', 'achievements' => 'Capaian terhadap tujuan', 'obstacles' => 'Kendala umum', 'recommendations' => 'Rekomendasi'] as $key => $label)
                            <div class="col-md-6">
                                <div class="text-muted fs-8 fw-bold text-uppercase mb-1">{{ $label }}</div>
                                <div class="ui-pre-line">{{ $global[$key] ?: '-' }}</div>
                            </div>
                        @endforeach
                    </div>
                    <div class="text-muted fs-8 mt-4">Ditulis {{ $global['author'] ?? '-' }}, {{ $global['updated_label'] }}</div>
                @else
                    <div class="text-muted">Laporan umum belum ditulis.</div>
                @endif
            </div>
        </div>

        {{-- Laporan per acara --}}
        <div class="card ui-panel mb-6">
            <div class="card-header">
                <div class="card-title flex-column align-items-start">
                    <h3 class="mb-1">Laporan per Acara</h3>
                    <span class="ui-panel-description mt-0">Hasil tiap acara dalam rangkaian: jumlah yang hadir, jalannya acara, catatan, dan foto.</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @foreach ($closeout['acara'] as $row)
                    <div class="ui-closeout-report">
                        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                            <div class="me-auto">
                                <h4 class="mb-0">{{ $row['title'] }}</h4>
                                <div class="text-muted fs-7">{{ $row['date_label'] }}@if ($row['time_label']) · {{ $row['time_label'] }}@endif @if ($row['location']) · {{ $row['location'] }}@endif</div>
                            </div>
                            <span @class(['badge', 'badge-light-success' => $row['report'], 'badge-light-warning' => ! $row['report']])>{{ $row['report'] ? 'Sudah ditulis' : 'Belum ditulis' }}</span>
                            @if ($row['can_write'])
                                <button type="button" class="btn btn-sm btn-light-primary" data-report-edit data-report-modal="kt_modal_session_report"
                                    data-url="{{ $row['save_url'] }}" data-title="{{ $row['title'] }} · {{ $row['date_label'] }}"
                                    data-values="{{ json_encode(['attendance' => $row['report']['attendance'] ?? '', 'summary' => $row['report']['summary'] ?? '', 'notes' => $row['report']['notes'] ?? '']) }}">
                                    {{ $row['report'] ? 'Ubah laporan' : 'Tulis laporan' }}
                                </button>
                            @endif
                        </div>
                        @if ($row['report'])
                            <div class="row g-5">
                                <div class="col-md-2">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Hadir</div>
                                    <div class="fs-3 fw-bold">{{ $row['report']['attendance'] === null ? '-' : number_format($row['report']['attendance'], 0, ',', '.') }}</div>
                                </div>
                                <div class="col-md-6">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Jalannya acara</div>
                                    <div class="ui-pre-line">{{ $row['report']['summary'] }}</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Catatan</div>
                                    <div class="ui-pre-line">{{ $row['report']['notes'] ?: '-' }}</div>
                                </div>
                            </div>
                            @include('events.partials.closeout-photos', ['photos' => $row['report']['photos'], 'canRemove' => $row['can_write']])
                            <div class="text-muted fs-8 mt-3">Ditulis {{ $row['report']['author'] ?? '-' }}, {{ $row['report']['updated_label'] }}</div>
                        @else
                            <div class="text-muted">Belum ada laporan untuk acara ini.</div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Laporan seksi --}}
        <div class="card ui-panel mb-6">
            <div class="card-header">
                <div class="card-title flex-column align-items-start">
                    <h3 class="mb-1">Laporan Seksi</h3>
                    <span class="ui-panel-description mt-0">Apa yang sudah dikerjakan, kendalanya, dan saran untuk tahun depan, satu per seksi.</span>
                </div>
            </div>
            <div class="card-body pt-2">
                @forelse ($closeout['reports'] as $row)
                    <div class="ui-closeout-report" data-report-row="{{ $row['id'] }}">
                        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                            <h4 class="mb-0 me-auto">{{ $row['name'] }}</h4>
                            <span @class(['badge', 'badge-light-success' => $row['report'], 'badge-light-warning' => ! $row['report']])>{{ $row['report'] ? 'Sudah ditulis' : 'Belum ditulis' }}</span>
                            @if ($row['can_write'])
                                <button type="button" class="btn btn-sm btn-light-primary" data-report-edit data-report-modal="kt_modal_report"
                                    data-url="{{ $row['save_url'] }}" data-title="{{ $row['name'] }}"
                                    data-values="{{ json_encode(['summary' => $row['report']['summary'] ?? '', 'obstacles' => $row['report']['obstacles'] ?? '', 'recommendations' => $row['report']['recommendations'] ?? '']) }}">
                                    {{ $row['report'] ? 'Ubah laporan' : 'Tulis laporan' }}
                                </button>
                            @endif
                        </div>
                        @if ($row['report'])
                            <div class="row g-5">
                                <div class="col-md-4">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Yang sudah dikerjakan</div>
                                    <div class="ui-pre-line">{{ $row['report']['summary'] }}</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Kendala</div>
                                    <div class="ui-pre-line">{{ $row['report']['obstacles'] ?: '-' }}</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-muted fs-8 fw-bold text-uppercase mb-1">Saran untuk tahun depan</div>
                                    <div class="ui-pre-line">{{ $row['report']['recommendations'] ?: '-' }}</div>
                                </div>
                            </div>
                            @include('events.partials.closeout-photos', ['photos' => $row['report']['photos'], 'canRemove' => $row['can_write']])
                            <div class="text-muted fs-8 mt-3">Ditulis {{ $row['report']['author'] ?? '-' }}, {{ $row['report']['updated_label'] }}</div>
                        @else
                            <div class="text-muted">Belum ada laporan dari seksi ini.</div>
                        @endif
                    </div>
                @empty
                    <div class="text-muted">Event ini belum punya seksi.</div>
                @endforelse
            </div>
        </div>

        {{-- Evaluasi --}}
        <div class="row g-6">
            <div class="col-lg-6">
                <div class="card ui-panel h-100">
                    <div class="card-header"><div class="card-title"><h3 class="mb-0">Pekerjaan</h3></div></div>
                    <div class="card-body pt-4">
                        <div class="fs-2 fw-bold">{{ $closeout['work']['percent'] === null ? '-' : $closeout['work']['percent'].'%' }} <span class="fs-6 text-muted fw-semibold">selesai · {{ $closeout['work']['done'] }} dari {{ $closeout['work']['total'] }} tugas · {{ $closeout['work']['overdue'] }} terlambat</span></div>
                        <table class="table table-row-dashed align-middle mt-4 mb-0">
                            <thead><tr class="text-muted fs-7 fw-bold"><th>Seksi</th><th class="text-end">Selesai</th><th class="text-end">Tugas</th><th class="text-end">Terlambat</th></tr></thead>
                            <tbody>
                                @foreach ($closeout['divisions'] as $division)
                                    <tr>
                                        <td>{{ $division['name'] }}</td>
                                        <td class="text-end">{{ $division['percent'] === null ? '-' : $division['percent'].'%' }}</td>
                                        <td class="text-end">{{ $division['done'] }}/{{ $division['total'] }}</td>
                                        <td @class(['text-end', 'text-danger fw-bold' => $division['overdue'] > 0])>{{ $division['overdue'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card ui-panel h-100">
                    <div class="card-header"><div class="card-title"><h3 class="mb-0">Keuangan</h3></div></div>
                    <div class="card-body pt-4">
                        <div class="row g-4 mb-4">
                            @foreach (['Anggaran' => 'planned_label', 'Dana masuk' => 'income_label', 'Pengeluaran' => 'spent_label', 'Saldo' => 'balance_label'] as $label => $key)
                                <div class="col-6"><div class="text-muted fs-7">{{ $label }}</div><div class="fw-bold fs-4">{{ $closeout['finance']['totals'][$key] }}</div></div>
                            @endforeach
                        </div>
                        <table class="table table-row-dashed align-middle mb-0">
                            <thead><tr class="text-muted fs-7 fw-bold"><th>Seksi</th><th class="text-end">Anggaran</th><th class="text-end">Terpakai</th></tr></thead>
                            <tbody>
                                @foreach ($closeout['finance']['divisions'] as $division)
                                    <tr>
                                        <td>{{ $division['name'] }}</td>
                                        <td class="text-end">{{ $division['planned_label'] }}</td>
                                        <td @class(['text-end', 'text-danger fw-bold' => $division['spent'] > $division['planned']])>{{ $division['spent_label'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @if ($closeout['recommendations'] !== [])
                <div class="col-12">
                    <div class="card ui-panel">
                        <div class="card-header"><div class="card-title"><h3 class="mb-0">Saran untuk Tahun Depan</h3></div></div>
                        <div class="card-body pt-4">
                            @foreach ($closeout['recommendations'] as $item)
                                <div class="mb-4">
                                    <div class="fw-bold">{{ $item['division'] }}</div>
                                    <div class="ui-pre-line text-gray-700">{{ $item['text'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Tulis / ubah laporan seksi --}}
    <div class="modal fade" id="kt_modal_report" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered mw-750px">
            <div class="modal-content">
                <form data-report-form novalidate>
                    <div class="modal-header">
                        <div>
                            <h2 class="fw-bold mb-0">Laporan Seksi</h2>
                            <div class="text-muted fs-7" data-report-title></div>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal" aria-label="Tutup"><i class="ki-duotone ki-cross fs-1"><span class="path1"></span><span class="path2"></span></i></button>
                    </div>
                    <div class="modal-body px-lg-10">
                        <div class="fv-row mb-6">
                            <label class="required fw-semibold fs-6 mb-2" for="report_summary">Yang sudah dikerjakan</label>
                            <textarea name="summary" id="report_summary" class="form-control form-control-solid" rows="4" maxlength="5000" placeholder="Contoh: Liturgi dicetak 800 eksemplar, gladi bersih dua kali, ibadah berjalan sesuai susunan acara."></textarea>
                        </div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="report_obstacles">Kendala</label>
                            <textarea name="obstacles" id="report_obstacles" class="form-control form-control-solid" rows="3" maxlength="5000" placeholder="Opsional"></textarea>
                        </div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="report_recommendations">Saran untuk tahun depan</label>
                            <textarea name="recommendations" id="report_recommendations" class="form-control form-control-solid" rows="3" maxlength="5000" placeholder="Opsional"></textarea>
                        </div>
                        <div class="fv-row">
                            <label class="fw-semibold fs-6 mb-2" for="report_files">Tambah foto</label>
                            <input type="file" name="files[]" id="report_files" class="form-control form-control-solid" accept=".jpg,.jpeg,.png,.webp" multiple>
                            <div class="fs-7 text-muted mt-2">Maksimal {{ $maxPhotos }} foto sekali simpan. Foto dikompres otomatis.</div>
                        </div>
                    </div>
                    <div class="modal-footer flex-center">
                        <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" data-report-submit>
                            <span class="indicator-label">Simpan</span>
                            <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    {{-- Tulis / ubah laporan umum --}}
    <div class="modal fade" id="kt_modal_event_report" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered mw-750px">
            <div class="modal-content">
                <form data-report-form novalidate>
                    <div class="modal-header">
                        <div>
                            <h2 class="fw-bold mb-0">Laporan Umum</h2>
                            <div class="text-muted fs-7" data-report-title></div>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal" aria-label="Tutup"><i class="ki-duotone ki-cross fs-1"><span class="path1"></span><span class="path2"></span></i></button>
                    </div>
                    <div class="modal-body px-lg-10">
                        <div class="fv-row mb-6">
                            <label class="required fw-semibold fs-6 mb-2" for="event_report_summary">Ringkasan pelaksanaan</label>
                            <textarea name="summary" id="event_report_summary" class="form-control form-control-solid" rows="5" maxlength="10000" placeholder="Contoh: Rangkaian Natal berjalan dua hari dengan total 1.150 jemaat. Ibadah berlangsung khidmat dan tepat waktu."></textarea>
                        </div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="event_report_achievements">Capaian terhadap tujuan</label>
                            <textarea name="achievements" id="event_report_achievements" class="form-control form-control-solid" rows="3" maxlength="10000" placeholder="Opsional. Bandingkan dengan tujuan dan target di profil event."></textarea>
                        </div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="event_report_obstacles">Kendala umum</label>
                            <textarea name="obstacles" id="event_report_obstacles" class="form-control form-control-solid" rows="3" maxlength="10000" placeholder="Opsional"></textarea>
                        </div>
                        <div class="fv-row">
                            <label class="fw-semibold fs-6 mb-2" for="event_report_recommendations">Rekomendasi</label>
                            <textarea name="recommendations" id="event_report_recommendations" class="form-control form-control-solid" rows="3" maxlength="10000" placeholder="Opsional. Apa yang perlu dilakukan berbeda tahun depan."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer flex-center">
                        <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" data-report-submit>
                            <span class="indicator-label">Simpan</span>
                            <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Tulis / ubah laporan acara --}}
    <div class="modal fade" id="kt_modal_session_report" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered mw-750px">
            <div class="modal-content">
                <form data-report-form novalidate>
                    <div class="modal-header">
                        <div>
                            <h2 class="fw-bold mb-0">Laporan Acara</h2>
                            <div class="text-muted fs-7" data-report-title></div>
                        </div>
                        <button type="button" class="btn btn-icon btn-sm btn-active-icon-primary" data-bs-dismiss="modal" aria-label="Tutup"><i class="ki-duotone ki-cross fs-1"><span class="path1"></span><span class="path2"></span></i></button>
                    </div>
                    <div class="modal-body px-lg-10">
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="session_report_attendance">Jumlah yang hadir</label>
                            <input type="text" name="attendance" id="session_report_attendance" class="form-control form-control-solid mw-200px" inputmode="numeric" placeholder="Contoh: 650">
                        </div>
                        <div class="fv-row mb-6">
                            <label class="required fw-semibold fs-6 mb-2" for="session_report_summary">Jalannya acara</label>
                            <textarea name="summary" id="session_report_summary" class="form-control form-control-solid" rows="4" maxlength="5000" placeholder="Contoh: Ibadah dimulai tepat 19.00, paduan suara tampil tiga lagu, lilin dinyalakan bersama."></textarea>
                        </div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="session_report_notes">Catatan</label>
                            <textarea name="notes" id="session_report_notes" class="form-control form-control-solid" rows="3" maxlength="5000" placeholder="Opsional: kendala atau hal yang perlu diingat."></textarea>
                        </div>
                        <div class="fv-row">
                            <label class="fw-semibold fs-6 mb-2" for="session_report_files">Tambah foto</label>
                            <input type="file" name="files[]" id="session_report_files" class="form-control form-control-solid" accept=".jpg,.jpeg,.png,.webp" multiple>
                            <div class="fs-7 text-muted mt-2">Maksimal {{ $maxPhotos }} foto sekali simpan. Foto dikompres otomatis.</div>
                        </div>
                    </div>
                    <div class="modal-footer flex-center">
                        <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" data-report-submit>
                            <span class="indicator-label">Simpan</span>
                            <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('script')
    <script src="{{ asset('assets/js/events/closeout.js') }}"></script>
@endsection
