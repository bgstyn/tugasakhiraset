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
                <span class="login-eyebrow">POLITEKNIK NEGERI PADANG</span>
                <h1>Asset Management<br>Information System</h1>
                <p>Kelola aset teknologi informasi, pantau statusnya, dan temukan riwayatnya dalam satu sistem.</p>
            </div>
            <div class="login-visual-note">
                <span class="login-note-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h11A2.5 2.5 0 0 1 20 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 16.5z"/><path d="M8 9h8M8 12h5M8 15h3"/><path d="m16.5 14.5 1.2 1.2 2.3-2.5"/></svg>
                </span>
                <span><strong>Informasi aset, lebih teratur.</strong><small>Data inventaris mudah ditelusuri oleh staf dan teknisi.</small></span>
            </div>
            <div class="login-visual-footer"><span>INVENTARIS TEKNOLOGI INFORMASI</span><span class="login-footer-dot" aria-hidden="true"></span><span>PADANG</span></div>
        </div>
    </aside>

    <div class="login-panel">
        <div class="login-panel-top">
            <span class="login-panel-label">PORTAL STAF</span>
            @include('partials.theme-toggle')
        </div>
        <div class="login-form-wrap">
            <div class="login-form-brand" aria-hidden="true">
                <img src="{{ asset('images/logo-ti-white.png') }}" width="138" height="46" alt="">
            </div>
            <header class="login-heading">
                <span class="login-kicker">Selamat datang kembali</span>
                <h2 id="login-title">Masuk ke akun Anda</h2>
                <p>Gunakan akun staf atau teknisi untuk melanjutkan.</p>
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
            <p class="login-secure-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="4.5" y="10" width="15" height="10" rx="2"/><path stroke-linecap="round" d="M8 10V7a4 4 0 1 1 8 0v3m-4 4v2"/></svg> Akses khusus staf dan teknisi terdaftar</p>
        </div>
        <footer class="login-panel-footer"><span>© {{ date('Y') }} Jurusan Teknologi Informasi</span><span>Politeknik Negeri Padang</span></footer>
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
