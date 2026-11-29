@php($brand = config('app.brand'))
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Masuk · {{ $brand['name'] }} - {{ $brand['tagline'] }}</title>
    <meta name="description" content="{{ $brand['name'] }} - {{ $brand['tagline'] }}" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <link rel="canonical" href="{{ url('/') }}" />
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}" />
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/media/pwa/favicon-32.png') }}" />
    <link rel="apple-touch-icon" href="{{ asset('assets/media/pwa/apple-touch-icon.png') }}" />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Inter:400,500,600,700,800&display=swap" />
    <link rel="stylesheet" href="{{ asset('assets/css/auth.css') }}" />
    <script>if (window.top !== window.self) { window.top.location.replace(window.self.location.href); }</script>
</head>
<body class="auth">
    <div class="auth-shell">
        <aside class="auth-aside">
            <div class="auth-brand">
                <span class="auth-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="15.5" rx="3" /><path d="M8 3v4M16 3v4" /><path d="m8.5 13.2 2.4 2.4 4.6-4.8" /></svg>
                </span>
                <span class="auth-wordmark">
                    <strong>{{ $brand['name'] }}</strong>
                    <span>{{ $brand['tagline'] }}</span>
                </span>
            </div>

            <div class="auth-pitch">
                <h1>Satu tempat untuk seluruh kerja panitia.</h1>
                <p>Dari rapat pertama sampai LPJ, setiap seksi tahu apa yang harus dikerjakan.</p>
                <ul class="auth-points">
                    @foreach (['Rapat, notulen, dan keputusan tercatat rapi', 'Tugas setiap seksi terpantau sampai selesai', 'Kas, laporan kegiatan, dan LPJ siap diunduh'] as $point)
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5" /></svg>{{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            <p class="auth-foot">&copy; {{ now()->year }} {{ $brand['name'] }} · {{ $brand['tagline'] }}</p>
        </aside>

        <main class="auth-main">
            <form class="auth-form" id="kt_sign_in_form" method="POST" action="{{ route('login') }}" novalidate data-login-form>
                @csrf
                <input type="hidden" name="g-recaptcha-response" id="recaptcha_token" />

                <h2>Masuk</h2>
                <p class="auth-lead">Gunakan username dan kata sandi dari sekretariat.</p>

                @if ($errors->any())
                    <div class="auth-error" role="alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7.5v5.5M12 16.5h.01" /></svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <label class="auth-field auth-first">
                    <span>Username</span>
                    <input type="text" id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required @class(['is-invalid' => $errors->any()]) />
                </label>

                <label class="auth-field">
                    <span>Kata sandi</span>
                    <span class="auth-password">
                        <input type="password" id="password" name="password" autocomplete="current-password" required @class(['is-invalid' => $errors->any()]) />
                        <button type="button" class="auth-toggle" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">Lihat</button>
                    </span>
                </label>

                <label class="auth-remember">
                    <input type="checkbox" name="remember" id="remember" @checked(old('remember')) />
                    <span>Ingat saya di komputer ini</span>
                </label>

                <button type="submit" class="auth-submit" id="kt_sign_in_submit">Masuk</button>

                <p class="auth-help">Lupa username atau kata sandi? Hubungi sekretariat atau admin.</p>
            </form>
        </main>
    </div>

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
                document.getElementById('kt_sign_in_submit').classList.add('is-busy');
            });

            document.getElementById(document.getElementById('username').value ? 'password' : 'username').focus();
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
