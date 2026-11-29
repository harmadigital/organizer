{{--
    Buku kas per halaman (FinanceReport::cashbook): dana masuk (debit) dan keluar (kredit) urut
    tanggal dengan saldo berjalan. Mulai halaman 2 ada baris "Saldo pindahan"; baris Jumlah dan
    Saldo akhir di bawah selalu untuk seluruh data. Dengan filter seksi, hanya dana keluar seksi
    itu yang tampil, dengan jumlah terpakai berjalan.
--}}
@php($entries = $cashbook['page'])
@php($running = $cashbook['opening'])
@if ($entries->isEmpty())
    <div class="ui-empty-state">
        <div class="fw-semibold text-gray-800 fs-5">{{ $filter === null ? 'Belum ada catatan dana masuk atau keluar' : 'Belum ada dana keluar untuk '.$filter['name'] }}</div>
        <div class="text-muted fs-7 mt-1">Pengurus Inti mencatat setiap dana masuk (misalnya kas gereja, persembahan, sponsor) dan dana keluar beserta notanya.</div>
    </div>
@else
    <div class="table-responsive">
        <table class="table ui-ledger align-middle mb-0" data-cashbook>
            <thead>
                <tr>
                    <th class="w-40px text-center">No</th>
                    <th class="min-w-100px">Tanggal</th>
                    <th class="min-w-250px">Uraian</th>
                    @if ($filter === null)
                        <th class="text-end min-w-120px">Debit<span class="ui-ledger-hint">Masuk (Rp)</span></th>
                    @endif
                    <th class="text-end min-w-120px">Kredit<span class="ui-ledger-hint">Keluar (Rp)</span></th>
                    <th class="text-end min-w-130px">{{ $filter === null ? 'Saldo' : 'Jumlah' }}<span class="ui-ledger-hint">{{ $filter === null ? '(Rp)' : 'terpakai (Rp)' }}</span></th>
                    <th class="min-w-90px">Bukti</th>
                    @if ($canManage)
                        <th class="w-80px"></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @if ($entries->currentPage() > 1)
                    <tr class="ui-ledger-carried">
                        <td></td>
                        <td colspan="{{ $filter === null ? 4 : 3 }}" class="fw-semibold">{{ $filter === null ? 'Saldo pindahan dari halaman sebelumnya' : 'Jumlah terpakai dari halaman sebelumnya' }}</td>
                        <td @class(['text-end ui-ledger-money fw-bold', 'text-danger' => $running < 0])>{{ $money($running) }}</td>
                        <td colspan="{{ $canManage ? 2 : 1 }}"></td>
                    </tr>
                @endif
                @foreach ($entries as $transaction)
                    @php($isIncome = $transaction->kind === \App\Enums\FinanceKind::Income)
                    @php($running += $filter === null ? ($isIncome ? $transaction->amount : -$transaction->amount) : $transaction->amount)
                    <tr data-transaction-row="{{ $transaction->id }}">
                        <td class="text-center text-muted">{{ $entries->firstItem() + $loop->index }}</td>
                        <td class="text-nowrap">{{ $transaction->occurred_on->locale('id')->translatedFormat('j M Y') }}</td>
                        <td>
                            <div class="fw-semibold text-gray-900">{{ $transaction->description }}</div>
                            <div class="text-muted fs-8">
                                @if ($isIncome)
                                    Dana masuk{{ $transaction->party ? ' · dari '.$transaction->party : '' }}
                                @elseif ($transaction->budgetItem)
                                    {{ $transaction->division?->name ?? \App\Services\FinanceReport::CORE_TEAM }} · {{ $transaction->budgetItem->title }}{{ $transaction->party ? ' · kepada '.$transaction->party : '' }}
                                @else
                                    <span class="text-warning fw-semibold">Di luar anggaran</span>{{ $transaction->division ? ' · '.$transaction->division->name : '' }}{{ $transaction->party ? ' · kepada '.$transaction->party : '' }}
                                @endif
                            </div>
                        </td>
                        @if ($filter === null)
                            <td class="text-end ui-ledger-money text-success">{{ $isIncome ? $money($transaction->amount) : '' }}</td>
                        @endif
                        <td class="text-end ui-ledger-money text-danger">{{ $isIncome ? '' : $money($transaction->amount) }}</td>
                        <td @class(['text-end ui-ledger-money fw-bold', 'text-danger' => $running < 0])>{{ $money($running) }}</td>
                        <td>
                            @forelse ($transaction->documents as $document)
                                <a href="{{ route('events.finance.transactions.receipt', [$event, $transaction, $document]) }}{{ $document->canPreview() ? '?preview=1' : '' }}" target="_blank" rel="noopener" class="d-block fs-7 text-truncate mw-125px" title="{{ $document->title }}">
                                    <i class="ki-duotone ki-paper-clip fs-6"></i> {{ $document->title }}
                                </a>
                            @empty
                                <span class="text-muted fs-7">-</span>
                            @endforelse
                        </td>
                        @if ($canManage)
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-icon btn-sm btn-light w-30px h-30px" title="Ubah" aria-label="Ubah {{ $transaction->description }}" data-transaction-edit
                                    data-show-url="{{ route('events.finance.transactions.show', [$event, $transaction]) }}"
                                    data-update-url="{{ route('events.finance.transactions.update', [$event, $transaction]) }}"><i class="ki-duotone ki-pencil fs-5"><span class="path1"></span><span class="path2"></span></i></button>
                                <button type="button" class="btn btn-icon btn-sm btn-light-danger w-30px h-30px" title="Hapus" aria-label="Hapus {{ $transaction->description }}" data-transaction-delete data-title="{{ $transaction->description }}"
                                    data-url="{{ route('events.finance.transactions.delete', [$event, $transaction]) }}"><i class="ki-duotone ki-trash fs-5"><span class="path1"></span><span class="path2"></span><span class="path3"></span><span class="path4"></span><span class="path5"></span></i></button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                @php($debit = $cashbook['debit'])
                @php($credit = $cashbook['credit'])
                <tr>
                    <td colspan="3">Jumlah seluruh data{{ $entries->hasPages() ? ' ('.$entries->total().' catatan)' : '' }}</td>
                    @if ($filter === null)
                        <td class="text-end ui-ledger-money text-success">{{ $money($debit) }}</td>
                    @endif
                    <td class="text-end ui-ledger-money text-danger">{{ $money($credit) }}</td>
                    <td class="text-end ui-ledger-money">{{ $money($filter === null ? $debit - $credit : $credit) }}</td>
                    <td colspan="{{ $canManage ? 2 : 1 }}"></td>
                </tr>
                @if ($filter === null)
                    <tr class="ui-ledger-balance">
                        <td colspan="5">Saldo akhir (dana masuk dikurangi dana keluar)</td>
                        <td @class(['text-end ui-ledger-money', 'text-danger' => $debit - $credit < 0])>{{ $rp($debit - $credit) }}</td>
                        <td colspan="{{ $canManage ? 2 : 1 }}"></td>
                    </tr>
                @endif
            </tfoot>
        </table>
    </div>
    @if ($entries->hasPages())
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-5" data-cashbook-pages>
            <span class="text-muted fs-7">Catatan {{ $entries->firstItem() }}–{{ $entries->lastItem() }} dari {{ $entries->total() }}</span>
            <nav class="ui-pages" aria-label="Halaman buku kas">
                @foreach ([
                    ['« Awal', 1, $entries->onFirstPage()],
                    ['‹ Sebelumnya', $entries->currentPage() - 1, $entries->onFirstPage()],
                ] as [$label, $target, $disabled])
                    <a @class(['btn btn-sm btn-light', 'disabled' => $disabled]) href="{{ $disabled ? '#' : $entries->url($target) }}" @if ($disabled) aria-disabled="true" tabindex="-1" @endif>{{ $label }}</a>
                @endforeach
                <span class="ui-pages-current">Halaman {{ $entries->currentPage() }} dari {{ $entries->lastPage() }}</span>
                @foreach ([
                    ['Berikutnya ›', $entries->currentPage() + 1, ! $entries->hasMorePages()],
                    ['Terbaru »', $entries->lastPage(), ! $entries->hasMorePages()],
                ] as [$label, $target, $disabled])
                    <a @class(['btn btn-sm btn-light', 'disabled' => $disabled]) href="{{ $disabled ? '#' : $entries->url($target) }}" @if ($disabled) aria-disabled="true" tabindex="-1" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        </div>
    @endif
@endif
