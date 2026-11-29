"use strict";

/**
 * Komentar tugas di aplikasi HP. Komentar terkirim langsung tampil tanpa memuat ulang, dan
 * komentar orang lain masuk sendiri selama halaman terbuka (diperiksa tiap 10 detik).
 * Kirim dan hapus memakai route komentar tugas dari web; daftar baru dibaca dari feed aplikasi.
 */
(function () {
    var section = document.querySelector('[data-comments]');

    if (!section) {
        return;
    }

    var list = section.querySelector('[data-comment-list]');
    var empty = section.querySelector('[data-comment-empty]');
    var count = section.querySelector('[data-comment-count]');
    var form = section.querySelector('[data-comment-form]');
    var template = document.querySelector('[data-comment-template]');
    var POLL_MS = 10000;
    var busy = false;

    var lastId = function () {
        var rows = list.querySelectorAll('[data-comment]');

        return rows.length ? Number(rows[rows.length - 1].dataset.comment) : 0;
    };

    var refreshCount = function () {
        var total = list.querySelectorAll('[data-comment]').length;
        count.textContent = String(total);
        empty.hidden = total > 0;
    };

    var render = function (comment) {
        if (list.querySelector('[data-comment="' + comment.id + '"]')) {
            return null;
        }

        var row = template.content.firstElementChild.cloneNode(true);
        row.dataset.comment = String(comment.id);
        row.classList.toggle('is-mine', comment.is_mine);
        row.querySelector('[data-comment-initial]').textContent = comment.initial;
        row.querySelector('[data-comment-author]').textContent = comment.author;
        row.querySelector('[data-comment-when]').textContent = comment.when;
        row.querySelector('[data-comment-body]').textContent = comment.body;

        var remove = row.querySelector('[data-comment-remove]');
        remove.dataset.commentRemove = comment.delete_url || '';
        remove.hidden = !comment.delete_url;

        list.appendChild(row);

        return row;
    };

    /**
     * Ambil komentar baru, dan buang yang sudah dihapus orang lain.
     */
    var sync = function () {
        if (busy) {
            return Promise.resolve();
        }

        busy = true;

        return OrganizerHttp.request({ url: section.dataset.feed + '?after=' + lastId(), method: 'GET' }).then(function (data) {
            var fresh = data.comments.map(render).filter(Boolean);
            var kept = data.ids.map(String);

            list.querySelectorAll('[data-comment]').forEach(function (row) {
                if (kept.indexOf(row.dataset.comment) === -1) {
                    row.remove();
                }
            });

            refreshCount();

            return fresh;
        }).catch(function () {
            return [];
        }).finally(function () {
            busy = false;
        });
    };

    if (form) {
        var textarea = form.querySelector('textarea');
        var send = form.querySelector('[type="submit"]');

        // Kotak tulis ikut memanjang sampai lima baris.
        textarea.addEventListener('input', function () {
            textarea.style.height = 'auto';
            textarea.style.height = Math.min(textarea.scrollHeight, 140) + 'px';
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var body = textarea.value.trim();

            if (body === '' || send.disabled) {
                textarea.focus();

                return;
            }

            send.disabled = true;
            OrganizerHttp.request({ url: form.action, method: 'POST', data: { body: body } }).then(function () {
                textarea.value = '';
                textarea.style.height = '';

                return sync();
            }).then(function (fresh) {
                var mine = fresh && fresh[fresh.length - 1];

                if (mine) {
                    mine.classList.add('is-new');
                    mine.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }, function (error) {
                OrganizerApp.toast(error.message, true);
            }).finally(function () {
                send.disabled = false;
            });
        });
    }

    list.addEventListener('click', function (event) {
        var remove = event.target.closest('[data-comment-remove]');

        if (!remove || !remove.dataset.commentRemove || !window.confirm('Hapus komentar ini?')) {
            return;
        }

        remove.disabled = true;
        OrganizerHttp.request({ url: remove.dataset.commentRemove, method: 'POST' }).then(function () {
            remove.closest('[data-comment]').remove();
            refreshCount();
        }, function (error) {
            remove.disabled = false;
            OrganizerApp.toast(error.message, true);
        });
    });

    // Komentar orang lain: periksa berkala selama halaman terlihat, dan saat kembali ke halaman.
    setInterval(function () {
        if (document.visibilityState === 'visible') {
            sync();
        }
    }, POLL_MS);

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            sync();
        }
    });

    if (window.location.hash === '#komentar') {
        section.scrollIntoView();
    }
})();
