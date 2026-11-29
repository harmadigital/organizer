@extends('layouts.mobile')

@section('heading', 'Rapat')
@section('back', route('app.home'))

@section('content')
    <div class="app-page-head">
        <h2>Rapat</h2>
        <p>Hasil rapat dan notulen. Rapat dijadwalkan dan diisi lewat versi desktop.</p>
    </div>

    <section class="app-section">
        <h3 class="app-section-title">Akan datang</h3>
        @forelse ($upcoming as $meeting)
            @include('mobile.partials.meeting-row', ['meeting' => $meeting])
        @empty
            <p class="app-muted-line">Belum ada rapat terjadwal.</p>
        @endforelse
    </section>

    @if ($past !== [])
        <section class="app-section">
            <h3 class="app-section-title">Sudah lewat</h3>
            @foreach ($past as $meeting)
                @include('mobile.partials.meeting-row', ['meeting' => $meeting])
            @endforeach
        </section>
    @endif
@endsection
