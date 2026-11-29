{{-- One task comment; also the template comments.js fills for new ones. --}}
<article @class(['app-comment', 'is-mine' => $comment['is_mine']]) data-comment="{{ $comment['id'] }}">
    <span class="app-comment-avatar" data-comment-initial>{{ $comment['initial'] }}</span>
    <div class="app-comment-bubble">
        <header>
            <strong data-comment-author>{{ $comment['author'] }}</strong>
            <small data-comment-when>{{ $comment['when'] }}</small>
        </header>
        <p data-comment-body>{{ $comment['body'] }}</p>
        <button type="button" class="app-comment-remove" data-comment-remove="{{ $comment['delete_url'] }}" @if (! $comment['delete_url']) hidden @endif>Hapus</button>
    </div>
</article>
