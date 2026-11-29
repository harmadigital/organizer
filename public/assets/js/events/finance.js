"use strict";

/**
 * Tab Keuangan: Buku Kas (dana masuk dan keluar dengan saldo) dan Anggaran per Seksi.
 *
 *   - Sub-tab diingat di alamat (#buku-kas, #anggaran), juga setelah halaman dimuat ulang.
 *   - Filter Bidang/Seksi memuat ulang halaman dengan ?seksi= (inti untuk Pengurus Inti).
 *   - Bendahara: tambah/ubah/hapus pos dan rincian; nilai bisa dihitung dari jumlah × harga.
 *   - Bendahara: catat/ubah/hapus pengeluaran dan pemasukan, dengan nota.
 *
 * Nilai dari server masuk ke form lewat .value saja. Setiap perubahan memuat ulang halaman.
 */
(function () {
    var page = document.querySelector('[data-finance-page]');

    if (!page) {
        return;
    }

    // Alamat lengkap, karena layout memakai <base href>.
    var rememberTab = function (name) {
        window.history.replaceState(null, '', window.location.pathname + window.location.search + '#' + name);
    };

    page.querySelectorAll('[data-finance-tabs] [data-tab]').forEach(function (button) {
        button.addEventListener('shown.bs.tab', function () {
            rememberTab(button.dataset.tab);
        });
    });

    if (window.location.hash) {
        var tabButton = page.querySelector('[data-finance-tabs] [data-tab="' + window.location.hash.slice(1) + '"]');

        if (tabButton) {
            bootstrap.Tab.getOrCreateInstance(tabButton).show();
        }
    }

    var reload = function () {
        window.location.reload();
    };

    var filter = page.querySelector('[data-finance-filter]');

    $(filter).on('change', function () {
        var query = filter.value ? '?seksi=' + encodeURIComponent(filter.value) : '';

        window.location.href = window.location.pathname + query + window.location.hash;
    });

    var digits = function (value) {
        return String(value || '').replace(/\D+/g, '');
    };

    var formatMoney = function (input) {
        var value = digits(input.value);

        input.value = value ? Number(value).toLocaleString('id-ID') : '';
    };

    document.querySelectorAll('[data-money-input]').forEach(function (input) {
        input.addEventListener('input', function () {
            formatMoney(input);
        });
    });

    var confirmDelete = function (button, title, text) {
        OrganizerHttp.confirm({ title: title, text: text, confirmText: 'Ya, hapus' }).then(function (confirmed) {
            if (!confirmed) {
                return null;
            }

            return OrganizerHttp.request({ url: button.dataset.url, method: 'POST' }).then(function () {
                return OrganizerHttp.showSuccess('Data dihapus.');
            }).then(reload).catch(OrganizerHttp.showError);
        });
    };

    var BudgetForm = (function () {
        var modalElement = document.getElementById('kt_modal_budget_item');

        if (!modalElement) {
            return null;
        }

        var form = modalElement.querySelector('form');
        var modal = new bootstrap.Modal(modalElement);
        var submitButton = form.querySelector('[data-budget-submit]');
        var submitUrl = null;
        var successMessage = null;

        /**
         * Jumlah × harga satuan mengisi nilai anggaran otomatis.
         */
        var recalculate = function () {
            var quantity = parseFloat(String(form.elements.quantity.value).replace(/\./g, '').replace(',', '.'));
            var price = Number(digits(form.elements.unit_price.value));

            if (quantity > 0 && price > 0) {
                form.elements.amount.value = Math.round(quantity * price).toLocaleString('id-ID');
            }
        };

        form.querySelectorAll('[data-budget-calc]').forEach(function (input) {
            input.addEventListener('input', recalculate);
        });

        var setMode = function (options) {
            var isRincian = options.isRincian === true;
            var context = '';

            if (options.parentTitle) {
                context = 'Rincian dari: ' + options.parentTitle;
            } else if (options.divisionName) {
                context = 'Seksi: ' + options.divisionName;
            }

            modalElement.querySelector('[data-budget-form-title]').textContent = options.title;
            modalElement.querySelector('[data-budget-form-context]').textContent = context;
            modalElement.querySelector('[data-budget-title-label]').textContent = isRincian ? 'Nama rincian' : 'Nama pos';
            form.querySelector('[data-budget-division-row]').classList.toggle('d-none', isRincian || !options.chooseDivision);
            // A pos keeps its own value as the ceiling; its rincian split it up.
            form.querySelector('[data-budget-amount-block]').classList.remove('d-none');
            var rincianNote = form.querySelector('[data-budget-has-rincian]');
            rincianNote.classList.toggle('d-none', !options.hasRincian);
            rincianNote.textContent = options.hasRincian
                ? 'Rincian pos ini berjumlah Rp' + Number(options.rincianTotal || 0).toLocaleString('id-ID') + '. Nilai pos adalah batasnya; sisanya tercatat sebagai belum dirinci. Kosongkan nilai bila pos mengikuti jumlah rinciannya.'
                : '';
        };

        var reset = function () {
            form.reset();
            OrganizerHttp.clearFieldErrors(form);
            form.elements.parent_id.value = '';
            $(form.elements.division_id).val('').trigger('change');
        };

        modalElement.addEventListener('shown.bs.modal', function () {
            form.elements.title.focus();
        });

        form.addEventListener('submit', function (submitEvent) {
            submitEvent.preventDefault();

            OrganizerHttp.submit(form, submitButton, { url: submitUrl }).then(function () {
                modal.hide();

                return OrganizerHttp.showSuccess(successMessage);
            }).then(reload).catch(function () {
                // Pesan sudah ditampilkan oleh OrganizerHttp.submit.
            });
        });

        return {
            openForPos: function (divisionId, divisionName) {
                reset();
                submitUrl = page.dataset.budgetInsertUrl;
                successMessage = 'Pos anggaran tersimpan.';
                $(form.elements.division_id).val(divisionId || '').trigger('change');
                setMode({ title: 'Tambah Pos Anggaran', divisionName: divisionName, chooseDivision: false });
                modal.show();
            },
            openForRincian: function (parentId, parentTitle) {
                reset();
                submitUrl = page.dataset.budgetInsertUrl;
                successMessage = 'Rincian tersimpan.';
                form.elements.parent_id.value = parentId;
                setMode({ title: 'Tambah Rincian', isRincian: true, parentTitle: parentTitle });
                modal.show();
            },
            openForEdit: function (showUrl, updateUrl) {
                OrganizerHttp.request({ url: showUrl }).then(function (item) {
                    reset();
                    submitUrl = updateUrl;
                    successMessage = 'Perubahan anggaran tersimpan.';
                    form.elements.title.value = item.title;
                    form.elements.quantity.value = item.quantity || '';
                    form.elements.unit.value = item.unit || '';
                    form.elements.unit_price.value = item.unit_price ? Number(item.unit_price).toLocaleString('id-ID') : '';
                    form.elements.amount.value = item.amount ? Number(item.amount).toLocaleString('id-ID') : '';
                    form.elements.notes.value = item.notes || '';
                    $(form.elements.division_id).val(item.division_id ? String(item.division_id) : '').trigger('change');
                    setMode({
                        title: item.parent_id ? 'Ubah Rincian' : 'Ubah Pos Anggaran',
                        isRincian: Boolean(item.parent_id),
                        chooseDivision: !item.parent_id,
                        hasRincian: item.has_rincian,
                        rincianTotal: item.rincian_total,
                    });
                    modal.show();
                }).catch(OrganizerHttp.showError);
            },
        };
    })();

    var TransactionForm = (function () {
        var modalElement = document.getElementById('kt_modal_transaction');

        if (!modalElement) {
            return null;
        }

        var form = modalElement.querySelector('form');
        var modal = new bootstrap.Modal(modalElement);
        var submitButton = form.querySelector('[data-transaction-submit]');
        var budgetItem = form.elements.budget_item_id;
        var submitUrl = null;
        var successMessage = null;

        var refreshDivision = function () {
            var isExpense = form.elements.kind.value === 'expense';

            form.querySelector('[data-unbudgeted-division]').classList.toggle('d-none', !isExpense || Boolean(budgetItem.value));
        };

        $(budgetItem).on('change', refreshDivision);

        var setKind = function (kind, title) {
            var isExpense = kind === 'expense';

            form.elements.kind.value = kind;
            modalElement.querySelector('[data-transaction-form-title]').textContent = title;
            form.querySelectorAll('[data-expense-only]').forEach(function (element) {
                element.classList.toggle('d-none', !isExpense);
            });
            form.querySelector('[data-party-label]').textContent = isExpense ? 'Dibayar ke' : 'Diterima dari';
            form.elements.party.placeholder = isExpense ? 'Contoh: Katering Berkat' : 'Contoh: Kas gereja, persembahan, sponsor';
            form.elements.description.placeholder = isExpense ? 'Contoh: Nasi kotak gladi bersih 50 porsi' : 'Contoh: Dana dari kas gereja tahap 1';
            form.querySelector('[data-files-label]').textContent = isExpense ? 'Foto nota' : 'Bukti (opsional)';
            refreshDivision();
        };

        var receiptsRemoved = false;

        /**
         * Nota yang sudah terlampir, masing-masing bisa dilihat atau dihapus sendiri.
         */
        var showReceipts = function (receipts) {
            var box = form.querySelector('[data-existing-receipts]');
            var list = form.querySelector('[data-existing-receipt-list]');

            list.replaceChildren();
            box.classList.toggle('d-none', receipts.length === 0);

            receipts.forEach(function (receipt) {
                var item = document.createElement('li');
                var view = document.createElement('a');
                var remove = document.createElement('button');

                item.className = 'd-flex align-items-center justify-content-between gap-3 py-2';
                view.href = receipt.url;
                view.target = '_blank';
                view.rel = 'noopener';
                view.className = 'text-truncate fs-7';
                view.textContent = receipt.title;
                remove.type = 'button';
                remove.className = 'btn btn-sm btn-light-danger py-1 px-3 flex-shrink-0';
                remove.textContent = 'Hapus';
                remove.setAttribute('aria-label', 'Hapus nota ' + receipt.title);
                remove.addEventListener('click', function () {
                    OrganizerHttp.confirm({ title: 'Hapus nota ini?', text: receipt.title, confirmText: 'Ya, hapus' }).then(function (confirmed) {
                        if (!confirmed) {
                            return null;
                        }

                        return OrganizerHttp.request({ url: receipt.delete_url, method: 'POST' }).then(function () {
                            receiptsRemoved = true;
                            item.remove();
                            box.classList.toggle('d-none', list.children.length === 0);
                        }).catch(OrganizerHttp.showError);
                    });
                });
                item.append(view, remove);
                list.appendChild(item);
            });
        };

        // Nota yang dihapus tanpa menyimpan form tetap tampil terbaru saat jendela ditutup.
        modalElement.addEventListener('hidden.bs.modal', function () {
            if (receiptsRemoved) {
                receiptsRemoved = false;
                rememberTab('buku-kas');
                reload();
            }
        });

        var reset = function () {
            form.reset();
            OrganizerHttp.clearFieldErrors(form);
            OrganizerDatePicker.clearAll(form);
            $(budgetItem).val(null).trigger('change');
            $(form.elements.division_id).val(null).trigger('change');
            showReceipts([]);
        };

        modalElement.addEventListener('shown.bs.modal', function () {
            form.elements.description.focus();
        });

        form.addEventListener('submit', function (submitEvent) {
            submitEvent.preventDefault();

            OrganizerHttp.submit(form, submitButton, { url: submitUrl }).then(function () {
                modal.hide();

                return OrganizerHttp.showSuccess(successMessage);
            }).then(function () {
                rememberTab('buku-kas');
                reload();
            }).catch(function () {
                // Pesan sudah ditampilkan oleh OrganizerHttp.submit.
            });
        });

        return {
            openForCreate: function (kind) {
                reset();
                submitUrl = page.dataset.transactionInsertUrl;
                successMessage = kind === 'expense' ? 'Dana keluar tercatat.' : 'Dana masuk tercatat.';
                setKind(kind, kind === 'expense' ? 'Catat Dana Keluar' : 'Catat Dana Masuk');
                OrganizerDatePicker.setValue(form.elements.occurred_on, page.dataset.today);
                modal.show();
            },
            openForEdit: function (showUrl, updateUrl) {
                OrganizerHttp.request({ url: showUrl }).then(function (transaction) {
                    reset();
                    submitUrl = updateUrl;
                    successMessage = 'Perubahan tersimpan.';
                    setKind(transaction.kind, transaction.kind === 'expense' ? 'Ubah Dana Keluar' : 'Ubah Dana Masuk');
                    OrganizerDatePicker.setValue(form.elements.occurred_on, transaction.occurred_on);
                    form.elements.amount.value = Number(transaction.amount).toLocaleString('id-ID');
                    form.elements.description.value = transaction.description;
                    form.elements.party.value = transaction.party || '';
                    form.elements.notes.value = transaction.notes || '';
                    $(budgetItem).val(transaction.budget_item_id ? String(transaction.budget_item_id) : null).trigger('change');
                    $(form.elements.division_id).val(transaction.division_id ? String(transaction.division_id) : null).trigger('change');

                    showReceipts(transaction.receipts);

                    modal.show();
                }).catch(OrganizerHttp.showError);
            },
        };
    })();

    if (BudgetForm) {
        page.querySelectorAll('[data-budget-add]').forEach(function (button) {
            button.addEventListener('click', function () {
                BudgetForm.openForPos(button.dataset.divisionId, button.dataset.divisionName);
            });
        });
        page.querySelectorAll('[data-budget-add-rincian]').forEach(function (button) {
            button.addEventListener('click', function () {
                BudgetForm.openForRincian(button.dataset.parentId, button.dataset.parentTitle);
            });
        });
        page.querySelectorAll('[data-budget-edit]').forEach(function (button) {
            button.addEventListener('click', function () {
                BudgetForm.openForEdit(button.dataset.showUrl, button.dataset.updateUrl);
            });
        });
        page.querySelectorAll('[data-budget-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                confirmDelete(button, 'Hapus "' + button.dataset.title + '"?', 'Pos beserta rinciannya akan dihapus dari anggaran.');
            });
        });
    }

    if (TransactionForm) {
        page.querySelectorAll('[data-transaction-add]').forEach(function (button) {
            button.addEventListener('click', function () {
                TransactionForm.openForCreate(button.dataset.transactionAdd);
            });
        });
        page.querySelectorAll('[data-transaction-edit]').forEach(function (button) {
            button.addEventListener('click', function () {
                TransactionForm.openForEdit(button.dataset.showUrl, button.dataset.updateUrl);
            });
        });
        page.querySelectorAll('[data-transaction-delete]').forEach(function (button) {
            button.addEventListener('click', function () {
                confirmDelete(button, 'Hapus "' + button.dataset.title + '"?', 'Catatan ini dan notanya akan dihapus.');
            });
        });
    }
})();
