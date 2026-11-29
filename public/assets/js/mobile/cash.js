"use strict";

/**
 * Kas di aplikasi HP: satu form untuk dana masuk dan pengeluaran. Pengeluaran memilih seksi
 * dan pos anggarannya; dana masuk tidak memakai keduanya.
 */
(function () {
    var sheet = document.querySelector('[data-cash-sheet]');

    if (!sheet) {
        return;
    }

    var form = sheet.querySelector('form');
    var kindInput = form.querySelector('[data-cash-kind-input]');
    var division = form.querySelector('[data-cash-division]');
    var budget = form.querySelector('[data-cash-budget]');
    var description = form.querySelector('[name="description"]');

    var setKind = function (kind) {
        var isIncome = kind === 'income';
        kindInput.value = kind;

        sheet.querySelectorAll('.app-seg [data-cash-kind]').forEach(function (button) {
            var active = button.dataset.cashKind === kind;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });

        form.querySelector('[data-cash-expense-only]').hidden = isIncome;
        division.disabled = isIncome;
        budget.disabled = isIncome;
        form.querySelectorAll('[data-cash-label-expense]').forEach(function (label) {
            label.hidden = isIncome;
        });
        form.querySelectorAll('[data-cash-label-income]').forEach(function (label) {
            label.hidden = !isIncome;
        });
        description.placeholder = isIncome ? description.dataset.cashPlaceholderIncome : description.dataset.cashPlaceholderExpense;
        form.dataset.success = isIncome ? 'Dana masuk tercatat.' : 'Pengeluaran tercatat.';
    };

    // Pos anggaran hanya dari seksi yang dipilih ("" = Pengurus Inti).
    var filterBudget = function () {
        Array.prototype.forEach.call(budget.options, function (option) {
            if (option.value !== '') {
                option.hidden = option.dataset.division !== division.value;
                option.disabled = option.hidden;
            }
        });

        if (budget.selectedOptions[0] && budget.selectedOptions[0].disabled) {
            budget.value = '';
        }
    };

    sheet.addEventListener('click', function (event) {
        var button = event.target.closest('.app-seg [data-cash-kind]');

        if (button) {
            setKind(button.dataset.cashKind);
        }
    });

    sheet.addEventListener('app:sheet-open', function (event) {
        var trigger = event.detail.trigger;
        setKind(trigger && trigger.dataset.cashKind ? trigger.dataset.cashKind : kindInput.value);
    });

    division.addEventListener('change', filterBudget);
    filterBudget();
    setKind('expense');

    // Dari tombol + : langsung buka form yang dipilih.
    if (sheet.dataset.autoopen) {
        setKind(sheet.dataset.autoopen);
        OrganizerApp.open('cash', null);
    }
})();
