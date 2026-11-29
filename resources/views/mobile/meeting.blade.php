@extends('layouts.mobile')

@section('heading', 'Rapat')
@section('back', route('app.events.meetings', $event))

@section('content')
    <article class="app-card app-detail">
        <div class="app-chips">
            <span class="app-chip">{{ $meeting->division?->name ?? 'Pengurus Inti' }}</span>
            @if ($meeting->hasMinutes())
                <span class="app-chip is-success">Notulen ada</span>
            @endif
        </div>
        <h2 class="app-detail-title">{{ $meeting->title }}</h2>
        <ul class="app-meta">
            <li><x-mobile.icon name="calendar" class="app-icon app-icon-sm" />{{ $meeting->meets_on->locale('id')->translatedFormat('l, j F Y') }}</li>
            <li><x-mobile.icon name="clock" class="app-icon app-icon-sm" />{{ $meeting->timeLabel() }}</li>
            @if ($meeting->location)
                <li><x-mobile.icon name="pin" class="app-icon app-icon-sm" />{{ $meeting->location }}</li>
            @endif
        </ul>
        @if ($meeting->agendaItems() !== [])
            <div class="app-detail-block">
                <h3>Agenda</h3>
                <ol class="app-ol">
                    @foreach ($meeting->agendaItems() as $agenda)
                        <li>{{ $agenda }}</li>
                    @endforeach
                </ol>
            </div>
        @endif
    </article>

    <section class="app-section" id="notulen">
        <h3 class="app-section-title">Notulen</h3>
        @if ($meeting->hasMinutes())
            <div class="app-card app-prose">{!! $minutesHtml !!}</div>
            @if ($meeting->minutesAuthor)
                <p class="app-muted-line">Ditulis oleh {{ $meeting->minutesAuthor->name }}</p>
            @endif
        @else
            <p class="app-muted-line">Notulen belum ditulis.</p>
        @endif
    </section>

    @if ($meeting->decisions->isNotEmpty())
        <section class="app-section">
            <h3 class="app-section-title">Keputusan <span class="app-count">{{ $meeting->decisions->count() }}</span></h3>
            <div class="app-card app-detail-block">
                <ol class="app-ol">
                    @foreach ($meeting->decisions as $decision)
                        <li>{{ $decision->body }}</li>
                    @endforeach
                </ol>
            </div>
        </section>
    @endif

    @if ($meeting->actionItems->isNotEmpty())
        <section class="app-section">
            <h3 class="app-section-title">Tindak lanjut <span class="app-count">{{ $meeting->actionItems->count() }}</span></h3>
            <div class="app-card app-list">
                @foreach ($meeting->actionItems as $item)
                    @php($isDone = $item->task?->status === \App\Enums\TaskStatus::Completed)
                    @if ($item->task)
                        <a href="{{ route('app.events.task', [$event, $item->task]) }}" class="app-row">
                    @else
                        <div class="app-row">
                    @endif
                        <span @class(['app-mini-check', 'is-done' => $isDone])>@if ($isDone)<x-mobile.icon name="check" />@endif</span>
                        <span class="app-row-body">
                            <strong>{{ $item->title }}</strong>
                            <small>{{ $item->owner?->user?->name ?? 'Belum ada PIC' }}@if ($item->due_on) · {{ $item->due_on->locale('id')->translatedFormat('j M Y') }}@endif</small>
                        </span>
                    @if ($item->task)
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    <section class="app-section">
        <h3 class="app-section-title">Hadir <span class="app-count">{{ count($present) }}</span></h3>
        @if ($present === [])
            <p class="app-muted-line">Belum ada absensi.</p>
        @else
            <ul class="app-card app-list app-attendees">
                @foreach ($present as $name)
                    <li class="app-row">
                        <span class="app-avatar is-sm">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                        <span class="app-row-body"><strong>{{ $name }}</strong></span>
                        <span class="app-row-check"><x-mobile.icon name="check" class="app-icon app-icon-sm" /></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <aside class="app-note">
        <x-mobile.icon name="laptop" />
        <p>Absensi, notulen, keputusan, dan penugasan diisi lewat <strong>laptop atau komputer</strong>.</p>
    </aside>
@endsection
