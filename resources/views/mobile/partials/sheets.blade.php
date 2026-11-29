{{-- Bottom sheets shared by every app screen. They save through the same event routes as the web. --}}
<div class="app-backdrop" data-sheet-backdrop hidden></div>

@if ($shell['event'] ?? null)
    {{-- + : what this person can record quickly in the event in use --}}
    <section class="app-sheet" id="sheet-actions" role="dialog" aria-modal="true" aria-labelledby="sheet-actions-title" hidden>
        <div class="app-sheet-handle"></div>
        <h2 class="app-sheet-title" id="sheet-actions-title">Catat cepat</h2>
        <p class="app-sheet-sub">{{ $shell['event']->name }}</p>
        <div class="app-actions">
            @foreach ($shell['actions'] as $action)
                @if ($action['sheet'])
                    <button type="button" class="app-action" data-sheet-open="{{ $action['sheet'] }}" data-action="{{ $action['key'] }}">
                        <span class="app-action-icon is-{{ $action['icon'] }}"><x-mobile.icon :name="$action['icon']" /></span>
                        <span class="app-action-text"><strong>{{ $action['label'] }}</strong><small>{{ $action['hint'] }}</small></span>
                    </button>
                @else
                    <a href="{{ $action['url'] }}" class="app-action" data-action="{{ $action['key'] }}">
                        <span class="app-action-icon is-{{ $action['icon'] }}"><x-mobile.icon :name="$action['icon']" /></span>
                        <span class="app-action-text"><strong>{{ $action['label'] }}</strong><small>{{ $action['hint'] }}</small></span>
                    </a>
                @endif
            @endforeach
        </div>
    </section>

    {{-- Switching the event in use --}}
    <section class="app-sheet" id="sheet-events" role="dialog" aria-modal="true" aria-labelledby="sheet-events-title" hidden>
        <div class="app-sheet-handle"></div>
        <h2 class="app-sheet-title" id="sheet-events-title">Event Anda</h2>
        <div class="app-list">
            @foreach ($shell['events'] as $choice)
                <form method="POST" action="{{ $choice['choose_url'] }}">
                    @csrf
                    <button type="submit" @class(['app-row', 'is-current' => $choice['is_current']])>
                        <span class="app-row-body"><strong>{{ $choice['name'] }}</strong><small>{{ $choice['date_label'] }}</small></span>
                        @if ($choice['is_current'])
                            <span class="app-row-check"><x-mobile.icon name="check" /></span>
                        @endif
                    </button>
                </form>
            @endforeach
        </div>
    </section>

    @if ($shell['task_form'])
        <section class="app-sheet" id="sheet-task" role="dialog" aria-modal="true" aria-labelledby="sheet-task-title" hidden>
            <div class="app-sheet-handle"></div>
            <h2 class="app-sheet-title" id="sheet-task-title">Tugas baru</h2>
            <form action="{{ $shell['task_form']['url'] }}" data-app-form data-success="Tugas dibuat." novalidate>
                <input type="hidden" name="priority" value="medium" />
                <input type="hidden" name="weight" value="2" />
                <label class="app-field">
                    <span>Apa yang harus dikerjakan?</span>
                    <input type="text" name="title" maxlength="200" required placeholder="Contoh: Konfirmasi pemusik" />
                    <em data-error-for="title"></em>
                </label>
                <label class="app-field">
                    <span>Seksi</span>
                    <select name="division_id">
                        @foreach ($shell['task_form']['divisions'] as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <em data-error-for="division_id"></em>
                </label>
                @if ($shell['task_form']['members'] !== [])
                    <label class="app-field">
                        <span>Dikerjakan oleh</span>
                        <select name="owner_membership_id">
                            @foreach ($shell['task_form']['members'] as $id => $name)
                                <option value="{{ $id }}" @selected($id === $shell['task_form']['own_membership_id'])>{{ $id === $shell['task_form']['own_membership_id'] ? 'Saya sendiri' : $name }}</option>
                            @endforeach
                        </select>
                        <em data-error-for="owner_membership_id"></em>
                    </label>
                @else
                    <input type="hidden" name="owner_membership_id" value="{{ $shell['task_form']['own_membership_id'] }}" />
                @endif
                <label class="app-field">
                    <span>Tenggat <small>(boleh kosong)</small></span>
                    <input type="date" name="due_on" />
                    <em data-error-for="due_on"></em>
                </label>
                <button type="submit" class="app-btn">Simpan tugas</button>
            </form>
        </section>
    @endif

    @if ($shell['photo_form'])
        <section class="app-sheet" id="sheet-photo" role="dialog" aria-modal="true" aria-labelledby="sheet-photo-title" hidden>
            <div class="app-sheet-handle"></div>
            <h2 class="app-sheet-title" id="sheet-photo-title">Foto dokumentasi</h2>
            <p class="app-sheet-sub">Tersimpan di Media &amp; Dokumen event.</p>
            <form action="{{ $shell['photo_form']['url'] }}" data-app-form data-success="Foto tersimpan." novalidate>
                <input type="hidden" name="kind" value="file" />
                @include('mobile.partials.photo-picker', ['label' => 'Tambah foto'])
                <div class="app-thumbs" data-photo-preview></div>
                <em data-error-for="files"></em>
                <label class="app-field">
                    <span>Keterangan</span>
                    <input type="text" name="title" maxlength="200" required placeholder="Contoh: Gladi bersih paduan suara" />
                    <em data-error-for="title"></em>
                </label>
                <label class="app-field">
                    <span>Seksi</span>
                    <select name="division_id" data-photo-division>
                        @foreach ($shell['photo_form']['divisions'] as $id => $name)
                            <option value="{{ $id }}" @selected((string) $shell['photo_form']['division_id'] === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="app-btn">Simpan foto</button>
            </form>
        </section>
    @endif
@endif

{{-- Pasang di iPhone: Safari has no install button, so we show the steps --}}
<section class="app-sheet" id="sheet-install-ios" role="dialog" aria-modal="true" aria-labelledby="sheet-install-ios-title" hidden>
    <div class="app-sheet-handle"></div>
    <h2 class="app-sheet-title" id="sheet-install-ios-title">Pasang di iPhone</h2>
    <p class="app-sheet-sub">Empat langkah, kurang dari satu menit.</p>

    <p class="app-guide-note" data-guide-inapp hidden>
        <x-mobile.icon name="alert" class="app-icon app-icon-sm" />
        <span>Halaman ini terbuka di dalam aplikasi lain. Ketuk menu <b>•••</b> lalu pilih <b>Buka di Safari</b>, kemudian ikuti langkah di bawah.</span>
    </p>

    <ol class="app-steps">
        <li>
            <span class="app-step-no">1</span>
            <div>
                <strong>Ketuk tombol Bagikan</strong>
                <small data-guide-safari>Ada di bawah layar Safari, ikon kotak dengan panah ke atas.</small>
                <small data-guide-chrome hidden>Di Chrome, ada di kanan atas, di samping alamat situs.</small>
                <div class="app-step-visual">
                    <span class="app-mock-bar">
                        <span class="app-mock-dim"><x-mobile.icon name="chevron-left" class="app-icon app-icon-sm" /></span>
                        <span class="app-mock-dim"><x-mobile.icon name="chevron-right" class="app-icon app-icon-sm" /></span>
                        <span class="app-mock-hit"><x-mobile.icon name="share" class="app-icon app-icon-sm" /></span>
                        <span class="app-mock-dim"><x-mobile.icon name="file" class="app-icon app-icon-sm" /></span>
                        <span class="app-mock-dim"><x-mobile.icon name="tasks" class="app-icon app-icon-sm" /></span>
                    </span>
                </div>
            </div>
        </li>
        <li>
            <span class="app-step-no">2</span>
            <div>
                <strong>Pilih "Tambahkan ke Layar Utama"</strong>
                <small>Geser daftar ke bawah bila belum terlihat.</small>
                <div class="app-step-visual">
                    <span class="app-mock-menu">
                        <span class="app-mock-dim">Salin</span>
                        <span class="app-mock-hit">Tambahkan ke Layar Utama <x-mobile.icon name="plus" class="app-icon app-icon-sm" /></span>
                        <span class="app-mock-dim">Tambahkan Penanda</span>
                    </span>
                </div>
            </div>
        </li>
        <li>
            <span class="app-step-no">3</span>
            <div>
                <strong>Ketuk "Tambah"</strong>
                <small>Di kanan atas. Nama "{{ config('app.brand.name') }}" sudah terisi.</small>
            </div>
        </li>
        <li>
            <span class="app-step-no">4</span>
            <div>
                <strong>Buka dari layar utama</strong>
                <small>Cari ikon ini di layar utama HP Anda.</small>
                <div class="app-step-visual">
                    <span class="app-mock-home"><img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" /><small>{{ config('app.brand.name') }}</small></span>
                </div>
            </div>
        </li>
    </ol>
    <button type="button" class="app-btn" data-sheet-close>Mengerti</button>
</section>

{{-- Pasang di Android bila browser tidak menawarkan pemasangan langsung --}}
<section class="app-sheet" id="sheet-install-android" role="dialog" aria-modal="true" aria-labelledby="sheet-install-android-title" hidden>
    <div class="app-sheet-handle"></div>
    <h2 class="app-sheet-title" id="sheet-install-android-title">Pasang di Android</h2>
    <p class="app-sheet-sub">Browser ini belum bisa memasang dengan satu ketukan.</p>
    <ol class="app-steps">
        <li><span class="app-step-no">1</span><div><strong>Ketuk menu <b>⋮</b></strong><small>Di kanan atas browser.</small></div></li>
        <li><span class="app-step-no">2</span><div><strong>Pilih "Instal aplikasi" atau "Tambahkan ke layar utama"</strong><small>Namanya sedikit berbeda di tiap browser.</small></div></li>
        <li><span class="app-step-no">3</span><div><strong>Ketuk "Instal"</strong><small>Ikon {{ config('app.brand.name') }} muncul di layar utama.</small></div></li>
    </ol>
    <p class="app-guide-note"><x-mobile.icon name="alert" class="app-icon app-icon-sm" /><span>Paling mudah lewat <b>Google Chrome</b>: tombol Pasang langsung memasang aplikasinya.</span></p>
    <button type="button" class="app-btn" data-sheet-close>Mengerti</button>
</section>

{{-- Pasang ulang di Android: the icon is gone or the app does not open --}}
<section class="app-sheet" id="sheet-reinstall-android" role="dialog" aria-modal="true" aria-labelledby="sheet-reinstall-android-title" hidden>
    <div class="app-sheet-handle"></div>
    <h2 class="app-sheet-title" id="sheet-reinstall-android-title">Pasang ulang di Android</h2>
    <p class="app-sheet-sub">Untuk ikon yang hilang atau aplikasi yang tidak mau terbuka.</p>
    <p class="app-guide-note"><x-mobile.icon name="alert" class="app-icon app-icon-sm" /><span>Cek dulu daftar semua aplikasi: geser layar utama ke atas lalu cari <b>{{ config('app.brand.name') }}</b>. Di Android baru, ikon kadang hanya masuk ke sana. Tekan lama ikonnya lalu seret ke layar utama.</span></p>
    <ol class="app-steps">
        <li><span class="app-step-no">1</span><div><strong>Copot {{ config('app.brand.name') }} yang lama</strong><small>Tekan lama ikon {{ config('app.brand.name') }}, pilih <b>Copot</b> atau <b>Uninstal</b>. Atau lewat Setelan → Aplikasi → {{ config('app.brand.name') }} → Copot. Tidak ada ikonnya? Lewati langkah ini.</small></div></li>
        <li><span class="app-step-no">2</span><div><strong>Buka lagi alamat {{ config('app.brand.name') }} di Chrome</strong><small>Masuk seperti biasa, lalu buka menu <b>Akun</b>.</small></div></li>
        <li><span class="app-step-no">3</span><div><strong>Ketuk "Pasang sekarang"</strong><small>Kalau tombolnya belum muncul, ketuk menu <b>⋮</b> Chrome lalu <b>Instal aplikasi</b> atau <b>Tambahkan ke layar utama</b>.</small></div></li>
    </ol>
    <p class="app-muted-line">Data Anda tetap aman: semua tersimpan di server, bukan di HP.</p>
    <button type="button" class="app-btn" data-sheet-close>Mengerti</button>
</section>

{{-- Pasang ulang di iPhone --}}
<section class="app-sheet" id="sheet-reinstall-ios" role="dialog" aria-modal="true" aria-labelledby="sheet-reinstall-ios-title" hidden>
    <div class="app-sheet-handle"></div>
    <h2 class="app-sheet-title" id="sheet-reinstall-ios-title">Pasang ulang di iPhone</h2>
    <p class="app-sheet-sub">Untuk ikon yang hilang atau aplikasi yang tidak mau terbuka.</p>
    <p class="app-guide-note"><x-mobile.icon name="alert" class="app-icon app-icon-sm" /><span>Cek dulu Perpustakaan Aplikasi: geser layar utama ke kiri sampai habis, lalu cari <b>{{ config('app.brand.name') }}</b>.</span></p>
    <ol class="app-steps">
        <li><span class="app-step-no">1</span><div><strong>Hapus ikon yang lama</strong><small>Tekan lama ikon {{ config('app.brand.name') }}, pilih <b>Hapus Aplikasi</b> lalu <b>Hapus</b>. Tidak ada ikonnya? Lewati langkah ini.</small></div></li>
        <li><span class="app-step-no">2</span><div><strong>Buka alamat {{ config('app.brand.name') }} di Safari</strong><small>Bukan dari dalam WhatsApp atau Instagram.</small></div></li>
        <li><span class="app-step-no">3</span><div><strong>Pasang lagi</strong><small>Ketuk <b>Bagikan</b>, pilih <b>Tambahkan ke Layar Utama</b>, lalu <b>Tambah</b>.</small></div></li>
    </ol>
    <p class="app-muted-line">Data Anda tetap aman: semua tersimpan di server, bukan di HP.</p>
    <button type="button" class="app-btn" data-sheet-open="install-ios">Lihat cara pasang bergambar</button>
</section>

{{-- Tandai selesai: filled from the button that opened it --}}
<section class="app-sheet" id="sheet-complete" role="dialog" aria-modal="true" aria-labelledby="sheet-complete-title" hidden>
    <div class="app-sheet-handle"></div>
    <h2 class="app-sheet-title" id="sheet-complete-title">Tandai selesai</h2>
    <p class="app-sheet-sub" data-complete-title></p>
    <form action="" data-app-form data-complete-form data-success="Tugas selesai. Terima kasih!" novalidate>
        <label class="app-field">
            <span>Hasilnya apa?</span>
            <textarea name="result" rows="3" maxlength="5000" required placeholder="Contoh: Pemusik sudah konfirmasi hadir jam 17.00."></textarea>
            <em data-error-for="result"></em>
        </label>
        @include('mobile.partials.photo-picker', ['label' => 'Foto bukti', 'documents' => true, 'documentAccept' => '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv'])
        <div class="app-thumbs" data-photo-preview></div>
        <em data-error-for="files"></em>
        <button type="submit" class="app-btn app-btn-success">Selesai</button>
    </form>
</section>
