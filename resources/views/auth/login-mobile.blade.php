<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <title>Masuk · Organizer</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}" />
    <meta name="theme-color" content="#f3f5f9" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-title" content="Organizer" />
    <link rel="apple-touch-icon" href="{{ asset('assets/media/pwa/apple-touch-icon.png') }}" />
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/media/pwa/favicon-32.png') }}" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:400,500,600,700,800&display=swap" />
    <link rel="stylesheet" href="{{ asset('assets/css/mobile.css') }}" />
</head>

<body class="app app-auth">
    <main class="app-auth-main">
        <header class="app-auth-brand">
            <img src="{{ asset('assets/media/pwa/icon-192.png') }}" alt="" />
            <h1>Organizer</h1>
            <p>Tugas, rapat, dan kas panitia dalam satu aplikasi.</p>
        </header>

        <form id="kt_sign_in_form" class="app-auth-form" method="POST" action="{{ route('login') }}" data-login-form>
            @csrf
            <input type="hidden" name="g-recaptcha-response" id="recaptcha_token" />
            <input type="hidden" name="app" value="1" />

            <h2>Masuk</h2>

            @if ($errors->any())
                <div class="app-auth-error" role="alert">
                    <x-mobile.icon name="alert" class="app-icon app-icon-sm" />
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <label class="app-field">
                <span>Username</span>
                <input type="text" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" enterkeyhint="next" required @class(['is-invalid' => $errors->any()]) />
            </label>

            <label class="app-field">
                <span>Kata sandi</span>
                <span class="app-password">
                    <input type="password" id="password" name="password" autocomplete="current-password" enterkeyhint="go" required @class(['is-invalid' => $errors->any()]) />
                    <button type="button" class="app-password-toggle" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">Lihat</button>
                </span>
            </label>

            <label class="app-check">
                <input type="checkbox" name="remember" id="remember" checked />
                <span class="app-check-box"><x-mobile.icon name="check" /></span>
                <span>Tetap masuk di HP ini</span>
            </label>

            <button type="submit" class="app-btn" id="kt_sign_in_submit">Masuk</button>

            <p class="app-auth-help">Lupa username atau kata sandi? Hubungi sekretariat atau admin gereja.</p>
        </form>
    </main>

    <script>
        (function () {
            var form = document.querySelector('[data-login-form]');
            var password = document.getElementById('password');
            var toggle = document.querySelector('[data-password-toggle]');

            toggle.addEventListener('click', function () {
                var show = password.type === 'password';
                password.type = show ? 'text' : 'password';
                toggle.textContent = show ? 'Sembunyikan' : 'Lihat';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                password.focus();
            });

            form.addEventListener('submit', function () {
                var button = document.getElementById('kt_sign_in_submit');
                button.disabled = true;
                button.classList.add('is-busy');
            });

            if (!document.getElementById('username').value) {
                document.getElementById('username').focus();
            }
        })();
    </script>
    @if (config('services.recaptcha.site'))
        <script src="https://www.google.com/recaptcha/api.js?render={{ config('services.recaptcha.site') }}"></script>
        <script>
            grecaptcha.ready(function () {
                grecaptcha.execute(@json(config('services.recaptcha.site')), { action: 'login' }).then(function (token) {
                    document.getElementById('recaptcha_token').value = token;
                });
            });
        </script>
    @endif
</body>

</html>
