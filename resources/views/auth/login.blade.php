<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0d4b54">
    <title>Masuk - Sukarobot Task Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="dashboard-body">
    <main class="login-page">
        <form class="card login-card" method="POST" action="{{ route('login.store') }}">
            @csrf
            <a class="login-card__brand" href="{{ route('login') }}" aria-label="Sukarobot Academy">
                <img class="login-card__logo" src="{{ asset('images/sukarobot-academy.png') }}" alt="Sukarobot Academy">
            </a>
            <div>
                <h1>Masuk ke dashboard</h1>
                <p>Gunakan akun yang telah disiapkan oleh administrator.</p>
            </div>
            @if (session('status'))
                <div class="form-success" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="form-errors" role="alert">{{ $errors->first() }}</div>
            @endif
            <label class="form-field" for="email">Username atau Email
                <input id="email" name="email" type="text" value="{{ old('email') }}" placeholder="Username atau email" autocomplete="username" required autofocus>
            </label>
            <label class="form-field" for="password">Kata sandi
                <input id="password" name="password" type="password" placeholder="Masukkan Kata Sandi" autocomplete="current-password" required>
            </label>
            <button class="button button--orange" type="submit">Masuk</button>
            <a class="login-card__link" href="{{ route('password.request') }}">Lupa Kata Sandi?</a>
        </form>
    </main>
</body>
</html>
