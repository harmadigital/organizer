"use strict";

/**
 * Tab Penutupan: tulis atau ubah laporan umum, laporan acara, dan laporan seksi, serta hapus
 * fotonya. Tombol [data-report-edit] menyebut modalnya (data-report-modal), alamat simpan
 * (data-url), judul, dan isian awal (data-values, JSON). Simpan lewat OrganizerHttp lalu muat ulang.
 */
(function () {
    var page = document.querySelector('[data-closeout-page]');

    if (!page) {
        return;
    }

    var active = null;

    var openForm = function (button) {
        var modalElement = document.getElementById(button.dataset.reportModal);
        var form = modalElement.querySelector('[data-report-form]');
        var values = JSON.parse(button.dataset.values || '{}');

        form.reset();
        OrganizerHttp.clearFieldErrors(form);
        modalElement.querySelector('[data-report-title]').textContent = button.dataset.title || '';
        Object.keys(values).forEach(function (name) {
            if (form.elements[name]) {
                form.elements[name].value = values[name] === null ? '' : values[name];
            }
        });

        active = { form: form, url: button.dataset.url, modal: bootstrap.Modal.getOrCreateInstance(modalElement) };
        active.modal.show();
    };

    page.addEventListener('click', function (event) {
        var edit = event.target.closest('[data-report-edit]');

        if (edit) {
            openForm(edit);

            return;
        }

        var remove = event.target.closest('[data-report-photo-delete]');

        if (remove) {
            OrganizerHttp.confirm({ title: 'Hapus foto ini?', text: 'Foto dihapus dari laporan.', confirmText: 'Ya, hapus' }).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                OrganizerHttp.request({ url: remove.dataset.reportPhotoDelete, method: 'POST' }).then(function () {
                    remove.closest('[data-report-photo]').remove();
                }).catch(OrganizerHttp.showError);
            });
        }
    });

    document.querySelectorAll('[data-report-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            if (!active || active.form !== form) {
                return;
            }

            OrganizerHttp.submit(form, form.querySelector('[data-report-submit]'), { url: active.url }).then(function () {
                active.modal.hide();
                OrganizerHttp.showSuccess('Laporan tersimpan.').then(function () {
                    window.location.reload();
                });
            }).catch(function () {});
        });
    });
})();
