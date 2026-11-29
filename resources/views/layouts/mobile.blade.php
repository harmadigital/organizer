<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <title>@hasSection('heading')@yield('heading') · @endif Organizer</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}" />
    <meta name="theme-color" content="#1b84ff" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="Organizer" />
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

    <div class="app-toast" data-app-toast role="status" aria-live="polite"></div>

    <script src="{{ asset('assets/js/organizer/http.js') }}"></script>
    <script src="{{ asset('assets/js/organizer/pwa.js') }}" data-sw-url="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/"></script>
    <script src="{{ asset('assets/js/mobile/app.js') }}"></script>
    @stack('scripts')
</body>

</html>
