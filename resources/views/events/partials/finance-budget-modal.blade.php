{{--
    Form pos anggaran / rincian. Nilai diisi langsung, atau dihitung dari jumlah × harga satuan.
    Pos yang sudah punya rincian bernilai jumlah rinciannya, jadi kolom nilainya disembunyikan.
--}}
<div class="modal fade" id="kt_modal_budget_item" tabindex="-1" aria-hidden="true" aria-labelledby="kt_modal_budget_item_title">
    <div class="modal-dialog modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div class="min-w-0">
                    <h3 class="modal-title" id="kt_modal_budget_item_title" data-budget-form-title>Tambah Pos Anggaran</h3>
                    <div class="text-muted fs-7 mt-1" data-budget-form-context></div>
                </div>
                <button type="button" class="btn btn-icon btn-sm btn-active-light-primary ms-2" data-bs-dismiss="modal" aria-label="Tutup"><i class="las la-times fs-2"></i></button>
            </div>
            <form class="form d-flex flex-column overflow-hidden" id="kt_form_budget_item" autocomplete="off" novalidate>
                <input type="hidden" name="parent_id">
                <div class="modal-body overflow-auto">
                    <div class="fv-row mb-6" data-budget-division-row>
                        <label class="fw-semibold fs-6 mb-2" for="budget_division">Seksi</label>
                        <select name="division_id" id="budget_division" class="form-select form-select-solid" data-control="select2" data-hide-search="true" data-dropdown-parent="#kt_modal_budget_item">
                            <option value="">{{ \App\Services\FinanceReport::CORE_TEAM }}</option>
                            @foreach ($report['divisions'] as $division)
                                @if ($division['id'] !== null)
                                    <option value="{{ $division['id'] }}">{{ $division['name'] }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="fv-row mb-6">
                        <label class="required fw-semibold fs-6 mb-2" for="budget_title" data-budget-title-label>Nama pos</label>
                        <input type="text" name="title" id="budget_title" class="form-control form-control-solid" maxlength="200" placeholder="Contoh: Konsumsi gladi bersih">
                    </div>
                    <div data-budget-amount-block>
                        <div class="row g-4 mb-2">
                            <div class="col-6 col-md-3 fv-row">
                                <label class="fw-semibold fs-6 mb-2" for="budget_quantity">Jumlah</label>
                                <input type="text" name="quantity" id="budget_quantity" class="form-control form-control-solid" inputmode="decimal" placeholder="50" data-budget-calc>
                            </div>
                            <div class="col-6 col-md-3 fv-row">
                                <label class="fw-semibold fs-6 mb-2" for="budget_unit">Satuan</label>
                                <input type="text" name="unit" id="budget_unit" class="form-control form-control-solid" maxlength="30" placeholder="porsi">
                            </div>
                            <div class="col-md-6 fv-row">
                                <label class="fw-semibold fs-6 mb-2" for="budget_unit_price">Harga satuan (Rp)</label>
                                <input type="text" name="unit_price" id="budget_unit_price" class="form-control form-control-solid" inputmode="numeric" placeholder="25.000" data-money-input data-budget-calc>
                            </div>
                        </div>
                        <div class="fs-7 text-muted mb-5">Isi jumlah dan harga satuan, atau langsung nilai anggarannya di bawah.</div>
                        <div class="fv-row mb-6">
                            <label class="fw-semibold fs-6 mb-2" for="budget_amount">Nilai anggaran (Rp)</label>
                            <input type="text" name="amount" id="budget_amount" class="form-control form-control-lg form-control-solid" inputmode="numeric" placeholder="1.250.000" data-money-input>
                        </div>
                    </div>
                    <div class="alert alert-light-primary d-none py-3 mb-6" data-budget-has-rincian>Nilai pos ini dihitung dari jumlah rinciannya.</div>
                    <div class="fv-row">
                        <label class="fw-semibold fs-6 mb-2" for="budget_notes">Catatan</label>
                        <textarea name="notes" id="budget_notes" class="form-control form-control-solid" rows="2" maxlength="2000" placeholder="Opsional, misalnya rencana vendor"></textarea>
                    </div>
                </div>
                <div class="modal-footer flex-center">
                    <button type="button" class="btn btn-light me-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" data-budget-submit>
                        <span class="indicator-label">Simpan</span>
                        <span class="indicator-progress">Menyimpan...<span class="spinner-border spinner-border-sm align-middle ms-2"></span></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
