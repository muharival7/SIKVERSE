@props(['active' => ''])

<header class="navbar sik-public-header">
    <a href="{{ route('beranda') }}#beranda" class="brand" aria-label="SIKVERSE, Fakultas Sains & Teknologi, Beranda">
        <img
            src="{{ asset('images/fst-header-component.png') }}"
            alt="SIKVERSE, Fakultas Sains & Teknologi"
            class="brand-lockup"
        >
    </a>

    <nav class="nav-menu" aria-label="Navigasi utama">
        <a href="{{ route('beranda') }}" class="nav-link {{ $active === 'beranda' ? 'active' : '' }}" @if ($active === 'beranda') aria-current="page" @endif>Beranda</a>
        <a href="{{ route('tentang-sik') }}" class="nav-link {{ $active === 'tentang' ? 'active' : '' }}" @if ($active === 'tentang') aria-current="page" @endif>Tentang SIK</a>
        <a href="{{ route('layanan') }}" class="nav-link {{ $active === 'layanan' ? 'active' : '' }}" @if ($active === 'layanan') aria-current="page" @endif>Layanan</a>
        <a href="{{ route('login') }}" class="btn-login"><x-sik-icon name="user" class="nav-login-icon" />Login</a>
    </nav>
</header>
