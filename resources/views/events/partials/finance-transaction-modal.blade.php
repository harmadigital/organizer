{{--
    Form pengeluaran / pemasukan. Pengeluaran memilih pos atau rincian anggaran; tanpa pos
    berarti di luar anggaran dan boleh memilih seksi. Nota atau bukti bisa lebih dari satu file.
--}}
<div class="modal fade" id="kt_modal_transaction" tabindex="-1" aria-hidden="true" aria-labelledby="kt_modal_transaction_title">
    <div class="modal-dialog modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="kt_modal_transaction_title" data-transaction-form-title>Catat Dana Keluar</h3>
                <button type="button" class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Tutup"><i class="las la-times fs-2"></i></button>
            </div>
            <form class="form d-flex flex-column overflow-hidden" id="kt_form_transaction" autocomplete="off" novalidate>
                <input type="hidden" name="kind" value="expense">
                <div class="modal-body overflow-auto">
                    <div class="row g-6 mb-6">
                        <div class="col-md-4 fv-row">
                            <label class="required fw-semibold fs-6 mb-2" for="transaction_date">Tanggal</label>
                            <input type="text" name="occurred_on" id="transaction_date" class="form-control form-control-solid" data-date-picker placeholder="Pilih tanggal">
                        </div>
                        <div class="col-md-8 fv-row">
                            <label class="required fw-semibold fs-6 mb-2" for="transaction_amount">Jumlah (Rp)</label>
                            <input type="text" name="amount" id="transaction_amount" class="form-control form-control-lg form-control-solid" inputmode="numeric" placeholder="750.000" data-money-input>
                        </div>
                    </div>
                    <div class="fv-row mb-6">
                        <label class="required fw-semibold fs-6 mb-2" for="transaction_description">Uraian</label>
                        <input type="text" name="description" id="transaction_description" class="form-control form-control-solid" maxlength="200" placeholder="Contoh: Nasi kotak gladi bersih 50 porsi">
                    </div>
                    <div class="fv-row mb-6" data-expense-only>
                        <label class="fw-semibold fs-6 mb-2" for="transaction_budget_item">Pos anggaran</label>
                        <select name="budget_item_id" id="transaction_budget_item" class="form-select form-select-solid" data-control="select2" data-placeholder="Di luar anggaran" data-allow-clear="true" data-dropdown-parent="#kt_modal_transaction">
                            <option value=""></option>
                            @foreach ($report['divisions'] as $division)
                                @if ($division['positions'] !== [])
                                    <optgroup label="{{ $division['name'] }}">
                                        @foreach ($division['positions'] as $pos)
                                            <option value="{{ $pos['item']->id }}">{{ $pos['item']->title }}</option>
                                            @foreach ($pos['rincian'] as $rincian)
                                                <option value="{{ $rincian['item']->id }}">{{ $pos['item']->title }} › {{ $rincian['item']->title }}</option>
                                            @endforeach
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                        <div class="fs-7 text-muted mt-2">Kosongkan bila dana keluar ini tidak ada di anggaran; nanti ditandai "Di luar anggaran".</div>
                    </div>
                    <div class="fv-row mb-6 d-none" data-unbudgeted-division>
                        <label class="fw-semibold fs-6 mb-2" for="transaction_division">Seksi</label>
                        <select name="division_id" id="transaction_division" class="form-select form-select-solid" data-control="select2" data-placeholder="Pengurus Inti / tidak ada seksi" data-allow-clear="true" data-hide-search="true" data-dropdown-parent="#kt_modal_transaction">
                            <option value=""></option>
                            @foreach ($report['divisions'] as $division)
                                @if ($division['id'] !== null)
                                    <option value="{{ $division['id'] }}">{{ $division['name'] }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="fv-row mb-6">
                        <label class="fw-semibold fs-6 mb-2" for="transaction_party" data-party-label>Dibayar ke</label>
                        <input type="text" name="party" id="transaction_party" class="form-control form-control-solid" maxlength="150" placeholder="Contoh: Katering Berkat">
                    </div>
                    <div class="fv-row mb-6">
                        <label class="fw-semibold fs-6 mb-2" for="transaction_files" data-files-label>Foto nota</label>
                        <input type="file" name="files[]" id="transaction_files" class="form-control form-control-solid" multiple
                            accept="{{ collect($allowedExtensions)->map(fn ($extension) => '.'.$extension)->implode(',') }}">
                        <div class="fs-7 text-muted mt-2">Foto (JPG/PNG/WEBP) atau PDF, boleh lebih dari satu, maksimal {{ $maxFiles }} file. {{ \App\Rules\UploadSize::hint() }}.</div>
                        <div class="mt-4 d-none" data-existing-receipts>
                            <div class="fw-semibold fs-7 text-gray-700 mb-2">Sudah terlampir (file baru akan ditambahkan)</div>
                            <ul class="list-unstyled mb-0 ui-receipt-list" data-existing-receipt-list></ul>
                        </div>
                    </div>
                    <div class="fv-row">
                        <label class="fw-semibold fs-6 mb-2" for="transaction_notes">Catatan</label>
                        <textarea name="notes" id="transaction_notes" class="form-control form-control-solid" rows="2" maxlength="2000"></textarea>
                    </div>
                </div>
                <div class="modal-footer flex-center">
                    <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" data-transaction-submit>
                        <span class="indicator-label">Simpan</span>
                        <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
