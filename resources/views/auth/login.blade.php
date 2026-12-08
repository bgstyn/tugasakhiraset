@extends('layouts.public')

@section('title', 'Masuk - Inventaris TI')

@section('content')
<section class="login-shell" aria-labelledby="login-title">
    <aside class="login-visual" aria-label="Informasi sistem Inventaris TI">
        <img class="login-visual-art" src="{{ asset('images/login-asset-visual.svg') }}" alt="Ilustrasi perangkat inventaris dan pemindaian tag aset">
        <div class="login-visual-wash" aria-hidden="true"></div>
        <div class="login-visual-content">
            <a class="login-brand" href="{{ route('login') }}" aria-label="Inventaris TI Politeknik Negeri Padang">
                <img src="{{ asset('images/logo-ti-white.png') }}" width="188" height="62" alt="Teknologi Informasi, Politeknik Negeri Padang">
            </a>
            <div class="login-copy">
                <h1>Asset Management<br>Information System</h1>
            </div>
        </div>
    </aside>

    <div class="login-panel">
        <div class="login-panel-top">
            @include('partials.theme-toggle')
        </div>
        <div class="login-form-wrap">
            <header class="login-heading">
                <h2 id="login-title">Masuk</h2>
            </header>

            <form action="{{ route('login') }}" method="POST" class="ops-form login-form" id="loginForm">
                @csrf
                <div class="ops-field login-field">
                    <label for="username">Nama pengguna</label>
                    <input type="text" id="username" name="username" required value="{{ old('username') }}" autocomplete="username" placeholder="Masukkan nama pengguna"
                           @error('username') aria-invalid="true" @enderror>
                    @error('username') <span class="ops-field-error">{{ $message }}</span> @enderror
                </div>
                <div class="ops-field login-field">
                    <label for="password">Kata sandi</label>
                    <div class="ops-password-control login-password-control">
                        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Masukkan kata sandi">
                        <button type="button" id="togglePassword" class="login-password-toggle" aria-controls="password" aria-pressed="false">Tampilkan</button>
                    </div>
                </div>
                <button type="submit" class="ops-button ops-button-primary login-submit" id="loginButton">
                    <span>Masuk</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </button>
            </form>
        </div>
    </div>
</section>
@endsection

@section('scripts')
<script>
    const passwordToggle = document.getElementById('togglePassword');
    const loginPassword = document.getElementById('password');
    const loginButton = document.getElementById('loginButton');
    passwordToggle.addEventListener('click', () => {
        const visible = loginPassword.type === 'password';
        loginPassword.type = visible ? 'text' : 'password';
        passwordToggle.setAttribute('aria-pressed', String(visible));
        passwordToggle.textContent = visible ? 'Sembunyikan' : 'Tampilkan';
    });
    document.getElementById('loginForm').addEventListener('submit', () => {
        loginButton.disabled = true;
        loginButton.querySelector('span').textContent = 'Memeriksa akun';
    });
    window.addEventListener('pageshow', () => {
        loginButton.disabled = false;
        loginButton.querySelector('span').textContent = 'Masuk';
    });
</script>
@endsection
