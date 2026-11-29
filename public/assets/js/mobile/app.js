"use strict";

/**
 * Aplikasi HP Organizer: bottom sheet, form yang disimpan lewat OrganizerHttp, foto yang
 * dikecilkan sebelum diunggah, tandai tugas selesai, dan ajakan memasang aplikasi.
 *
 *   OrganizerApp.open('task');            // buka sheet #sheet-task
 *   OrganizerApp.toast('Tersimpan.');     // pesan singkat di bawah layar
 *   OrganizerApp.showErrors(form, errors) // pesan per field dari respons 422
 */
var OrganizerApp = (function () {
    var body = document.body;
    var backdrop = document.querySelector('[data-sheet-backdrop]');
    var toastBox = document.querySelector('[data-app-toast]');
    var current = null;
    var toastTimer = null;

    // Same as the server (PhotoCompressor): longest side 1920 px, quality 80%. Compressing on
    // the phone first also makes the upload itself small and quick.
    var MAX_PHOTO_SIDE = 1920;
    var PHOTO_QUALITY = 0.8;
    var COMPRESS_FROM_BYTES = 200 * 1024;

    // ---- Pesan singkat --------------------------------------------------------------
    var toast = function (message, isError) {
        if (!toastBox || !message) {
            return;
        }

        toastBox.textContent = message;
        toastBox.classList.toggle('is-error', isError === true);
        toastBox.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastBox.classList.remove('is-visible');
        }, isError ? 4500 : 2600);
    };

    // ---- Bottom sheet ---------------------------------------------------------------
    var hide = function (sheet) {
        sheet.classList.remove('is-open');
        sheet.style.bottom = '';
        sheet.style.maxHeight = '';
        setTimeout(function () {
            if (!sheet.classList.contains('is-open')) {
                sheet.hidden = true;
            }
        }, 260);
    };

    var open = function (name, trigger) {
        var sheet = document.getElementById('sheet-' + name);

        if (!sheet) {
            return;
        }

        if (current && current !== sheet) {
            hide(current);
        }

        sheet.hidden = false;
        backdrop.hidden = false;
        body.classList.add('has-sheet');
        sheet.scrollTop = 0;

        // Tombol kembali di Android menutup sheet, bukan meninggalkan halaman.
        if (!(history.state && history.state.appSheet)) {
            history.pushState({ appSheet: true }, '');
        }

        requestAnimationFrame(function () {
            sheet.classList.add('is-open');
            backdrop.classList.add('is-open');
        });

        current = sheet;
        fitSheet();
        sheet.dispatchEvent(new CustomEvent('app:sheet-open', { detail: { trigger: trigger || null } }));
    };

    /**
     * Keep the open sheet inside what is really visible: browser bars and the keyboard take
     * part of the screen, and a sheet sized to the full screen could not be scrolled to its end.
     */
    var fitSheet = function () {
        var viewport = window.visualViewport;

        if (!current || !viewport) {
            return;
        }

        var hiddenBelow = Math.max(0, window.innerHeight - (viewport.height + viewport.offsetTop));
        current.style.bottom = hiddenBelow + 'px';
        current.style.maxHeight = Math.max(240, viewport.height - 16) + 'px';
    };

    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', fitSheet);
        window.visualViewport.addEventListener('scroll', fitSheet);
    }

    var closeNow = function () {
        if (!current) {
            return;
        }

        hide(current);
        current = null;
        backdrop.classList.remove('is-open');
        body.classList.remove('has-sheet');
        setTimeout(function () {
            if (!current) {
                backdrop.hidden = true;
            }
        }, 260);
    };

    var close = function () {
        if (history.state && history.state.appSheet) {
            history.back();

            return;
        }

        closeNow();
    };

    window.addEventListener('popstate', closeNow);

    document.addEventListener('click', function (event) {
        var opener = event.target.closest('[data-sheet-open]');

        if (opener && !opener.disabled) {
            event.preventDefault();
            open(opener.dataset.sheetOpen, opener);

            return;
        }

        if (event.target.closest('[data-sheet-backdrop], [data-sheet-close]')) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && current) {
            close();
        }
    });

    // Geser pegangan sheet ke bawah untuk menutup.
    document.querySelectorAll('.app-sheet').forEach(function (sheet) {
        var startY = null;

        sheet.addEventListener('touchstart', function (event) {
            startY = sheet.scrollTop <= 0 ? event.touches[0].clientY : null;
        }, { passive: true });

        sheet.addEventListener('touchmove', function (event) {
            if (startY === null) {
                return;
            }

            var distance = event.touches[0].clientY - startY;
            sheet.style.transform = distance > 0 ? 'translateY(' + distance + 'px)' : '';
        }, { passive: true });

        sheet.addEventListener('touchend', function (event) {
            if (startY === null) {
                return;
            }

            var distance = event.changedTouches[0].clientY - startY;
            sheet.style.transform = '';
            startY = null;

            if (distance > 110) {
                close();
            }
        });
    });

    // ---- Pesan error per field ------------------------------------------------------
    var clearErrors = function (form) {
        form.querySelectorAll('[data-error-for]').forEach(function (slot) {
            slot.textContent = '';
        });
        form.querySelectorAll('.is-invalid').forEach(function (field) {
            field.classList.remove('is-invalid');
        });
    };

    /**
     * "files.0" dan "action_items.1.title" ditampilkan di slot "files" dan "action_items".
     * Return true bila ada pesan yang bisa ditempatkan di dekat field-nya.
     */
    var showErrors = function (form, errors) {
        var placed = false;

        Object.keys(errors || {}).forEach(function (key) {
            var base = key.split('.')[0];
            var slot = form.querySelector('[data-error-for="' + base + '"]');
            var field = form.querySelector('[name="' + base + '"], [name="' + base + '[]"]');

            if (slot && !slot.textContent) {
                slot.textContent = [].concat(errors[key])[0];
                placed = true;
            }

            if (field) {
                field.classList.add('is-invalid');
            }
        });

        return placed;
    };

    // ---- Foto: pratinjau dan dikecilkan sebelum dikirim --------------------------------
    var pickedFiles = function (form) {
        form._appFiles = form._appFiles || [];

        return form._appFiles;
    };

    var renderThumbs = function (form) {
        var box = form.querySelector('[data-photo-preview]');

        if (!box) {
            return;
        }

        box.textContent = '';
        pickedFiles(form).forEach(function (file, index) {
            var thumb = document.createElement('button');
            thumb.type = 'button';
            thumb.className = 'app-thumb';
            thumb.setAttribute('aria-label', 'Hapus ' + file.name);
            thumb.dataset.removeFile = String(index);

            if (/^image\//.test(file.type)) {
                var image = document.createElement('img');
                image.alt = '';
                image.src = URL.createObjectURL(file);
                thumb.appendChild(image);
            } else {
                var label = document.createElement('span');
                label.textContent = file.name;
                thumb.appendChild(label);
            }

            var remove = document.createElement('i');
            remove.className = 'app-thumb-remove';
            remove.setAttribute('aria-hidden', 'true');
            remove.textContent = '×';
            thumb.appendChild(remove);

            box.appendChild(thumb);
        });
    };

    document.addEventListener('change', function (event) {
        var input = event.target.closest('[data-photo-input]');

        if (!input) {
            return;
        }

        var form = input.form;
        Array.prototype.forEach.call(input.files, function (file) {
            pickedFiles(form).push(file);
        });
        input.value = '';
        renderThumbs(form);
    });

    document.addEventListener('click', function (event) {
        var thumb = event.target.closest('[data-remove-file]');

        if (thumb) {
            var form = thumb.closest('form');
            pickedFiles(form).splice(Number(thumb.dataset.removeFile), 1);
            renderThumbs(form);
        }
    });

    var shrink = function (file) {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < COMPRESS_FROM_BYTES || !window.createImageBitmap) {
            return Promise.resolve(file);
        }

        return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
            var scale = Math.min(1, MAX_PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
            var canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);

            return new Promise(function (resolve) {
                canvas.toBlob(function (blob) {
                    resolve(blob && blob.size < file.size
                        ? new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' })
                        : file);
                }, 'image/jpeg', PHOTO_QUALITY);
            });
        }).catch(function () {
            return file;
        });
    };

    var buildData = function (form) {
        var data = new FormData(form);
        data.delete('files[]');

        return Promise.all(pickedFiles(form).map(shrink)).then(function (files) {
            files.forEach(function (file) {
                data.append('files[]', file, file.name);
            });

            return data;
        });
    };

    // ---- Pilih sumber foto: Kamera, Galeri, atau Dokumen -------------------------------
    var chooser = document.querySelector('[data-chooser]');
    var activePicker = null;

    var closeChooser = function () {
        chooser.classList.remove('is-open');
        setTimeout(function () {
            if (!chooser.classList.contains('is-open')) {
                chooser.hidden = true;
            }
        }, 220);
    };

    if (chooser) {
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-picker-open]');

            if (opener) {
                activePicker = opener.closest('[data-picker]');
                chooser.querySelector('[data-chooser-pick="file"]').hidden = !opener.hasAttribute('data-picker-documents');
                chooser.querySelector('#chooser-title').textContent = opener.hasAttribute('data-picker-documents') ? 'Tambah foto atau dokumen' : 'Tambah foto';
                chooser.hidden = false;
                requestAnimationFrame(function () {
                    chooser.classList.add('is-open');
                });

                return;
            }

            var pick = event.target.closest('[data-chooser-pick]');

            if (pick && activePicker) {
                var input = activePicker.querySelector('[data-picker-source="' + pick.dataset.chooserPick + '"]');
                closeChooser();

                // Harus langsung di dalam ketukan, kalau tidak browser HP menolak membuka kamera/galeri.
                if (input) {
                    input.click();
                }

                return;
            }

            if (event.target.closest('[data-chooser-close]')) {
                closeChooser();
            }
        });
    }

    // ---- Form yang disimpan tanpa pindah halaman -----------------------------------------
    var setBusy = function (button, isBusy) {
        if (button) {
            button.disabled = isBusy;
            button.classList.toggle('is-busy', isBusy);
        }
    };

    /**
     * Kirim lewat OrganizerHttp; error 422 ditampilkan di bawah field, lainnya sebagai toast.
     */
    var send = function (form, options) {
        var button = form.querySelector('[type="submit"]');
        clearErrors(form);
        setBusy(button, true);

        return Promise.resolve(options.data || buildData(form)).then(function (data) {
            return OrganizerHttp.request({ url: options.url || form.action, method: 'POST', data: data });
        }).then(function (result) {
            toast(form.dataset.success || 'Tersimpan.');

            return result;
        }, function (error) {
            var placed = showErrors(form, error.errors);
            toast(placed ? 'Periksa kembali isian yang ditandai.' : error.message, true);
            setBusy(button, false);

            throw error;
        });
    };

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-app-form]');

        if (!form) {
            return;
        }

        event.preventDefault();
        send(form, {}).then(function (result) {
            var saved = new CustomEvent('app:saved', { detail: result, cancelable: true, bubbles: true });

            if (form.dispatchEvent(saved)) {
                setTimeout(function () {
                    if (form.dataset.then) {
                        window.location.href = form.dataset.then;
                    } else {
                        window.location.reload();
                    }
                }, 700);
            }
        }).catch(function () {});
    });

    // Rupiah: ditulis dengan titik ribuan, dikirim sebagai angka utuh.
    document.addEventListener('input', function (event) {
        var money = event.target.closest('[data-money]');

        if (!money) {
            return;
        }

        var digits = money.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 13);
        money.value = digits === '' ? '' : Number(digits).toLocaleString('id-ID');
        money.form.querySelector('[name="' + money.dataset.money + '"]').value = digits;
    });

    // ---- Tandai selesai -------------------------------------------------------------
    var completeForm = document.querySelector('[data-complete-form]');
    var completeTrigger = null;

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-complete-url]');

        if (!button || !completeForm) {
            return;
        }

        completeTrigger = button;
        completeForm.reset();
        completeForm._appFiles = [];
        renderThumbs(completeForm);
        clearErrors(completeForm);
        completeForm.action = button.dataset.completeUrl;
        document.querySelector('[data-complete-title]').textContent = button.dataset.completeTitle || '';
        open('complete', button);
    });

    if (completeForm) {
        completeForm.addEventListener('app:saved', function (event) {
            var row = completeTrigger && completeTrigger.closest('[data-app-task]');

            if (completeTrigger && completeTrigger.dataset.completeThen) {
                event.preventDefault();
                setTimeout(function () {
                    window.location.href = completeTrigger.dataset.completeThen;
                }, 700);

                return;
            }

            if (row) {
                event.preventDefault();
                close();
                setBusy(completeForm.querySelector('[type="submit"]'), false);
                row.classList.add('is-leaving');
                setTimeout(function () {
                    row.remove();
                }, 260);
            }
        });
    }

    // ---- Foto dokumentasi: seksi mengikuti tombol yang membukanya -------------------------
    var photoSheet = document.getElementById('sheet-photo');

    if (photoSheet) {
        photoSheet.addEventListener('app:sheet-open', function (event) {
            var trigger = event.detail.trigger;
            var select = photoSheet.querySelector('[data-photo-division]');

            if (trigger && trigger.dataset.photoDivisionId && select) {
                select.value = trigger.dataset.photoDivisionId;
            }
        });
    }

    // ---- Tandai semua notifikasi dibaca ----------------------------------------------------
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-read-all]');

        if (!button) {
            return;
        }

        setBusy(button, true);
        OrganizerHttp.request({ url: button.dataset.readAll, method: 'POST' }).then(function () {
            window.location.reload();
        }, function (error) {
            setBusy(button, false);
            toast(error.message, true);
        });
    });

    // ---- Saat mengetik: menu bawah disembunyikan dan isian dijaga tetap terlihat --------
    // Keyboard HP mendorong menu bawah ke atas sehingga menutupi isian (mis. kotak komentar).
    var isTypingField = function (element) {
        return element && element.matches && element.matches('textarea, select, input:not([type="checkbox"]):not([type="radio"]):not([type="file"]):not([type="hidden"])');
    };
    var typingTimer = null;

    var keepInView = function (field) {
        setTimeout(function () {
            if (document.activeElement === field) {
                field.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }, 300);
    };

    document.addEventListener('focusin', function (event) {
        if (isTypingField(event.target)) {
            clearTimeout(typingTimer);
            body.classList.add('is-typing');
            keepInView(event.target);
        }
    });

    document.addEventListener('focusout', function (event) {
        if (isTypingField(event.target)) {
            // Pindah ke isian berikutnya tidak perlu memunculkan menu sesaat.
            typingTimer = setTimeout(function () {
                if (!isTypingField(document.activeElement)) {
                    body.classList.remove('is-typing');
                }
            }, 150);
        }
    });

    // Keyboard terbuka atau tertutup mengubah tinggi layar: jaga isian yang aktif tetap terlihat.
    if (window.visualViewport) {
        window.visualViewport.addEventListener('resize', function () {
            if (isTypingField(document.activeElement)) {
                keepInView(document.activeElement);
            }
        });
    }

    // ---- Tugas tim: saring per seksi -----------------------------------------------------
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-team-filter] [data-filter]');

        if (!button) {
            return;
        }

        button.parentNode.querySelectorAll('[data-filter]').forEach(function (other) {
            other.classList.toggle('is-active', other === button);
        });
        document.querySelectorAll('[data-team-list] [data-app-task]').forEach(function (row) {
            row.hidden = button.dataset.filter !== '' && row.dataset.division !== button.dataset.filter;
        });
    });

    // ---- Hapus sesuatu setelah konfirmasi (mis. foto laporan seksi) ---------------------
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-remove-url]');

        if (!button || (button.dataset.removeConfirm && !window.confirm(button.dataset.removeConfirm))) {
            return;
        }

        button.disabled = true;
        OrganizerHttp.request({ url: button.dataset.removeUrl, method: 'POST' }).then(function () {
            var item = button.closest('[data-report-photo]') || button.parentNode;
            item.remove();
            toast('Dihapus.');
        }, function (error) {
            button.disabled = false;
            toast(error.message, true);
        });
    });

    // ---- Undangan panitia: terima atau tolak -------------------------------------------
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-respond]');

        if (!button || (button.dataset.respondConfirm && !window.confirm(button.dataset.respondConfirm))) {
            return;
        }

        var buttons = button.closest('[data-invitation]').querySelectorAll('[data-respond]');
        buttons.forEach(function (other) {
            other.disabled = true;
        });
        button.classList.add('is-busy');

        OrganizerHttp.request({ url: button.dataset.respond, method: 'POST' }).then(function () {
            toast(button.dataset.respondMessage);
            setTimeout(function () {
                window.location.reload();
            }, 700);
        }, function (error) {
            buttons.forEach(function (other) {
                other.disabled = false;
            });
            button.classList.remove('is-busy');
            toast(error.message, true);
        });
    });

    // ---- Keluar: bersihkan cache perangkat dulu -----------------------------------------
    document.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-app-logout]');

        if (form && window.OrganizerPwa) {
            event.preventDefault();
            OrganizerPwa.logout(form);
        }
    });

    // ---- Pasang di layar utama ---------------------------------------------------------
    // Android (Chrome): tombol Pasang memunculkan dialog pemasangan, lalu bilah progres sampai
    // aplikasinya terpasang. iPhone: Safari tidak punya tombol pasang, jadi tampil panduannya.
    // Di Akun ada kartu status: sedang dibuka sebagai aplikasi, belum terpasang, sudah terpasang
    // (Chrome Android bisa memeriksanya), atau belum bisa dipastikan, dengan Pasang ulang.
    (function () {
        var banner = document.querySelector('[data-install-banner]');
        var card = document.querySelector('[data-install-card]');
        var userAgent = navigator.userAgent;
        var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        var isIos = /iPhone|iPad|iPod/i.test(userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isAndroid = /Android/i.test(userAgent);
        var DISMISS_KEY = 'organizer.install.dismissed-at';
        var DISMISS_DAYS = 7;
        var deferred = null;
        var installing = false;
        var ticker = null;
        var safetyTimer = null;
        var settled = false;

        var part = function (root, selector) {
            return root ? root.querySelector(selector) : null;
        };
        var installButton = part(banner, '[data-install-button]');
        var guideButton = part(banner, '[data-install-guide]');
        var dismissButton = part(banner, '[data-install-dismiss]');

        // Banner yang ditutup muncul lagi setelah seminggu, supaya tidak hilang selamanya.
        var dismissed = (function () {
            try {
                var at = Number(window.localStorage.getItem(DISMISS_KEY) || 0);

                return at > 0 && Date.now() - at < DISMISS_DAYS * 86400000;
            } catch (error) {
                return false;
            }
        })();

        var guideSheet = isIos ? 'install-ios' : 'install-android';
        var reinstallSheet = isIos ? 'reinstall-ios' : 'reinstall-android';

        // ---- Kartu status di Akun --------------------------------------------------------
        var setStatus = function (state) {
            if (!card) {
                return;
            }

            var states = {
                app: ['is-success', 'Terpasang', 'Anda sedang membuka Organizer sebagai aplikasi. Kalau ikonnya tidak terlihat di layar utama, lihat Pasang ulang.', ['reinstall']],
                installed: ['is-success', 'Sudah terpasang', 'Organizer sudah terpasang di HP ini, tetapi halaman ini dibuka dari browser. Cari ikon Organizer di layar utama atau di daftar semua aplikasi. Kalau tidak ada, pasang ulang.', ['reinstall']],
                ready: ['is-warning', 'Belum terpasang', 'Pasang Organizer supaya bisa dibuka langsung dari layar utama, seperti aplikasi.', ['install']],
                installing: ['is-info', 'Memasang…', 'Ikuti petunjuk dari browser. Ikon Organizer akan muncul di layar utama.', []],
                unknown: ['', 'Belum bisa dipastikan', isIos
                    ? 'Di iPhone, Safari tidak bisa memeriksa apakah Organizer sudah terpasang. Kalau ikonnya tidak ada di layar utama, pasang dengan panduan di bawah. Pernah dipasang tapi ikonnya hilang? Pasang ulang.'
                    : 'Browser ini tidak memberi tahu status pemasangan. Kalau ikon Organizer tidak ada di HP, pasang lewat panduan. Pernah dipasang tapi ikonnya hilang? Pasang ulang.', ['guide', 'reinstall']],
                insecure: ['is-danger', 'Tidak bisa dipasang', 'Pemasangan aplikasi butuh alamat https. Buka Organizer lewat alamat resminya.', []],
                desktop: ['', 'Hanya untuk HP', 'Pemasangan aplikasi tersedia saat Organizer dibuka dari HP.', []],
            };
            var config = states[state];
            var chip = card.querySelector('[data-install-chip]');

            chip.className = 'app-chip ' + config[0];
            chip.textContent = config[1];
            card.querySelector('[data-install-detail]').textContent = config[2];
            card.querySelector('[data-install-now]').hidden = config[3].indexOf('install') === -1;
            card.querySelector('[data-install-how]').hidden = config[3].indexOf('guide') === -1;
            card.querySelector('[data-install-how]').dataset.sheetOpen = guideSheet;
            card.querySelector('[data-install-reinstall]').hidden = config[3].indexOf('reinstall') === -1;
            card.querySelector('[data-install-reinstall]').dataset.sheetOpen = reinstallSheet;
        };

        var showBanner = function (withInstallButton) {
            if (!banner || dismissed) {
                return;
            }

            banner.hidden = false;

            if (installButton) {
                installButton.hidden = !withInstallButton;
            }

            if (guideButton) {
                guideButton.hidden = withInstallButton;
                guideButton.dataset.sheetOpen = guideSheet;
            }
        };

        if (isStandalone) {
            setStatus('app');

            return;
        }

        if (!window.isSecureContext) {
            setStatus('insecure');

            return;
        }

        if (!isIos && !isAndroid) {
            setStatus('desktop');

            return;
        }

        // Panduan iPhone menyesuaikan Safari, Chrome, atau aplikasi lain (Instagram, dll.).
        if (isIos) {
            var guide = document.getElementById('sheet-install-ios');
            var otherBrowser = /CriOS|FxiOS|EdgiOS/i.test(userAgent);

            if (guide) {
                guide.querySelector('[data-guide-inapp]').hidden = !/FBAN|FBAV|Instagram|Line\/|MicroMessenger|Twitter/i.test(userAgent);
                guide.querySelector('[data-guide-chrome]').hidden = !otherBrowser;
                guide.querySelector('[data-guide-safari]').hidden = otherBrowser;
            }

            setStatus('unknown');
            showBanner(false);
            settled = true;
        }

        // Chrome Android: apakah Organizer sudah terpasang (manifest: related_applications).
        if (isAndroid && navigator.getInstalledRelatedApps) {
            navigator.getInstalledRelatedApps().then(function (apps) {
                if (apps.length > 0 && !deferred && !installing) {
                    settled = true;
                    setStatus('installed');
                }
            }).catch(function () {});
        }

        // Tanpa dialog pemasangan dan tanpa info terpasang: tampilkan panduan.
        var noPromptTimer = isAndroid ? setTimeout(function () {
            if (!deferred && !installing && !settled) {
                settled = true;
                setStatus('unknown');
                showBanner(false);
            }
        }, 3500) : null;

        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            deferred = event;
            settled = true;
            clearTimeout(noPromptTimer);
            setStatus('ready');
            showBanner(true);
        });

        var setProgress = function (percent, text) {
            if (!banner) {
                return;
            }

            part(banner, '[data-install-progress]').hidden = false;
            part(banner, '[data-install-bar]').style.width = percent + '%';
            part(banner, '[data-install-status]').textContent = text;
        };

        var finish = function () {
            clearInterval(ticker);
            clearTimeout(safetyTimer);
            installing = false;
            setStatus('installed');

            if (!banner) {
                toast('Organizer terpasang di layar utama.');

                return;
            }

            banner.hidden = false;
            banner.classList.add('is-done');
            part(banner, '[data-install-heading]').textContent = 'Organizer sudah terpasang';
            part(banner, '[data-install-hint]').hidden = true;
            setProgress(100, 'Buka Organizer dari ikon di layar utama HP Anda.');

            if (dismissButton) {
                dismissButton.hidden = false;
            }
        };

        // Browser tidak memberi tahu persentase pemasangan; bilah bergerak sampai event
        // "appinstalled" datang, lalu penuh.
        var startProgress = function () {
            var percent = 6;
            installing = true;
            setStatus('installing');

            if (!banner) {
                toast('Memasang Organizer…');
                safetyTimer = setTimeout(finish, 20000);

                return;
            }

            banner.hidden = false;
            installButton.hidden = true;
            dismissButton.hidden = true;
            part(banner, '[data-install-heading]').textContent = 'Memasang Organizer…';
            part(banner, '[data-install-hint]').hidden = true;
            setProgress(percent, 'Memasang… jangan tutup halaman ini.');

            ticker = setInterval(function () {
                percent = Math.min(94, percent + Math.max(1, (94 - percent) * 0.12));
                setProgress(Math.round(percent), 'Memasang… ' + Math.round(percent) + '%');
            }, 350);

            safetyTimer = setTimeout(finish, 20000);
        };

        var install = function () {
            if (!deferred || installing) {
                return;
            }

            var request = deferred;
            deferred = null;
            request.prompt();
            request.userChoice.then(function (choice) {
                if (choice.outcome === 'accepted') {
                    startProgress();

                    return;
                }

                if (installButton) {
                    installButton.hidden = true;
                }

                setStatus('unknown');
                toast('Pemasangan dibatalkan. Bisa dipasang lagi dari menu Akun.');
            });
        };

        if (installButton) {
            installButton.addEventListener('click', install);
        }

        if (card) {
            card.querySelector('[data-install-now]').addEventListener('click', install);
        }

        window.addEventListener('appinstalled', finish);

        if (dismissButton) {
            dismissButton.addEventListener('click', function () {
                banner.hidden = true;

                try {
                    window.localStorage.setItem(DISMISS_KEY, String(Date.now()));
                } catch (error) {
                    // Tanpa penyimpanan, banner muncul lagi di kunjungan berikutnya.
                }
            });
        }
    })();

    return { open: open, close: close, toast: toast, showErrors: showErrors, clearErrors: clearErrors, send: send };
})();
