@extends('layouts.main_layout', ['title' => 'Hari Ini', 'breadcrum' => []])

{{--
    Hari Ini: tugas saya (yang terlambat dan paling dekat tenggatnya di atas, dengan Tandai
    Selesai), jadwal seminggu, notifikasi terbaru, dan event saya. Data dari TodayBoard.
--}}
@section('content')
    <div class="ui-page" data-today-page>
        <div class="ui-today-head">
            <div class="min-w-0">
                <h1 class="ui-today-greeting">{{ $board['greeting'] }}, {{ Auth::user()->name }}</h1>
                <div class="text-muted fs-6">{{ $board['date_label'] }}</div>
            </div>
            <div class="ui-install d-none" data-install-app>
                <button type="button" class="btn btn-sm btn-light-primary" data-install-button>
                    <i class="ki-duotone ki-phone fs-4"><span class="path1"></span><span class="path2"></span></i> Pasang di HP
                </button>
            </div>
        </div>
        <div class="alert alert-light-primary d-none py-3 mb-0" data-install-ios>
            Pasang di iPhone: ketuk tombol <strong>Bagikan</strong> di Safari, lalu pilih <strong>Tambahkan ke Layar Utama</strong>.
        </div>

        <div class="row g-5">
            <div class="col-xl-8">
                <div class="card ui-panel h-100">
                    <div class="card-header">
                        <div class="card-title flex-column align-items-start">
                            <h3 class="mb-1">Tugas Saya</h3>
                            <span class="ui-panel-description mt-0">{{ count($board['tasks']) > 0 ? count($board['tasks']).' tugas belum selesai. Yang terlambat dan paling dekat tenggatnya di atas.' : 'Semua tugas Anda sudah selesai.' }}</span>
                        </div>
                    </div>
                    <div class="card-body pt-2" data-today-tasks>
                        @forelse ($board['tasks'] as $task)
                            <div class="ui-today-task" data-today-task="{{ $task['id'] }}">
                                <div class="flex-grow-1 min-w-0">
                                    <a href="{{ $task['url'] }}" class="ui-task-title d-block text-break">{{ $task['title'] }}</a>
                                    <div class="ui-task-meta">
                                        @if ($task['due'])
                                            <span @class(['ui-due', 'ui-due--'.$task['due']['tone'] => $task['due']['tone'] !== ''])>
                                                <i class="ki-duotone ki-calendar fs-6"><span class="path1"></span><span class="path2"></span></i> {{ $task['due']['label'] }}
                                            </span>
                                        @endif
                                        @if ($task['event'])
                                            <span>{{ $task['event'] }}</span>
                                        @endif
                                        <span>{{ $task['division'] }}</span>
                                        @if ($task['parent'])
                                            <span>Bagian dari: {{ $task['parent'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if ($task['can_complete'])
                                    <button type="button" class="btn btn-sm btn-success flex-shrink-0" data-today-complete
                                        data-url="{{ $task['complete_url'] }}" data-title="{{ $task['title'] }}" aria-label="Tandai selesai: {{ $task['title'] }}">
                                        <i class="ki-duotone ki-check fs-4"></i> Tandai Selesai
                                    </button>
                                @endif
                            </div>
                        @empty
                            <div class="ui-empty-state">
                                <i class="ki-duotone ki-check-circle fs-3x text-success mb-3"><span class="path1"></span><span class="path2"></span></i>
                                <div class="fw-semibold text-gray-800 fs-5">{{ $board['serves'] ? 'Tidak ada tugas yang menunggu Anda' : 'Anda belum menjadi panitia aktif' }}</div>
                                <div class="text-muted fs-7 mt-1">{{ $board['serves'] ? 'Tugas baru dari seksi Anda akan muncul di sini.' : 'Tugas dan jadwal akan muncul di sini setelah Anda menerima undangan panitia.' }}</div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-xl-4 d-flex flex-column gap-5">
                <div class="card ui-panel">
                    <div class="card-header">
                        <div class="card-title"><h3>Jadwal Seminggu</h3></div>
                        <div class="card-toolbar"><a href="{{ route('calendar.index') }}" class="btn btn-sm btn-light-primary">Kalender</a></div>
                    </div>
                    <div class="card-body pt-2">
                        @forelse ($board['schedule'] as $day)
                            <div @class(['ui-info-label mt-4 mb-1', 'text-primary' => $day['is_today']])>{{ $day['date_label'] }}</div>
                            @foreach ($day['items'] as $item)
                                <a href="{{ $item['url'] }}" class="ui-today-agenda">
                                    <span class="ui-calendar-dot ui-calendar-dot--{{ $item['tone'] }} mt-2"></span>
                                    <span class="min-w-0">
                                        <span class="ui-task-title d-block text-break">{{ $item['title'] }}</span>
                                        <span class="ui-task-meta">{{ collect([$item['type_label'], $item['time_label']])->filter()->implode(' · ') }}</span>
                                    </span>
                                </a>
                            @endforeach
                        @empty
                            <div class="text-muted fs-6 py-2">Tidak ada rapat atau acara dalam seminggu ke depan.</div>
                        @endforelse
                    </div>
                </div>

                <div class="card ui-panel">
                    <div class="card-header">
                        <div class="card-title"><h3>Notifikasi</h3></div>
                        <div class="card-toolbar"><a href="{{ route('notifications.index') }}" class="btn btn-sm btn-light-primary">Semua</a></div>
                    </div>
                    <div class="card-body pt-2 ui-notice-list">
                        @forelse ($board['notices'] as $notice)
                            @include('notifications.partials.item', ['notice' => $notice])
                        @empty
                            <div class="text-muted fs-6 py-2">Belum ada notifikasi.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        @if ($board['events'] !== [])
            <div>
                <h3 class="fs-4 fw-bold text-gray-900 mb-4">{{ $board['serves'] ? 'Event Saya' : 'Event yang berjalan' }}</h3>
                <div class="row g-5">
                    @foreach ($board['events'] as $event)
                        <div class="col-md-6 col-xl-4">
                            <a href="{{ $event['url'] }}" class="ui-today-event">
                                <div class="d-flex align-items-start justify-content-between gap-3">
                                    <span class="ui-task-title text-break">{{ $event['name'] }}</span>
                                    <span class="badge badge-light-{{ $event['status']['tone'] }} flex-shrink-0">{{ $event['status']['label'] }}</span>
                                </div>
                                <div class="text-muted fs-7 mt-1">{{ $event['date_label'] }}</div>
                                @if ($event['next'])
                                    <div class="ui-today-next">
                                        <span class="fw-bold text-primary">{{ $event['next']['countdown'] }}</span>
                                        <span class="text-gray-700">{{ $event['next']['title'] }}</span>
                                    </div>
                                @endif
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    @include('events.partials.task-complete-modal')
@endsection

@section('script')
    <script src="{{ asset('assets/js/events/task-complete.js') }}"></script>
    <script src="{{ asset('assets/js/today.js') }}"></script>
@endsection
