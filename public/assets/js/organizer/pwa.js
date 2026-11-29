"use strict";

/**
 * PWA: mendaftarkan service worker (public/sw.js) agar Organizer bisa dipasang di layar utama
 * HP, dan membersihkan cache perangkat saat logout.
 *
 *   OrganizerPwa.logout(form);   // hapus cache, lalu kirim form logout
 */
var OrganizerPwa = (function () {
    var script = document.currentScript;

    if ('serviceWorker' in navigator && script && window.isSecureContext) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(script.dataset.swUrl, { scope: script.dataset.swScope }).catch(function () {
                // Tanpa service worker aplikasi tetap berjalan seperti biasa.
            });
        });
    }

    var logout = function (form) {
        var submit = function () {
            form.submit();
        };

        if (!('serviceWorker' in navigator) || !navigator.serviceWorker.controller) {
            submit();

            return;
        }

        navigator.serviceWorker.controller.postMessage({ type: 'logout' });

        if (window.caches) {
            window.caches.keys().then(function (keys) {
                return Promise.all(keys.map(function (key) {
                    return window.caches.delete(key);
                }));
            }).then(submit, submit);

            return;
        }

        submit();
    };

    return { logout: logout };
})();
