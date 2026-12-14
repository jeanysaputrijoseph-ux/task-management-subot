<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d4b54">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="tab-session-id" content="{{ request()->attributes->get('tab_session_id') }}">
    <title>Atur Ulang Kata Sandi - Sukarobot Task Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/tab-session.js'])
</head>
<body class="dashboard-body">
    <main class="login-page">
        <form class="card login-card" method="POST" action="{{ route('password.update', ['tab_id' => request()->attributes->get('tab_session_id')]) }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <a class="login-card__brand" href="{{ route('login') }}" aria-label="Sukarobot Academy">
                <img class="login-card__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
            </a>
            <div>
                <h1>Atur ulang kata sandi</h1>
                <p>Buat kata sandi baru untuk akun Anda.</p>
            </div>
            @if ($errors->any())
                <div class="form-errors" role="alert">{{ $errors->first() }}</div>
            @endif
            <label class="form-field" for="email">Alamat email
                <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="Masukkan alamat email" autocomplete="email" required autofocus>
            </label>
            <label class="form-field" for="password">Kata sandi baru
                <input id="password" name="password" type="password" minlength="8" maxlength="12" placeholder="Masukkan kata sandi baru (8-12 karakter)" autocomplete="new-password" required>
            </label>
            <label class="form-field" for="password_confirmation">Konfirmasi kata sandi
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" maxlength="12" placeholder="Ulangi kata sandi baru" autocomplete="new-password" required>
            </label>
            <button class="button button--orange" type="submit">Simpan Kata Sandi</button>
            <a class="login-card__link" href="{{ route('password.request') }}">Minta Tautan Baru</a>
        </form>
    </main>
</body>
</html>
