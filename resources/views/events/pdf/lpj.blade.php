<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>LPJ {{ $closeout['event']['name'] }}</title>
    <style>
        @page { margin: 2cm 2cm 2.2cm 2cm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #1d2327; line-height: 1.45; }
        .organization { font-size: 9pt; color: #646970; text-transform: uppercase; letter-spacing: .05em; }
        .cover { text-align: center; padding-top: 5cm; page-break-after: always; }
        .cover h1 { font-size: 20pt; margin: 18px 0 6px; }
        .cover .event { font-size: 15pt; font-weight: bold; }
        .cover .meta { margin-top: 14px; color: #50575e; }
        h2 { font-size: 13pt; margin: 22px 0 8px; padding-bottom: 4px; border-bottom: 2px solid #1d2327; }
        h3 { font-size: 11pt; margin: 16px 0 6px; }
        table.list { border-collapse: collapse; width: 100%; margin-bottom: 6px; }
        table.list th { text-align: left; background: #f0f0f1; font-size: 8.5pt; }
        table.list th, table.list td { border: 1px solid #dcdcde; padding: 4px 6px; vertical-align: top; }
        table.list td.money, table.list th.money { text-align: right; white-space: nowrap; }
        table.list tr.total td { font-weight: bold; background: #f6f7f7; }
        .meta td { padding: 2px 12px 2px 0; vertical-align: top; }
        .meta td.label { color: #646970; width: 120px; }
        .muted { color: #646970; }
        .pre { white-space: pre-line; }
        .label { font-weight: bold; margin-top: 6px; }
        .photos { width: 100%; margin-top: 6px; }
        .photos td { width: 50%; padding: 3px; vertical-align: top; }
        .photos img { width: 100%; }
        .section { page-break-inside: avoid; }
        .signatures { width: 100%; margin-top: 40px; }
        .signatures td { width: 33%; text-align: center; vertical-align: top; padding-top: 0; }
        .signatures .space { height: 60px; }
        .footer { margin-top: 22px; font-size: 8.5pt; color: #646970; border-top: 1px solid #dcdcde; padding-top: 6px; }
    </style>
</head>
<body>
    @php
        $event = $closeout['event'];
        $finance = $closeout['finance'];
        $work = $closeout['work'];
        $signer = fn (string $kind) => collect($closeout['committee']['core'])->firstWhere('kind', $kind);
        $global = $closeout['event_report']['report'];
    @endphp

    <div class="cover">
        <div class="organization">{{ $event['organization'] }}</div>
        <h1>Laporan Pertanggungjawaban</h1>
        <div class="event">{{ $event['name'] }}</div>
        <div class="meta">{{ $event['date_label'] }}@if ($event['venue']) · {{ $event['venue'] }}@endif</div>
        <div class="meta muted">Dicetak {{ $closeout['printed_at'] }}</div>
    </div>

    <h2>1. Gambaran Umum</h2>
    <table class="meta">
        <tr><td class="label">Nama kegiatan</td><td>{{ $event['name'] }}</td></tr>
        <tr><td class="label">Tanggal</td><td>{{ $event['date_label'] }}</td></tr>
        @if ($event['venue'])
            <tr><td class="label">Tempat</td><td>{{ $event['venue'] }}</td></tr>
        @endif
    </table>
    @if ($event['description'])
        <p class="pre">{{ $event['description'] }}</p>
    @endif
    @if ($event['sessions'] !== [])
        <h3>Rangkaian acara</h3>
        <table class="list">
            <tr><th>Acara</th><th>Tanggal</th><th>Waktu</th><th>Tempat</th></tr>
            @foreach ($event['sessions'] as $session)
                <tr><td>{{ $session['title'] }}</td><td>{{ $session['date_label'] }}</td><td>{{ $session['time_label'] ?? '-' }}</td><td>{{ $session['location'] ?? '-' }}</td></tr>
            @endforeach
        </table>
    @endif

    <h2>2. Susunan Panitia</h2>
    <table class="list">
        <tr><th style="width: 40%">Jabatan</th><th>Nama</th></tr>
        @foreach ($closeout['committee']['core'] as $person)
            <tr><td>{{ $person['role'] }}</td><td>{{ $person['name'] }}</td></tr>
        @endforeach
        @foreach ($closeout['committee']['divisions'] as $division)
            <tr><td colspan="2" style="background: #f6f7f7; font-weight: bold;">{{ $division['name'] }}</td></tr>
            @forelse ($division['people'] as $person)
                <tr><td>{{ $person['role'] }}</td><td>{{ $person['name'] }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted">Belum ada anggota.</td></tr>
            @endforelse
        @endforeach
    </table>

    <h2>3. Hasil Kegiatan</h2>
    @if ($global === null)
        <div class="muted">Laporan umum belum ditulis.</div>
    @else
        <div class="label">Ringkasan</div>
        <div class="pre">{{ $global['summary'] }}</div>
        @if ($event['objectives'] !== [])
            <div class="label">Tujuan dan sasaran</div>
            <table class="list">
                <tr><th style="width: 22%">Jenis</th><th>Uraian</th><th style="width: 25%">Target</th></tr>
                @foreach ($event['objectives'] as $objective)
                    <tr><td>{{ $objective['type'] }}</td><td>{{ $objective['description'] }}</td><td>{{ $objective['target'] ?? '-' }}</td></tr>
                @endforeach
            </table>
        @endif
        @if ($global['achievements'])
            <div class="label">Capaian</div>
            <div class="pre">{{ $global['achievements'] }}</div>
        @endif
        @if ($global['obstacles'])
            <div class="label">Kendala</div>
            <div class="pre">{{ $global['obstacles'] }}</div>
        @endif
        @if ($global['recommendations'])
            <div class="label">Rekomendasi</div>
            <div class="pre">{{ $global['recommendations'] }}</div>
        @endif
        <div class="muted" style="font-size: 8.5pt; margin-top: 4px;">Ditulis {{ $global['author'] ?? '-' }}, {{ $global['updated_label'] }}</div>
    @endif

    <h2>4. Pelaksanaan Acara</h2>
    @forelse ($closeout['acara'] as $row)
        <div class="section">
            <h3>{{ $row['title'] }}</h3>
            <div class="muted">{{ $row['date_label'] }}@if ($row['time_label']) · {{ $row['time_label'] }}@endif @if ($row['location']) · {{ $row['location'] }}@endif</div>
            @if ($row['report'] === null)
                <div class="muted">Laporan acara belum ditulis.</div>
            @else
                @if ($row['report']['attendance'] !== null)
                    <div class="label">Jumlah hadir</div>
                    <div>{{ number_format($row['report']['attendance'], 0, ',', '.') }} orang</div>
                @endif
                <div class="label">Jalannya acara</div>
                <div class="pre">{{ $row['report']['summary'] }}</div>
                @if ($row['report']['notes'])
                    <div class="label">Catatan</div>
                    <div class="pre">{{ $row['report']['notes'] }}</div>
                @endif
                @include('events.pdf.partials.lpj-photos', ['photos' => $sessionPhotos[$row['id']] ?? []])
                <div class="muted" style="font-size: 8.5pt; margin-top: 4px;">Ditulis {{ $row['report']['author'] ?? '-' }}, {{ $row['report']['updated_label'] }}</div>
            @endif
        </div>
    @empty
        <div class="muted">Event ini tidak punya rangkaian acara.</div>
    @endforelse

    <h2>5. Laporan Seksi</h2>
    @foreach ($closeout['reports'] as $row)
        <div class="section">
            <h3>{{ $row['name'] }}</h3>
            @if ($row['report'] === null)
                <div class="muted">Laporan belum ditulis.</div>
            @else
                <div class="label">Yang sudah dikerjakan</div>
                <div class="pre">{{ $row['report']['summary'] }}</div>
                @if ($row['report']['obstacles'])
                    <div class="label">Kendala</div>
                    <div class="pre">{{ $row['report']['obstacles'] }}</div>
                @endif
                @if ($row['report']['recommendations'])
                    <div class="label">Saran untuk tahun depan</div>
                    <div class="pre">{{ $row['report']['recommendations'] }}</div>
                @endif
                @include('events.pdf.partials.lpj-photos', ['photos' => $photos[$row['id']] ?? []])
                <div class="muted" style="font-size: 8.5pt; margin-top: 4px;">Ditulis {{ $row['report']['author'] ?? '-' }}, {{ $row['report']['updated_label'] }}</div>
            @endif
        </div>
    @endforeach

    <h2>6. Laporan Keuangan</h2>
    <table class="list">
        <tr><th>Uraian</th><th class="money">Jumlah</th></tr>
        <tr><td>Total anggaran</td><td class="money">{{ $finance['totals']['planned_label'] }}</td></tr>
        <tr><td>Dana masuk</td><td class="money">{{ $finance['totals']['income_label'] }}</td></tr>
        <tr><td>Pengeluaran</td><td class="money">{{ $finance['totals']['spent_label'] }}</td></tr>
        <tr class="total"><td>Saldo akhir</td><td class="money">{{ $finance['totals']['balance_label'] }}</td></tr>
    </table>

    @if ($finance['divisions'] !== [])
        <h3>Anggaran dan realisasi per seksi</h3>
        <table class="list">
            <tr><th>Seksi</th><th class="money">Anggaran</th><th class="money">Terpakai</th><th class="money">Sisa</th></tr>
            @foreach ($finance['divisions'] as $division)
                <tr>
                    <td>{{ $division['name'] }}</td>
                    <td class="money">{{ $division['planned_label'] }}</td>
                    <td class="money">{{ $division['spent_label'] }}</td>
                    <td class="money">{{ \App\Services\FinanceReport::rupiah($division['planned'] - $division['spent']) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h3>Buku kas</h3>
    @if ($cashbook === [])
        <div class="muted">Tidak ada dana masuk atau pengeluaran.</div>
    @else
        <table class="list">
            <tr><th>Tanggal</th><th>Uraian</th><th>Seksi / pos</th><th class="money">Masuk</th><th class="money">Keluar</th><th class="money">Saldo</th></tr>
            @foreach ($cashbook as $entry)
                <tr>
                    <td style="white-space: nowrap;">{{ $entry['date'] }}</td>
                    <td>{{ $entry['description'] }}@if ($entry['receipts'] > 0) <span class="muted">(nota)</span>@endif</td>
                    <td>{{ $entry['where'] }}</td>
                    <td class="money">{{ $entry['debit'] }}</td>
                    <td class="money">{{ $entry['credit'] }}</td>
                    <td class="money">{{ $entry['balance'] }}</td>
                </tr>
            @endforeach
        </table>
        <div class="muted" style="font-size: 8.5pt;">Nota tersimpan di aplikasi pada transaksi yang bertanda (nota).</div>
    @endif

    <h2>7. Evaluasi</h2>
    <table class="list">
        <tr><th>Uraian</th><th>Hasil</th></tr>
        <tr><td>Pekerjaan selesai</td><td>{{ $work['percent'] === null ? '-' : $work['percent'].'%' }} ({{ $work['done'] }} dari {{ $work['total'] }} tugas)</td></tr>
        <tr><td>Tugas terlambat saat dicetak</td><td>{{ $work['overdue'] }}</td></tr>
        <tr><td>Rapat yang diadakan</td><td>{{ $closeout['meetings']['held'] }}</td></tr>
        <tr><td>Rapat tanpa notulen</td><td>{{ count($closeout['meetings']['without_minutes']) }}</td></tr>
    </table>

    @if ($closeout['divisions'] !== [])
        <h3>Pekerjaan per seksi</h3>
        <table class="list">
            <tr><th>Seksi</th><th>Selesai</th><th>Tugas</th><th>Terlambat</th></tr>
            @foreach ($closeout['divisions'] as $division)
                <tr>
                    <td>{{ $division['name'] }}</td>
                    <td>{{ $division['percent'] === null ? '-' : $division['percent'].'%' }}</td>
                    <td>{{ $division['done'] }} dari {{ $division['total'] }}</td>
                    <td>{{ $division['overdue'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($closeout['recommendations'] !== [])
        <h3>Saran untuk tahun depan</h3>
        <table class="list">
            @foreach ($closeout['recommendations'] as $item)
                <tr><td style="width: 30%;">{{ $item['division'] }}</td><td class="pre">{{ $item['text'] }}</td></tr>
            @endforeach
        </table>
    @endif

    <table class="signatures">
        <tr>
            @foreach (['chair' => 'Ketua', 'secretary' => 'Sekretaris', 'treasurer' => 'Bendahara'] as $kind => $title)
                <td>
                    <div>{{ $title }}</div>
                    <div class="space"></div>
                    <div>( {{ $signer($kind)['name'] ?? '....................' }} )</div>
                </td>
            @endforeach
        </tr>
    </table>

    <div class="footer">Dicetak dari {{ config('app.brand.name') }} - {{ config('app.brand.tagline') }}, {{ $printedAt }}.</div>
</body>
</html>
