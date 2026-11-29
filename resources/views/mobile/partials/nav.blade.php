{{-- The bottom bar: four places and the + button in the middle. --}}
<nav class="app-nav" aria-label="Menu utama">
    <a href="{{ route('app.home') }}" @class(['is-active' => request()->routeIs('app.home', 'app.events.cash', 'app.events.meetings', 'app.events.meeting', 'app.events.division', 'app.events.report')])>
        <x-mobile.icon name="home" /><span>Beranda</span>
    </a>
    <a href="{{ route('app.tasks') }}" @class(['is-active' => request()->routeIs('app.tasks', 'app.events.task')])>
        <x-mobile.icon name="tasks" /><span>Tugas</span>
    </a>
    <button type="button" class="app-nav-plus" data-sheet-open="actions" aria-label="Catat cepat" @disabled(($shell['event'] ?? null) === null)>
        <span><x-mobile.icon name="plus" /></span>
    </button>
    <a href="{{ route('app.schedule') }}" @class(['is-active' => request()->routeIs('app.schedule')])>
        <x-mobile.icon name="calendar" /><span>Jadwal</span>
    </a>
    <a href="{{ route('app.account') }}" @class(['is-active' => request()->routeIs('app.account')])>
        <x-mobile.icon name="user" /><span>Akun</span>
    </a>
</nav>
