@extends('layouts.mobile')

@section('heading', 'Jadwal')

@section('content')
    <div class="app-page-head">
        <h2>Jadwal</h2>
        <p>Rapat, acara, dan kegiatan {{ $scheduleDays }} hari ke depan dari semua event Anda.</p>
    </div>

    @if ($days === [])
        <div class="app-empty">
            <x-mobile.icon name="calendar" />
            <strong>Belum ada jadwal</strong>
            <p>Rapat dan kegiatan yang dijadwalkan panitia akan muncul di sini.</p>
        </div>
    @else
        <section class="app-section app-agenda-list">
            @foreach ($days as $day)
                @foreach ($day['items'] as $item)
                    @include('mobile.partials.agenda-item', ['item' => $item, 'showEvent' => count($shell['events']) > 1])
                @endforeach
            @endforeach
        </section>
    @endif
@endsection
