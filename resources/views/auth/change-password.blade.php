
<x-guest-layout>
    <div class="sik-login-card">
        <a class="sik-login-brand" href="{{ route('beranda') }}">
            <img src="{{ asset('images/logo-fst.png') }}" alt="Logo Fakultas Sains dan Teknologi">
            <span><strong>SIKVERSE</strong><small>Fakultas Sains &amp; Teknologi</small></span>
        </a>

        <header class="sik-login-heading">
            <h2>Ganti Password SIKVERSE</h2>
            <p>Silakan ganti password sementara sebelum masuk ke dashboard.</p>
        </header>

        @if ($errors->any())
            <div class="mb-4 rounded-lg bg-red-100 p-3 text-sm text-red-700" role="alert">
                @foreach ($errors->all() as $error)
                    <p class="mb-0">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('change-password.update') }}" class="sik-login-form">
            @csrf

            <div class="sik-login-field">
                <label class="sik-login-label" for="current_password">Password Lama</label>
                <div class="sik-login-control-wrap">
                    <x-sik-icon name="lock" class="sik-login-field-icon" />
                    <input id="current_password" name="current_password" type="password" class="sik-login-control" required autocomplete="current-password" placeholder="Masukkan password lama">
                </div>
            </div>

            <div class="sik-login-field">
                <label class="sik-login-label" for="password">Password Baru</label>
                <div class="sik-login-control-wrap">
                    <x-sik-icon name="lock" class="sik-login-field-icon" />
                    <input id="password" name="password" type="password" class="sik-login-control" required minlength="8" autocomplete="new-password" placeholder="Masukkan password baru">
                </div>
                <p class="sik-login-error" style="color: var(--auth-muted);">Minimal 8 karakter.</p>
            </div>

            <div class="sik-login-field">
                <label class="sik-login-label" for="password_confirmation">Konfirmasi Password Baru</label>
                <div class="sik-login-control-wrap">
                    <x-sik-icon name="lock" class="sik-login-field-icon" />
                    <input id="password_confirmation" name="password_confirmation" type="password" class="sik-login-control" required autocomplete="new-password" placeholder="Ulangi password baru">
                </div>
            </div>

            <button class="sik-login-submit" type="submit">SIMPAN PASSWORD</button>
        </form>
    </div>
</x-guest-layout>
