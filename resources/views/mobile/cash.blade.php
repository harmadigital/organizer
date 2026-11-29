@extends('layouts.mobile')

@section('heading', 'Kas')
@section('back', route('app.home'))

@section('content')
    @php($rupiah = fn (int $amount): string => \App\Services\FinanceReport::rupiah($amount))

    <section class="app-hero app-hero-cash">
        <p class="app-hero-date">Saldo kas</p>
        <h2 class="app-hero-amount">{{ $rupiah($totals['balance']) }}</h2>
        <div class="app-hero-stats">
            <div><strong>{{ $rupiah($totals['income']) }}</strong><span>dana masuk</span></div>
            <div><strong>{{ $rupiah($totals['spent']) }}</strong><span>pengeluaran</span></div>
        </div>
        @if ($totals['planned'] > 0)
            <div class="app-meter is-light" role="img" aria-label="Anggaran terpakai {{ $totals['percent'] }} persen">
                <span style="width: {{ min(100, $totals['percent']) }}%"></span>
            </div>
            <p class="app-hero-foot">{{ $totals['percent'] }}% dari anggaran {{ $rupiah($totals['planned']) }} terpakai</p>
        @endif
    </section>

    @if ($form)
        <div class="app-split">
            <button type="button" class="app-big-btn is-in" data-sheet-open="cash" data-cash-kind="income">
                <x-mobile.icon name="in" /><span>Dana masuk</span>
            </button>
            <button type="button" class="app-big-btn is-out" data-sheet-open="cash" data-cash-kind="expense">
                <x-mobile.icon name="out" /><span>Pengeluaran</span>
            </button>
        </div>
    @endif

    @if ($divisions !== [])
        <nav class="app-filter" aria-label="Saring per seksi">
            <a href="{{ route('app.events.cash', $event) }}" @class(['is-active' => $filterKey === ''])>Semua</a>
            @foreach ($divisions as $division)
                <a href="{{ route('app.events.cash', [$event, 'seksi' => $division['key']]) }}" @class(['is-active' => $filterKey === $division['key']])>{{ $division['name'] }}</a>
            @endforeach
        </nav>
    @endif

    @if ($selected)
        {{-- One division: its budget per pos and rincian --}}
        <section class="app-section">
            <div class="app-card app-budget-summary">
                <h3>{{ $selected['name'] }}</h3>
                <div class="app-money is-flat">
                    <div><small>Anggaran</small><strong>{{ $rupiah($selected['planned']) }}</strong></div>
                    <div><small>Terpakai</small><strong>{{ $rupiah($selected['spent']) }}</strong></div>
                    <div><small>{{ $selected['remaining'] < 0 ? 'Lebih' : 'Sisa' }}</small><strong @class(['is-danger' => $selected['remaining'] < 0])>{{ $rupiah(abs($selected['remaining'])) }}</strong></div>
                </div>
                @if ($selected['planned'] > 0)
                    <div @class(['app-meter', 'is-danger' => $selected['status']['key'] === 'over'])><span style="width: {{ min(100, $selected['percent'] ?? 100) }}%"></span></div>
                @endif
            </div>
        </section>

        @if ($selected['lines'] !== [])
            <section class="app-section">
                <h3 class="app-section-title">Pos anggaran <span class="app-count">{{ count($selected['lines']) }}</span></h3>
                <div class="app-card app-list">
                    @foreach ($selected['lines'] as $line)
                        <div class="app-budget">
                            <div class="app-budget-head">
                                <strong>{{ $line['title'] }}</strong>
                                <span @class(['is-danger' => $line['is_over']])>{{ $rupiah($line['spent']) }} / {{ $rupiah($line['planned']) }}</span>
                            </div>
                            <div @class(['app-meter', 'is-danger' => $line['is_over']])><span style="width: {{ min(100, $line['percent'] ?? ($line['spent'] > 0 ? 100 : 0)) }}%"></span></div>
                            @foreach ($line['rincian'] as $rincian)
                                <div class="app-rincian">
                                    <span>{{ $rincian['title'] }}</span>
                                    <span @class(['is-danger' => $rincian['is_over']])>{{ $rupiah($rincian['spent']) }} / {{ $rupiah($rincian['planned']) }}</span>
                                </div>
                            @endforeach
                            @if ($line['unallocated'] > 0)
                                <div class="app-rincian is-unallocated">
                                    <span>Belum dirinci</span>
                                    <span>{{ $rupiah($line['unallocated']) }}</span>
                                </div>
                            @endif
                            @if ($line['over_allocated'])
                                <p class="app-muted-line is-danger">Jumlah rincian melebihi nilai pos.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($selected['unbudgeted'] > 0)
                    <p class="app-muted-line">Di luar anggaran: {{ $rupiah($selected['unbudgeted']) }}</p>
                @endif
            </section>
        @endif
    @elseif ($divisions !== [])
        {{-- Every division: what is left; tap one to see its pos and expenses --}}
        <section class="app-section">
            <h3 class="app-section-title">Sisa anggaran per seksi</h3>
            <div class="app-card app-list">
                @foreach ($divisions as $division)
                    <a href="{{ route('app.events.cash', [$event, 'seksi' => $division['key']]) }}" class="app-budget is-link">
                        <div class="app-budget-head">
                            <strong>{{ $division['name'] }}</strong>
                            <span @class(['is-danger' => $division['remaining'] < 0])>
                                {{ $division['remaining'] < 0 ? 'Lebih '.$rupiah(-$division['remaining']) : 'Sisa '.$rupiah($division['remaining']) }}
                            </span>
                        </div>
                        <div @class(['app-meter', 'is-danger' => $division['status']['key'] === 'over'])>
                            <span style="width: {{ min(100, $division['percent'] ?? 100) }}%"></span>
                        </div>
                        <small>{{ $rupiah($division['spent']) }} dari {{ $rupiah($division['planned']) }}</small>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Buku kas, newest first --}}
    <section class="app-section" id="buku-kas">
        <h3 class="app-section-title">{{ $selected ? 'Pengeluaran '.$selected['name'] : 'Buku kas' }}</h3>
        @if ($entryRows === [])
            <p class="app-muted-line">{{ $selected ? 'Belum ada pengeluaran di seksi ini.' : 'Belum ada dana masuk atau pengeluaran.' }}</p>
        @else
            <div class="app-card app-list">
                @foreach ($entryRows as $entry)
                    <div class="app-entry">
                        <span @class(['app-entry-icon', 'is-in' => $entry['is_income'], 'is-out' => ! $entry['is_income']])><x-mobile.icon :name="$entry['is_income'] ? 'in' : 'out'" /></span>
                        <span class="app-row-body">
                            <strong>{{ $entry['description'] }}</strong>
                            <small>{{ $entry['date_label'] }} · {{ $entry['where'] }}@if ($entry['receipts'] > 0) · <x-mobile.icon name="receipt" class="app-icon app-icon-xs" /> nota @endif</small>
                        </span>
                        <span @class(['app-entry-amount', 'is-in' => $entry['is_income']])>{{ $entry['is_income'] ? '+' : '−' }}{{ $entry['amount'] }}</span>
                    </div>
                @endforeach
            </div>
            @if ($entries->previousPageUrl() || $entries->hasMorePages())
                <div class="app-pager">
                    @if ($entries->previousPageUrl())
                        <a href="{{ $entries->previousPageUrl() }}#buku-kas" class="app-btn app-btn-soft app-btn-sm">Lebih baru</a>
                    @endif
                    @if ($entries->hasMorePages())
                        <a href="{{ $entries->nextPageUrl() }}#buku-kas" class="app-btn app-btn-soft app-btn-sm">Lebih lama</a>
                    @endif
                </div>
            @endif
        @endif
    </section>


    @if ($form)
        <section class="app-sheet" id="sheet-cash" role="dialog" aria-modal="true" aria-labelledby="sheet-cash-title" hidden data-cash-sheet data-autoopen="{{ $form['open'] === 'masuk' ? 'income' : ($form['open'] === 'keluar' ? 'expense' : '') }}">
            <div class="app-sheet-handle"></div>
            <div class="app-seg" role="tablist">
                <button type="button" data-cash-kind="expense" role="tab">Pengeluaran</button>
                <button type="button" data-cash-kind="income" role="tab">Dana masuk</button>
            </div>
            <h2 class="app-sheet-title visually-hidden" id="sheet-cash-title">Catat kas</h2>
            <form action="{{ $form['url'] }}" data-app-form data-success="Tersimpan di buku kas." data-then="{{ route('app.events.cash', $event) }}" novalidate>
                <input type="hidden" name="kind" value="expense" data-cash-kind-input />
                <label class="app-field app-field-amount">
                    <span>Jumlah</span>
                    <div class="app-amount"><b>Rp</b><input type="text" inputmode="numeric" autocomplete="off" data-money="amount" placeholder="0" /></div>
                    <input type="hidden" name="amount" />
                    <em data-error-for="amount"></em>
                </label>
                <label class="app-field">
                    <span data-cash-label-expense>Untuk apa?</span>
                    <span data-cash-label-income hidden>Dari mana?</span>
                    <input type="text" name="description" maxlength="200" required placeholder="Contoh: Cetak liturgi 300 lembar" data-cash-placeholder-expense="Contoh: Cetak liturgi 300 lembar" data-cash-placeholder-income="Contoh: Persembahan ibadah 1 Desember" />
                    <em data-error-for="description"></em>
                </label>
                <div data-cash-expense-only>
                    <label class="app-field">
                        <span>Seksi</span>
                        <select name="division_id" data-cash-division>
                            @foreach ($form['divisions'] as $id => $name)
                                <option value="{{ $id }}" @selected((string) $id === $form['division_default'])>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="app-field">
                        <span>Pos anggaran</span>
                        <select name="budget_item_id" data-cash-budget>
                            <option value="">Di luar anggaran</option>
                            @foreach ($form['budget_items'] as $item)
                                <option value="{{ $item['id'] }}" data-division="{{ $item['division_id'] }}">{{ $item['label'] }}</option>
                            @endforeach
                        </select>
                        <em data-error-for="budget_item_id"></em>
                    </label>
                </div>
                <label class="app-field">
                    <span data-cash-label-expense>Dibayar ke <small>(boleh kosong)</small></span>
                    <span data-cash-label-income hidden>Pemberi <small>(boleh kosong)</small></span>
                    <input type="text" name="party" maxlength="150" />
                </label>
                <label class="app-field">
                    <span>Tanggal</span>
                    <input type="date" name="occurred_on" value="{{ $form['today'] }}" max="{{ $form['today'] }}" required />
                    <em data-error-for="occurred_on"></em>
                </label>
                @include('mobile.partials.photo-picker', ['label' => 'Foto nota', 'documents' => true, 'documentAccept' => '.pdf'])
                <div class="app-thumbs" data-photo-preview></div>
                <em data-error-for="files"></em>
                <button type="submit" class="app-btn">Simpan</button>
            </form>
        </section>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/mobile/cash.js') }}"></script>
@endpush
