{{-- Shown in the browser only, hidden once the app is installed (see the install part of app.js). --}}
<div class="app-install" data-install-banner hidden>
    <div class="app-install-main">
        <span class="app-install-icon"><img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" /></span>
        <div class="app-install-text">
            <strong data-install-heading>Pasang {{ config('app.brand.name') }} di HP</strong>
            <small data-install-hint>Buka langsung dari layar utama, tanpa browser.</small>
        </div>
        <button type="button" class="app-btn app-btn-sm" data-install-button hidden>Pasang</button>
        <button type="button" class="app-btn app-btn-sm" data-install-guide hidden>Cara pasang</button>
        <button type="button" class="app-install-close" data-install-dismiss aria-label="Tutup"><x-mobile.icon name="x" /></button>
    </div>
    <div class="app-install-progress" data-install-progress hidden>
        <div class="app-install-bar"><span data-install-bar></span></div>
        <small data-install-status role="status" aria-live="polite">Memasang…</small>
    </div>
</div>
