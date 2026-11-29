{{-- One open task: tap to open it. Only one's own tasks get the round button to finish them;
     someone else's task shows who does it. --}}
<div class="app-task" data-app-task @isset($task['division_key']) data-division="{{ $task['division_key'] }}" @endisset>
    @if ($task['can_complete'])
        <button type="button" class="app-task-check" data-complete-url="{{ $task['complete_url'] }}" data-complete-title="{{ $task['title'] }}" aria-label="Tandai selesai: {{ $task['title'] }}">
            <x-mobile.icon name="check" />
        </button>
    @elseif (! empty($task['owner_initial']))
        <span class="app-task-owner" aria-hidden="true">{{ $task['owner_initial'] }}</span>
    @else
        <span class="app-task-check is-locked" aria-hidden="true"></span>
    @endif
    <a href="{{ $task['app_url'] }}" class="app-task-body">
        <strong>{{ $task['title'] }}</strong>
        <small>
            @if ($task['due'])
                <span class="app-due is-{{ $task['due']['tone'] ?: 'later' }}">{{ $task['due']['label'] }}</span>
            @endif
            @if (! empty($task['parent']))
                <span>Bagian dari {{ $task['parent'] }}</span>
            @elseif (! empty($task['owner']))
                <span>{{ $task['owner'] }}</span>
            @elseif (! empty($task['division']))
                <span>{{ $task['division'] }}</span>
            @endif
            @if (isset($task['division_key']))
                <span>{{ $task['division'] }}</span>
            @endif
            @if (! empty($task['event']))
                <span>{{ $task['event'] }}</span>
            @endif
            @if (! empty($task['comments']))
                <span class="app-task-comments"><x-mobile.icon name="message" />{{ $task['comments'] }}</span>
            @endif
        </small>
    </a>
</div>
