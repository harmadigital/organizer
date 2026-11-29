@extends('layouts.mobile')

@section('heading', 'Tugas')
@section('back', url()->previous() !== url()->current() ? url()->previous() : route('app.tasks'))

@section('content')
    <article class="app-card app-detail">
        <div class="app-chips">
            <span class="app-chip is-{{ $task->status->tone() }}">{{ $task->status->label() }}</span>
            @if ($due)
                <span class="app-due is-{{ $due['tone'] ?: 'later' }}">{{ $due['label'] }}</span>
            @endif
        </div>
        <h2 class="app-detail-title">{{ $task->title }}</h2>
        @if ($task->parent)
            <p class="app-detail-parent">Bagian dari <a href="{{ route('app.events.task', [$event, $task->parent]) }}">{{ $task->parent->title }}</a></p>
        @endif

        <dl class="app-facts">
            <div><dt>Seksi</dt><dd>{{ $task->division?->name ?? 'Pengurus Inti' }}</dd></div>
            <div><dt>Penanggung jawab</dt><dd>{{ $task->owner?->user?->name ?? 'Belum ditentukan' }}</dd></div>
            @if ($task->assignees->isNotEmpty())
                <div><dt>Bersama</dt><dd>{{ $task->assignees->map(fn ($member) => $member->user->name)->join(', ') }}</dd></div>
            @endif
            @if ($task->due_on)
                <div><dt>Tenggat</dt><dd>{{ $task->due_on->locale('id')->translatedFormat('l, j F Y') }}</dd></div>
            @endif
            <div><dt>Event</dt><dd>{{ $event->name }}</dd></div>
        </dl>

        @if ($task->description)
            <div class="app-detail-block">
                <h3>Keterangan</h3>
                <p class="app-pre">{{ $task->description }}</p>
            </div>
        @endif

        @if ($task->result)
            <div class="app-detail-block is-success">
                <h3>Hasil</h3>
                <p class="app-pre">{{ $task->result }}</p>
            </div>
        @endif
    </article>

    @if ($subtasks !== [])
        <section class="app-section">
            <h3 class="app-section-title">Subtugas</h3>
            <div class="app-card app-list">
                @foreach ($subtasks as $subtask)
                    <a href="{{ $subtask['url'] }}" class="app-row">
                        <span @class(['app-mini-check', 'is-done' => $subtask['is_done']])>@if ($subtask['is_done'])<x-mobile.icon name="check" />@endif</span>
                        <span class="app-row-body"><strong>{{ $subtask['title'] }}</strong></span>
                        <x-mobile.icon name="chevron-right" class="app-icon app-icon-sm" />
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($canComplete)
        <div class="app-sticky-actions">
            <button type="button" class="app-btn app-btn-success" data-complete-url="{{ route('events.tasks.complete', [$event, $task]) }}" data-complete-title="{{ $task->title }}" data-complete-then="{{ route('app.tasks') }}">
                <x-mobile.icon name="check" /> Tandai selesai
            </button>
        </div>
    @endif

    <section class="app-section" id="komentar" data-comments data-feed="{{ $commentsFeed }}">
        <h3 class="app-section-title">Komentar <span class="app-count" data-comment-count>{{ count($comments) }}</span></h3>
        <div class="app-comments" data-comment-list>
            @foreach ($comments as $comment)
                @include('mobile.partials.comment', ['comment' => $comment])
            @endforeach
        </div>
        <p class="app-muted-line" data-comment-empty @if ($comments !== []) hidden @endif>Belum ada komentar. Tulis yang pertama.</p>

        @if ($commentForm)
            <form class="app-composer" data-comment-form action="{{ $commentForm['url'] }}" novalidate>
                <label class="visually-hidden" for="comment_body">Tulis komentar</label>
                <textarea id="comment_body" name="body" rows="1" maxlength="2000" placeholder="Tulis komentar…" required></textarea>
                <button type="submit" class="app-composer-send" aria-label="Kirim komentar"><x-mobile.icon name="send" /></button>
            </form>
        @endif
    </section>

    <template data-comment-template>
        @include('mobile.partials.comment', ['comment' => ['id' => 0, 'author' => '', 'initial' => '', 'when' => '', 'body' => '', 'is_mine' => false, 'delete_url' => null]])
    </template>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/mobile/comments.js') }}"></script>
@endpush
