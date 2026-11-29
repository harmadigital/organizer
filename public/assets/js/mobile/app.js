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

    var MAX_PHOTO_SIDE = 1600;
    var COMPRESS_FROM_BYTES = 400 * 1024;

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
        sheet.dispatchEvent(new CustomEvent('app:sheet-open', { detail: { trigger: trigger || null } }));
    };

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
                }, 'image/jpeg', 0.82);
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
    (function () {
        var banner = document.querySelector('[data-install-banner]');
        var installRow = document.querySelector('[data-install-row]');
        var userAgent = navigator.userAgent;
        var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
        var isIos = /iPhone|iPad|iPod/i.test(userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isAndroid = /Android/i.test(userAgent);
        var deferred = null;
        var dismissed = false;
        var installing = false;
        var ticker = null;
        var safetyTimer = null;

        if (isStandalone || (!banner && !installRow)) {
            return;
        }

        var part = function (selector) {
            return banner ? banner.querySelector(selector) : null;
        };
        var installButton = part('[data-install-button]');
        var guideButton = part('[data-install-guide]');
        var dismissButton = part('[data-install-dismiss]');

        try {
            dismissed = window.localStorage.getItem('organizer.install.dismissed') === '1';
        } catch (error) {
            dismissed = false;
        }

        var reveal = function () {
            if (banner && !dismissed) {
                banner.hidden = false;
            }

            if (installRow) {
                installRow.hidden = false;
            }
        };

        var offerGuide = function (sheetName) {
            [guideButton, installRow].forEach(function (element) {
                if (element) {
                    element.dataset.sheetOpen = sheetName;
                }
            });

            if (guideButton) {
                guideButton.hidden = false;
            }

            if (installButton) {
                installButton.hidden = true;
            }

            reveal();
        };

        if (isIos) {
            var guide = document.getElementById('sheet-install-ios');
            var otherBrowser = /CriOS|FxiOS|EdgiOS/i.test(userAgent);

            if (guide) {
                guide.querySelector('[data-guide-inapp]').hidden = !/FBAN|FBAV|Instagram|Line\/|MicroMessenger|Twitter/i.test(userAgent);
                guide.querySelector('[data-guide-chrome]').hidden = !otherBrowser;
                guide.querySelector('[data-guide-safari]').hidden = otherBrowser;
            }

            offerGuide('install-ios');
        }

        // Browser Android tanpa pemasangan langsung (mis. bukan Chrome): tampilkan panduan menu.
        var noPromptTimer = isAndroid ? setTimeout(function () {
            if (!deferred && !installing) {
                offerGuide('install-android');
            }
        }, 3500) : null;

        window.addEventListener('beforeinstallprompt', function (event) {
            event.preventDefault();
            deferred = event;
            clearTimeout(noPromptTimer);

            [guideButton, installRow].forEach(function (element) {
                if (element) {
                    delete element.dataset.sheetOpen;
                }
            });

            if (guideButton) {
                guideButton.hidden = true;
            }

            if (installButton) {
                installButton.hidden = false;
            }

            reveal();
        });

        var setProgress = function (percent, text) {
            if (!banner) {
                return;
            }

            part('[data-install-progress]').hidden = false;
            part('[data-install-bar]').style.width = percent + '%';
            part('[data-install-status]').textContent = text;
        };

        var finish = function () {
            clearInterval(ticker);
            clearTimeout(safetyTimer);
            installing = false;

            if (installRow) {
                installRow.hidden = true;
            }

            if (!banner) {
                toast('Organizer terpasang di layar utama.');

                return;
            }

            banner.hidden = false;
            banner.classList.add('is-done');
            part('[data-install-heading]').textContent = 'Organizer sudah terpasang';
            part('[data-install-hint]').hidden = true;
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

            if (!banner) {
                toast('Memasang Organizer…');

                return;
            }

            banner.hidden = false;
            installButton.hidden = true;
            dismissButton.hidden = true;
            part('[data-install-heading]').textContent = 'Memasang Organizer…';
            part('[data-install-hint]').hidden = true;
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

                toast('Pemasangan dibatalkan. Bisa dipasang lagi dari menu Akun.');
            });
        };

        if (installButton) {
            installButton.addEventListener('click', install);
        }

        if (installRow) {
            installRow.addEventListener('click', install);
        }

        window.addEventListener('appinstalled', finish);

        if (dismissButton) {
            dismissButton.addEventListener('click', function () {
                banner.hidden = true;

                try {
                    window.localStorage.setItem('organizer.install.dismissed', '1');
                } catch (error) {
                    // Tanpa penyimpanan, banner muncul lagi di kunjungan berikutnya.
                }
            });
        }
    })();

    return { open: open, close: close, toast: toast, showErrors: showErrors, clearErrors: clearErrors, send: send };
})();
