<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <title>@hasSection('heading')@yield('heading') · @endif {{ config('app.brand.name') }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}" />
    <meta name="theme-color" content="#1b84ff" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="{{ config('app.brand.name') }}" />
    <meta name="apple-mobile-web-app-status-bar-style" content="default" />
    <link rel="apple-touch-icon" href="{{ asset('assets/media/pwa/apple-touch-icon.png') }}" />
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/media/pwa/favicon-32.png') }}" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:400,500,600,700,800&display=swap" />
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
</head>

<body class="app">
    @include('mobile.partials.top-bar', ['heading' => trim($__env->yieldContent('heading')), 'back' => trim($__env->yieldContent('back'))])

    <main class="app-main">
        @yield('content')
    </main>

    @include('mobile.partials.nav')
    @include('mobile.partials.sheets')

    {{-- Kamera / Galeri / Dokumen: opened by any photo-picker button, above any open sheet --}}
    <div class="app-chooser" data-chooser hidden>
        <div class="app-chooser-backdrop" data-chooser-close></div>
        <section class="app-chooser-panel" role="dialog" aria-modal="true" aria-labelledby="chooser-title">
            <div class="app-sheet-handle"></div>
            <h2 class="app-sheet-title" id="chooser-title">Tambah foto</h2>
            <div class="app-actions">
                <button type="button" class="app-action" data-chooser-pick="camera">
                    <span class="app-action-icon is-camera"><x-mobile.icon name="camera" /></span>
                    <span class="app-action-text"><strong>Kamera</strong><small>Ambil foto sekarang</small></span>
                </button>
                <button type="button" class="app-action" data-chooser-pick="gallery">
                    <span class="app-action-icon"><x-mobile.icon name="image" /></span>
                    <span class="app-action-text"><strong>Galeri</strong><small>Pilih foto yang sudah ada</small></span>
                </button>
                <button type="button" class="app-action" data-chooser-pick="file">
                    <span class="app-action-icon is-note"><x-mobile.icon name="file" /></span>
                    <span class="app-action-text"><strong>Dokumen</strong><small>PDF atau file lain, maksimal 5 MB</small></span>
                </button>
            </div>
            <button type="button" class="app-btn app-btn-ghost" data-chooser-close>Batal</button>
        </section>
    </div>

    <div class="app-toast" data-app-toast role="status" aria-live="polite"></div>

    <script src="{{ asset('assets/js/organizer/http.js') }}"></script>
    <script src="{{ asset('assets/js/organizer/pwa.js') }}" data-sw-url="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/"></script>
    <script src="{{ asset('assets/js/mobile/app.js') }}"></script>
    @stack('scripts')
</body>

</html>
