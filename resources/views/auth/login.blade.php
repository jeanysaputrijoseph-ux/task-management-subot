<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d4b54">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tab-session-id" content="{{ request()->attributes->get('tab_session_id') }}">
    <title>Masuk - Sukarobot Task Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/tab-session.js'])
</head>
<body class="dashboard-body">
    <main class="login-page">
        <form class="card login-card" method="POST" action="{{ route('login.store', ['tab_id' => request()->attributes->get('tab_session_id')]) }}">
            @csrf
            <a class="login-card__brand" href="{{ route('login') }}" aria-label="Sukarobot Academy">
                <img class="login-card__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
            </a>
            <div>
                <h1>Masuk ke Dasbor</h1>
                <p>Gunakan akun yang telah disiapkan oleh administrator.</p>
            </div>
            @if (session('status'))
                <div class="form-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="form-errors" role="alert">{{ $errors->first() }}</div>
            @endif
            <label class="form-field" for="email">Nama pengguna atau email
                <input id="email" name="email" type="text" value="{{ old('email') }}" placeholder="Nama pengguna atau email" autocomplete="username" required autofocus>
            </label>
            <div class="form-field">
                <label for="password">Kata sandi</label>
                <div class="login-password-control">
                    <input id="password" name="password" type="password" placeholder="Masukkan Kata Sandi" autocomplete="current-password" required>
                    <button class="login-password-toggle" type="button" data-password-toggle aria-label="Tampilkan kata sandi" aria-pressed="false">
                        <svg data-password-eye aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M2.25 12s3.5-6 9.75-6 9.75 6 9.75 6-3.5 6-9.75 6-9.75-6-9.75-6Z"></path>
                            <circle cx="12" cy="12" r="2.75"></circle>
                        </svg>
                        <svg data-password-eye-off aria-hidden="true" hidden viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 3l18 18"></path>
                            <path d="M10.58 10.59a2 2 0 0 0 2.83 2.83"></path>
                            <path d="M9.88 5.09A10.94 10.94 0 0 1 12 4.9c6.25 0 9.75 7.1 9.75 7.1a16.64 16.64 0 0 1-3.17 4.13"></path>
                            <path d="M6.61 6.61C3.85 8.27 2.25 12 2.25 12s3.5 7.1 9.75 7.1a10.94 10.94 0 0 0 4.12-.8"></path>
                        </svg>
                    </button>
                </div>
            </div>
            <button class="button button--orange" type="submit">Masuk</button>
            <a class="login-card__link" href="{{ route('password.request') }}">Lupa Kata Sandi?</a>
        </form>
    </main>
    <script>
        const passwordInput = document.querySelector('#password');
        const passwordToggle = document.querySelector('[data-password-toggle]');

        if (passwordInput instanceof HTMLInputElement && passwordToggle instanceof HTMLButtonElement) {
            passwordToggle.addEventListener('click', () => {
                const isPasswordVisible = passwordInput.type === 'password';

                passwordInput.type = isPasswordVisible ? 'text' : 'password';
                passwordToggle.setAttribute('aria-pressed', String(isPasswordVisible));
                passwordToggle.setAttribute('aria-label', isPasswordVisible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
                passwordToggle.querySelector('[data-password-eye]')?.toggleAttribute('hidden', isPasswordVisible);
                passwordToggle.querySelector('[data-password-eye-off]')?.toggleAttribute('hidden', !isPasswordVisible);
            });
        }
    </script>
</body>
</html>
