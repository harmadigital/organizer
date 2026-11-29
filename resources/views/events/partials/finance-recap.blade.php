{{-- Rekap anggaran per seksi: satu baris per seksi, klik nama seksi untuk melihat rinciannya. --}}
<div class="mb-10" data-finance-recap>
    <h4 class="ui-budget-division-title mb-3">Rekap per Seksi</h4>
    <div class="table-responsive">
        <table class="table ui-ledger align-middle mb-0">
            <thead>
                <tr>
                    <th class="w-40px text-center">No</th>
                    <th class="min-w-200px">Bidang/Seksi</th>
                    <th class="text-end min-w-120px">Anggaran<span class="ui-ledger-hint">(Rp)</span></th>
                    <th class="text-end min-w-120px">Terpakai<span class="ui-ledger-hint">(Rp)</span></th>
                    <th class="text-end min-w-120px">Sisa<span class="ui-ledger-hint">(Rp)</span></th>
                    <th class="text-end min-w-70px">%</th>
                </tr>
            </thead>
            <tbody>
                @foreach (collect($report['divisions'])->filter(fn ($division) => $division['planned'] > 0 || $division['spent'] > 0)->values() as $division)
                    <tr>
                        <td class="text-center text-muted">{{ $loop->iteration }}</td>
                        <td><a href="{{ route('events.finance', [$event, 'seksi' => $divisionKey($division['id'])]) }}#anggaran" class="fw-semibold">{{ $division['name'] }}</a></td>
                        <td class="text-end ui-ledger-money">{{ $money($division['planned']) }}</td>
                        <td class="text-end ui-ledger-money">{{ $money($division['spent']) }}</td>
                        <td @class(['text-end ui-ledger-money', 'text-danger fw-bold' => $division['remaining'] < 0])>{{ $money($division['remaining']) }}</td>
                        <td @class(['text-end', 'text-danger fw-bold' => $division['spent'] > $division['planned']])>{{ $division['percent'] === null ? '-' : $division['percent'].'%' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">Jumlah</td>
                    <td class="text-end ui-ledger-money">{{ $money($totals['planned']) }}</td>
                    <td class="text-end ui-ledger-money">{{ $money($totals['spent']) }}</td>
                    <td @class(['text-end ui-ledger-money', 'text-danger' => $totals['planned'] - $totals['spent'] < 0])>{{ $money($totals['planned'] - $totals['spent']) }}</td>
                    <td class="text-end">{{ $totals['percent'] === null ? '-' : $totals['percent'].'%' }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
