@extends('layouts.main_layout', ['title' => $event->name, 'breadcrum' => ['Event', $event->code]])

@section('content')
    <div class="ui-page" data-event-page data-status-url="{{ route('events.status', $event) }}" data-phase-url="{{ route('events.phase', $event) }}" data-copy-url="{{ route('events.copy', $event) }}">
        @include('events.partials.header', ['actionsView' => 'events.partials.overview-actions'])

        <div class="row g-5">
            <div class="col-xl-8">
                <div class="ui-detail-stack">
                    <div class="card ui-panel">
                        <div class="card-header">
                            <div class="card-title"><h3>Profil Event</h3></div>
                        </div>
                        <div class="card-body">
                            <div class="row g-7">
                                @foreach ([
                                    ['Tema', $event->theme],
                                    ['Subtema', $event->subtheme],
                                    ['Tanggal', $event->dateRangeLabel()],
                                    ['Masa Kepanitiaan', $event->committee_starts_on ? $event->committee_starts_on->locale('id')->translatedFormat('j M Y').' – '.($event->committee_ends_on?->locale('id')->translatedFormat('j M Y') ?? '…') : null],
                                    ['Tempat', $event->venue?->name ?? $event->location_text],
                                    ['Kategori', $event->category?->name],
                                    ['Unit Penanggung Jawab', $event->unit?->name],
                                    ['Penanggung Jawab Organisasi', $event->responsibleUser?->name],
                                    ['Target Peserta', $event->target_participants ? number_format($event->target_participants, 0, ',', '.').' orang' : null],
                                    ['Target Anggaran', $event->budget_target_amount !== null ? 'Rp '.number_format($event->budget_target_amount, 0, ',', '.') : null],
                                ] as [$label, $value])
                                    <div class="col-md-6 ui-info-item">
                                        <span class="ui-info-label">{{ $label }}</span>
                                        <span class="ui-info-value">{{ $value ?? '-' }}</span>
                                    </div>
                                @endforeach
                            </div>
                            @foreach ([['Deskripsi', $event->description], ['Latar Belakang', $event->background]] as [$label, $text])
                                @if ($text)
                                    <div class="separator my-6"></div>
                                    <div class="ui-info-item">
                                        <span class="ui-info-label">{{ $label }}</span>
                                        <div class="text-gray-700 fs-6 ui-pre-line">{{ $text }}</div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    @php($nextSession = $event->sessions->first(fn ($session) => ! $session->isPast($today)))
                    <div class="card ui-panel" data-event-sessions>
                        <div class="card-header">
                            <div class="card-title flex-column align-items-start">
                                <h3 class="mb-1">Rangkaian Acara</h3>
                                <span class="ui-panel-description mt-0">{{ $event->sessions->count() }} acara · {{ $event->dateRangeLabel() }}</span>
                            </div>
                        </div>
                        <div class="card-body pt-2">
                            @foreach ($event->sessions as $session)
                                <div @class(['ui-meeting-row', 'ui-session-past' => $session->isPast($today)]) data-event-session>
                                    <div @class(['ui-meeting-date', 'ui-meeting-date--past' => $session->isPast($today)])>
                                        <span class="ui-meeting-day">{{ $session->starts_on->format('j') }}</span>
                                        <span class="ui-meeting-month">{{ $session->starts_on->locale('id')->translatedFormat('M') }}</span>
                                    </div>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="ui-task-title">
                                            {{ $session->title }}
                                            @if ($session->isToday($today))
                                                <span class="badge badge-light-success ms-1">Hari ini</span>
                                            @elseif ($nextSession?->is($session))
                                                <span class="badge badge-light-primary ms-1">Berikutnya</span>
                                            @elseif ($session->isPast($today))
                                                <span class="badge badge-light ms-1">Sudah lewat</span>
                                            @endif
                                        </div>
                                        <div class="ui-task-meta">
                                            <span>{{ $session->dateLabel() }}</span>
                                            @if ($session->timeLabel())
                                                <span>{{ $session->timeLabel() }}</span>
                                            @endif
                                            <span>{{ $session->location ?? $event->venue?->name ?? $event->location_text ?? '' }}</span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="card ui-panel">
                        <div class="card-header">
                            <div class="card-title"><h3>Tujuan, Sasaran, dan Indikator</h3></div>
                        </div>
                        <div class="card-body">
                            @if ($event->objectives->isEmpty())
                                <div class="text-muted fs-6">Belum diisi. Tujuan dan indikator dipakai lagi saat menyusun proposal dan evaluasi.</div>
                            @else
                                @foreach ($objectiveTypes as $type)
                                    @if ($objectivesByType->has($type->value))
                                        <div class="mb-6">
                                            <div class="ui-info-label mb-3">{{ $type->label() }}</div>
                                            <ul class="mb-0 ps-5">
                                                @foreach ($objectivesByType[$type->value] as $objective)
                                                    <li class="text-gray-700 fs-6 mb-2">
                                                        {{ $objective->description }}
                                                        @if ($objective->target)
                                                            <span class="badge badge-light-primary ms-2">Target: {{ $objective->target }}</span>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                @if ($canViewMeetings)
                    <div class="card ui-panel mb-5" data-next-meeting>
                        <div class="card-header">
                            <div class="card-title"><h3>Rapat Berikutnya</h3></div>
                            <div class="card-toolbar">
                                <a href="{{ route('events.meetings', $event) }}" class="btn btn-sm btn-light-primary">Semua Rapat</a>
                            </div>
                        </div>
                        <div class="card-body pt-2">
                            @if ($nextMeeting)
                                <a href="{{ route('events.meetings.detail', [$event, $nextMeeting]) }}" class="ui-meeting-row">
                                    <div class="ui-meeting-date">
                                        <span class="ui-meeting-day">{{ $nextMeeting->meets_on->format('j') }}</span>
                                        <span class="ui-meeting-month">{{ $nextMeeting->meets_on->locale('id')->translatedFormat('M') }}</span>
                                    </div>
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="ui-task-title">{{ $nextMeeting->title }}</div>
                                        <div class="ui-task-meta">
                                            <span>{{ $nextMeeting->meets_on->locale('id')->translatedFormat('l') }} · {{ $nextMeeting->timeLabel() }}</span>
                                            @if ($nextMeeting->location)
                                                <span>{{ $nextMeeting->location }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </a>
                            @else
                                <div class="text-muted fs-6">Belum ada rapat yang dijadwalkan.</div>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($work)
                    <div class="card ui-panel mb-5" data-work-progress>
                        <div class="card-header">
                            <div class="card-title"><h3>Progres Kerja</h3></div>
                            <div class="card-toolbar">
                                <a href="{{ route('events.work', $event) }}" class="btn btn-sm btn-light-primary">Lihat Tugas</a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-end justify-content-between mb-2">
                                <span class="fs-2hx fw-bold text-gray-900" data-work-percent>{{ $work['progress']['percent'] === null ? 'N/A' : $work['progress']['percent'].'%' }}</span>
                                <span class="text-muted fs-7">{{ $work['progress']['total'] > 0 ? $work['completed'].' dari '.($work['open'] + $work['completed']).' tugas selesai' : 'Belum ada tugas' }}</span>
                            </div>
                            <div class="progress h-8px bg-light mb-6">
                                <div class="progress-bar bg-primary" style="width: {{ $work['progress']['percent'] ?? 0 }}%"></div>
                            </div>
                            <div class="row g-3 text-center">
                                @foreach ([['Belum Selesai', $work['open'], 'text-gray-900'], ['Terlambat', $work['overdue'], 'text-danger'], ['Selesai', $work['completed'], 'text-success']] as [$label, $value, $tone])
                                    <div class="col-4">
                                        <div class="border border-dashed border-gray-300 rounded py-3">
                                            <div class="fs-3 fw-bold {{ $tone }}">{{ $value }}</div>
                                            <div class="text-muted fs-8">{{ $label }}</div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
                <div class="card ui-panel">
                    <div class="card-header">
                        <div class="card-title"><h3>Riwayat Status</h3></div>
                    </div>
                    <div class="card-body">
                        <div class="ui-timeline">
                            @foreach ($history as $item)
                                @php($entry = $item['entry'])
                                <div class="ui-timeline-item">
                                    <div class="fw-semibold text-gray-800 fs-6">
                                        @if ($entry->from_status === null)
                                            Event dibuat sebagai {{ $entry->to_status->label() }}
                                        @elseif ($entry->from_status !== $entry->to_status)
                                            {{ $entry->from_status->label() }} → {{ $entry->to_status->label() }}
                                        @else
                                            Fase: {{ $entry->to_phase->label() }}
                                        @endif
                                    </div>
                                    <div class="text-muted fs-7">{{ $item['at'] }} · {{ $entry->actor?->name ?? 'Sistem' }}</div>
                                    @if ($entry->reason && $entry->from_status !== null)
                                        <div class="text-gray-700 fs-7 mt-1 ui-pre-line">{{ $entry->reason }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @can('update', $event)
        @include('events.partials.form-modal')
    @endcan

    @can('changeStatus', $event)
        <div class="modal fade" id="kt_modal_event_status" tabindex="-1" aria-hidden="true" aria-labelledby="kt_modal_event_status_title">
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title" id="kt_modal_event_status_title" data-status-title>Ubah Status</h3>
                        <button type="button" class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Tutup"><i class="las la-times fs-2"></i></button>
                    </div>
                    <form class="form" id="kt_form_event_status" novalidate>
                        <div class="modal-body">
                            <input type="hidden" name="status">
                            <div class="fv-row">
                                <label class="fw-semibold fs-6 mb-2" for="event_status_reason" data-status-reason-label>Catatan</label>
                                <textarea name="reason" id="event_status_reason" class="form-control form-control-solid" rows="4" maxlength="1000"></textarea>
                                <div class="fs-7 text-muted mt-2">Tercatat di riwayat status event.</div>
                            </div>
                        </div>
                        <div class="modal-footer flex-center">
                            <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary" data-status-submit>
                                <span class="indicator-label">Simpan</span>
                                <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan

    @can('changePhase', $event)
        <div class="modal fade" id="kt_modal_event_phase" tabindex="-1" aria-hidden="true" aria-labelledby="kt_modal_event_phase_title">
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title" id="kt_modal_event_phase_title">Ubah Fase</h3>
                        <button type="button" class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Tutup"><i class="las la-times fs-2"></i></button>
                    </div>
                    <form class="form" id="kt_form_event_phase" novalidate>
                        <div class="modal-body">
                            <div class="fv-row mb-7">
                                <label class="required fw-semibold fs-6 mb-2" for="event_phase">Fase</label>
                                <select name="phase" id="event_phase" class="form-select form-select-solid" data-control="select2" data-hide-search="true" data-dropdown-parent="#kt_modal_event_phase">
                                    @foreach ($phases as $phase)
                                        <option value="{{ $phase->value }}" @selected($event->phase === $phase)>{{ $phase->label() }}</option>
                                    @endforeach
                                </select>
                                <div class="fs-7 text-muted mt-2">Fase menunjukkan pekerjaan yang sedang berjalan dan tidak harus berurutan.</div>
                            </div>
                            <div class="fv-row">
                                <label class="fw-semibold fs-6 mb-2" for="event_phase_note">Catatan</label>
                                <textarea name="note" id="event_phase_note" class="form-control form-control-solid" rows="3" maxlength="1000"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer flex-center">
                            <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary" data-phase-submit>
                                <span class="indicator-label">Simpan</span>
                                <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan

    @can('create', \App\Models\Event::class)
        @php($nextStart = $event->starts_on->copy()->addYear())
        @php($nextName = preg_match('/\b(20\d\d)\b/', $event->name) === 1 ? preg_replace_callback('/\b(20\d\d)\b/', fn ($year) => (string) ((int) $year[1] + 1), $event->name) : $event->name.' (salinan)')
        <div class="modal fade" id="kt_modal_event_copy" tabindex="-1" aria-hidden="true" aria-labelledby="kt_modal_event_copy_title">
            <div class="modal-dialog modal-dialog-centered mw-600px">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 class="modal-title" id="kt_modal_event_copy_title">Salin untuk Tahun Depan</h3>
                        <button type="button" class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Tutup"><i class="las la-times fs-2"></i></button>
                    </div>
                    <form class="form" id="kt_form_event_copy" novalidate>
                        <div class="modal-body">
                            <div class="alert alert-light-primary py-3 fs-7 mb-7">
                                Ikut disalin: rangkaian acara, seksi, aturan jabatan, program kerja, tugas (kembali belum selesai, tanpa penanggung jawab), dan pos anggaran.
                                Tidak disalin: anggota panitia, rapat, keuangan, dokumen, dan laporan.
                            </div>
                            <div class="fv-row mb-7">
                                <label class="required fw-semibold fs-6 mb-2" for="event_copy_name">Nama event baru</label>
                                <input type="text" name="name" id="event_copy_name" class="form-control form-control-solid" maxlength="200" value="{{ $nextName }}">
                            </div>
                            <div class="fv-row">
                                <label class="required fw-semibold fs-6 mb-2" for="event_copy_starts_on">Tanggal acara pertama</label>
                                <input type="text" name="starts_on" id="event_copy_starts_on" class="form-control form-control-solid" data-date-picker value="{{ $nextStart->toDateString() }}">
                                <div class="fs-7 text-muted mt-2">Tanggal acara, program, dan tenggat tugas ikut bergeser sejauh selisih tanggal ini.</div>
                            </div>
                        </div>
                        <div class="modal-footer flex-center">
                            <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary" data-copy-submit>
                                <span class="indicator-label">Buat event baru</span>
                                <span class="indicator-progress">Menyalin...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan

    @can('viewSummary', $event)
        @include('events.partials.summary-modal')
    @endcan

    @include('events.partials.event-guide')
@endsection

@section('script')
    <script src="{{ asset('assets/js/events/form.js') }}"></script>
    <script src="{{ asset('assets/js/events/overview.js') }}"></script>
    <script src="{{ asset('assets/js/events/summary.js') }}"></script>
@endsection
