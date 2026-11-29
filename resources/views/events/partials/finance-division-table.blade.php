{{--
    Anggaran satu seksi: pos (1, 2, ...) dan rinciannya (1.1, 1.2, ...), anggaran dibanding
    yang sudah terpakai. Sisa minus ditulis dalam kurung dan merah: melebihi anggaran.
--}}
<section class="ui-budget-division" data-budget-division="{{ $divisionKey($division['id']) }}">
    <div class="ui-budget-division-head">
        <h4 class="ui-budget-division-title">{{ $division['name'] }}</h4>
        @if ($canManage)
            <button type="button" class="btn btn-sm btn-light-primary" data-budget-add data-division-id="{{ $division['id'] }}" data-division-name="{{ $division['name'] }}">
                <i class="ki-duotone ki-plus fs-4"></i> Pos anggaran
            </button>
        @endif
    </div>

    @if ($division['positions'] === [] && $division['unbudgeted'] === 0)
        <div class="text-muted fs-7 mt-2">Belum ada pos anggaran.</div>
    @else
        <div class="table-responsive mt-3">
            <table class="table ui-ledger align-middle mb-0">
                <thead>
                    <tr>
                        <th class="w-50px text-center">No</th>
                        <th class="min-w-250px">Uraian</th>
                        <th class="text-end min-w-120px">Anggaran<span class="ui-ledger-hint">(Rp)</span></th>
                        <th class="text-end min-w-120px">Terpakai<span class="ui-ledger-hint">(Rp)</span></th>
                        <th class="text-end min-w-120px">Sisa<span class="ui-ledger-hint">(Rp)</span></th>
                        @if ($canManage)
                            <th class="w-100px"></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($division['positions'] as $pos)
                        @php($number = $loop->iteration)
                        @foreach ([$pos, ...$pos['rincian']] as $line)
                            @php($item = $line['item'])
                            @php($isPos = $loop->first)
                            <tr @class(['ui-ledger-group' => $isPos && $pos['rincian'] !== []]) data-budget-row="{{ $item->id }}">
                                <td class="text-center {{ $isPos ? 'fw-bold' : 'text-muted' }}">{{ $isPos ? $number : $number.'.'.($loop->index) }}</td>
                                <td>
                                    <div @class(['fw-bold text-gray-900' => $isPos, 'text-gray-800 ps-5' => ! $isPos])>{{ $item->title }}</div>
                                    @if ($item->calculationLabel() || $item->notes)
                                        <div @class(['text-muted fs-8', 'ps-5' => ! $isPos])>{{ collect([$item->calculationLabel(), $item->notes])->filter()->implode(' · ') }}</div>
                                    @endif
                                    @if ($isPos && $pos['over_allocated'])
                                        <div class="text-danger fs-8 fw-semibold">Rincian {{ $money(collect($pos['rincian'])->sum('planned')) }} melebihi nilai pos {{ $money($item->amount) }}</div>
                                    @endif
                                </td>
                                <td @class(['text-end ui-ledger-money', 'fw-bold' => $isPos])>{{ $money($line['planned']) }}</td>
                                <td @class(['text-end ui-ledger-money', 'fw-bold' => $isPos])>{{ $line['spent'] > 0 ? $money($line['spent']) : '-' }}</td>
                                <td @class(['text-end ui-ledger-money', 'fw-bold' => $isPos, 'text-danger' => $line['remaining'] < 0])>
                                    {{ $money($line['remaining']) }}
                                    @if ($line['remaining'] < 0)
                                        <span class="d-block fs-8 fw-semibold">Melebihi anggaran</span>
                                    @endif
                                </td>
                                @if ($canManage)
                                    <td class="text-end text-nowrap">
                                        @if ($isPos)
                                            <button type="button" class="btn btn-icon btn-sm btn-light w-30px h-30px" title="Tambah rincian" aria-label="Tambah rincian {{ $item->title }}" data-budget-add-rincian data-parent-id="{{ $item->id }}" data-parent-title="{{ $item->title }}"><i class="ki-duotone ki-plus fs-5"></i></button>
                                        @endif
                                        <button type="button" class="btn btn-icon btn-sm btn-light w-30px h-30px" title="Ubah" aria-label="Ubah {{ $item->title }}" data-budget-edit
                                            data-show-url="{{ route('events.finance.budget.show', [$event, $item]) }}"
                                            data-update-url="{{ route('events.finance.budget.update', [$event, $item]) }}"><i class="ki-duotone ki-pencil fs-5"><span class="path1"></span><span class="path2"></span></i></button>
                                        <button type="button" class="btn btn-icon btn-sm btn-light-danger w-30px h-30px" title="Hapus" aria-label="Hapus {{ $item->title }}" data-budget-delete data-title="{{ $item->title }}"
                                            data-url="{{ route('events.finance.budget.delete', [$event, $item]) }}"><i class="ki-duotone ki-trash fs-5"><span class="path1"></span><span class="path2"></span><span class="path3"></span><span class="path4"></span><span class="path5"></span></i></button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($pos['unallocated'] > 0)
                            <tr>
                                <td></td>
                                <td><div class="text-muted ps-5 fst-italic">Belum dirinci</div></td>
                                <td class="text-end ui-ledger-money text-muted">{{ $money($pos['unallocated']) }}</td>
                                <td class="text-end ui-ledger-money text-muted">-</td>
                                <td class="text-end ui-ledger-money text-muted">-</td>
                                @if ($canManage)
                                    <td></td>
                                @endif
                            </tr>
                        @endif
                    @endforeach
                    @if ($division['unbudgeted'] > 0)
                        <tr>
                            <td class="text-center text-muted">-</td>
                            <td><span class="fw-semibold text-warning">Di luar anggaran</span><div class="text-muted fs-8">Dana keluar tanpa pos anggaran</div></td>
                            <td class="text-end ui-ledger-money text-muted">-</td>
                            <td class="text-end ui-ledger-money">{{ $money($division['unbudgeted']) }}</td>
                            <td class="text-end ui-ledger-money text-muted">-</td>
                            @if ($canManage)
                                <td></td>
                            @endif
                        </tr>
                    @endif
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2">Jumlah {{ $division['name'] }}</td>
                        <td class="text-end ui-ledger-money">{{ $money($division['planned']) }}</td>
                        <td class="text-end ui-ledger-money">{{ $money($division['spent']) }}</td>
                        <td @class(['text-end ui-ledger-money', 'text-danger' => $division['remaining'] < 0])>{{ $money($division['remaining']) }}</td>
                        @if ($canManage)
                            <td></td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</section>
