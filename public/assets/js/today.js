"use strict";

/**
 * Hari Ini: Tandai Selesai langsung dari daftar tugas (form hasil yang sama dengan halaman
 * tugas), dan ajakan memasang aplikasi di HP. Di Android/Chrome tombol "Pasang di HP" muncul
 * bila browser mengizinkan; di iPhone muncul petunjuk lewat menu Bagikan di Safari.
 */
(function () {
    var page = document.querySelector('[data-today-page]');

    if (!page) {
        return;
    }

    page.querySelectorAll('[data-today-complete]').forEach(function (button) {
        button.addEventListener('click', function () {
            TaskComplete.open({ url: button.dataset.url, title: button.dataset.title, result: '' }, function () {
                window.location.reload();
            });
        });
    });

    var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

    if (isStandalone) {
        return;
    }

    var installBox = page.querySelector('[data-install-app]');
    var installEvent = null;

    window.addEventListener('beforeinstallprompt', function (promptEvent) {
        promptEvent.preventDefault();
        installEvent = promptEvent;
        installBox.classList.remove('d-none');
    });

    installBox.querySelector('[data-install-button]').addEventListener('click', function () {
        if (!installEvent) {
            return;
        }

        installEvent.prompt();
        installEvent.userChoice.finally(function () {
            installEvent = null;
            installBox.classList.add('d-none');
        });
    });

    var isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);

    if (isIos) {
        page.querySelector('[data-install-ios]').classList.remove('d-none');
    }
})();
