@extends('layouts.main_layout', ['title' => 'Keuangan · '.$event->name, 'breadcrum' => ['Event', $event->code, 'Keuangan']])

{{--
    Keuangan dalam dua tab yang mudah dibaca orang awam:
    - Buku Kas: semua pemasukan (debit) dan pengeluaran (kredit) urut tanggal, dengan saldo berjalan.
    - Anggaran per Seksi: satu tabel per seksi, anggaran dibanding yang sudah terpakai.
    Filter Bidang/Seksi (?seksi=) menampilkan satu seksi saja di kedua tab.
--}}
@php($money = fn (int $amount): string => $amount < 0 ? '('.number_format(abs($amount), 0, ',', '.').')' : number_format($amount, 0, ',', '.'))
@php($rp = fn (int $amount): string => \App\Services\FinanceReport::rupiah($amount))
@php($totals = $report['totals'])
@php($divisionKey = fn (?int $id): string => $id === null ? 'inti' : (string) $id)
@php($inFilter = fn (?int $divisionId): bool => $filter === null || $filter['id'] === $divisionId)
@php($shownDivisions = collect($report['divisions'])->filter(fn ($division) => $inFilter($division['id']) && ($canManage || $filter !== null || $division['positions'] !== [] || $division['spent'] > 0))->values())

@section('content')
    <div class="ui-page" data-finance-page
        data-budget-insert-url="{{ route('events.finance.budget.insert', $event) }}"
        data-transaction-insert-url="{{ route('events.finance.transactions.insert', $event) }}"
        data-today="{{ $today }}">
        @include('events.partials.header')

        <div class="row g-5">
            @if ($filter === null)
                @php($tiles = [
                    ['Total anggaran', $rp($totals['planned']), $totals['planned'] > 0 ? 'Rencana seluruh seksi' : 'Belum ada pos anggaran', null],
                    ['Sudah terpakai', $rp($totals['spent']), $totals['percent'] === null ? 'Dari pengeluaran tercatat' : $totals['percent'].'% dari anggaran', $totals['percent'] !== null && $totals['percent'] > 100 ? 'danger' : null],
                    ['Total pemasukan', $rp($totals['income']), $totals['income_count'].' kali dana masuk', null],
                    ['Saldo kas', $rp($totals['balance']), 'Pemasukan dikurangi pengeluaran', $totals['balance'] < 0 ? 'danger' : 'success'],
                ])
            @else
                @php($tiles = [
                    ['Anggaran '.$filter['name'], $rp($filter['planned']), count($filter['positions']).' pos anggaran', null],
                    ['Sudah terpakai', $rp($filter['spent']), $filter['percent'] === null ? 'Dari pengeluaran tercatat' : $filter['percent'].'% dari anggaran', $filter['spent'] > $filter['planned'] ? 'danger' : null],
                    ['Sisa anggaran', $rp($filter['remaining']), $filter['remaining'] < 0 ? 'Melebihi anggaran' : 'Belum terpakai', $filter['remaining'] < 0 ? 'danger' : 'success'],
                    ['Di luar anggaran', $rp($filter['unbudgeted']), 'Dana keluar tanpa pos anggaran', $filter['unbudgeted'] > 0 ? 'warning' : null],
                ])
            @endif
            @foreach ($tiles as [$label, $value, $note, $tone])
                <div class="col-sm-6 col-xl-3">
                    <div class="ui-summary-tile">
                        <div class="ui-summary-tile-label">{{ $label }}</div>
                        <div @class(['ui-summary-tile-value fs-2', 'text-'.$tone => $tone])>{{ $value }}</div>
                        <div class="ui-summary-tile-note">{{ $note }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="card ui-panel">
            <div class="card-header">
                <div class="card-title flex-column align-items-start">
                    <h3 class="mb-1">Keuangan</h3>
                    <span class="ui-panel-description mt-0">{{ $canManage ? 'Anda menyusun anggaran dan mencatat dana masuk serta keluar.' : 'Disusun dan dicatat oleh Pengurus Inti (Ketua, Wakil, Sekretaris, Bendahara). Semua panitia dapat melihatnya.' }}</span>
                </div>
                <div class="card-toolbar gap-2">
                    <a href="{{ route('events.finance.export', array_filter([$event, 'seksi' => $filter === null ? null : $divisionKey($filter['id'])])) }}" class="btn btn-sm btn-light" data-finance-export>
                        <i class="ki-duotone ki-file-down fs-4"><span class="path1"></span><span class="path2"></span></i> Unduh Excel
                    </a>
                    @if ($canManage)
                        <button type="button" class="btn btn-sm btn-light-success" data-transaction-add="income"><i class="ki-duotone ki-plus fs-4"></i> Dana masuk</button>
                        <button type="button" class="btn btn-sm btn-light-danger" data-transaction-add="expense"><i class="ki-duotone ki-minus fs-4"></i> Dana keluar</button>
                    @endif
                </div>
            </div>
            <div class="card-body pt-4">
                <div class="ui-finance-toolbar">
                    <ul class="nav nav-line-tabs nav-line-tabs-2x border-0 fs-6 fw-semibold" role="tablist" data-finance-tabs>
                        @foreach ([['buku-kas', 'Buku Kas'], ['anggaran', 'Anggaran per Seksi']] as $index => [$key, $label])
                            <li class="nav-item" role="presentation">
                                <button type="button" @class(['nav-link text-active-primary pb-4', 'active' => $index === 0]) data-bs-toggle="tab" data-bs-target="#finance_tab_{{ $key }}"
                                    data-tab="{{ $key }}" role="tab" aria-controls="finance_tab_{{ $key }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}">{{ $label }}</button>
                            </li>
                        @endforeach
                    </ul>
                    <div class="ui-finance-filter">
                        <label class="fw-semibold fs-7 text-gray-700 text-nowrap" for="finance_filter">Bidang/Seksi</label>
                        <select id="finance_filter" class="form-select form-select-sm" data-control="select2" data-hide-search="true" data-placeholder="Semua seksi" data-allow-clear="true" data-finance-filter>
                            <option value=""></option>
                            @foreach ($report['divisions'] as $division)
                                <option value="{{ $divisionKey($division['id']) }}" @selected($filter !== null && $filter['id'] === $division['id'])>{{ $division['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="tab-content mt-6">
                    <div class="tab-pane fade show active" id="finance_tab_buku-kas" role="tabpanel">
                        @include('events.partials.finance-cashbook')
                    </div>
                    <div class="tab-pane fade" id="finance_tab_anggaran" role="tabpanel">
                        @if ($filter === null && collect($report['divisions'])->contains(fn ($division) => $division['planned'] > 0 || $division['spent'] > 0))
                            @include('events.partials.finance-recap')
                        @endif
                        @forelse ($shownDivisions as $division)
                            @include('events.partials.finance-division-table')
                        @empty
                            <div class="ui-empty-state">
                                <div class="fw-semibold text-gray-800 fs-5">Belum ada anggaran</div>
                                <div class="text-muted fs-7 mt-1">Pengurus Inti menyusun pos anggaran per seksi di sini.</div>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    @if ($canManage)
        @include('events.partials.finance-budget-modal')
        @include('events.partials.finance-transaction-modal')
    @endif
@endsection

@section('script')
    <script src="{{ asset('assets/js/events/finance.js') }}"></script>
@endsection
