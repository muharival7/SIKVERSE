<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Layanan SIKVERSE untuk Sekolah Islam Kebangsaan Fakultas Sains dan Teknologi UIN Imam Bonjol Padang.">
    <title>Layanan | SIKVERSE</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&family=Konkhmer+Sleokchher&family=Kanchenjunga&family=Laila&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('Css/beranda.css') }}?v={{ filemtime(public_path('Css/beranda.css')) }}">
</head>
<body class="sik-home-page sik-public-page">
    <x-public-navigation active="layanan" />

    <main class="sik-public-main">
        <section class="section services sik-services-page-section" id="layanan" aria-labelledby="services-title">
            <div class="section-title">
                <div class="line" aria-hidden="true"></div>
                <h2 id="services-title">Layanan <span>SIKVERSE</span></h2>
            </div>

            <p class="services-intro">
                SIKVERSE menyediakan layanan akademik untuk membantu santri dan pengelola program Sekolah Islam Kebangsaan.
            </p>

            <div class="service-grid">
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="students" /></div>
                    <h3>Layanan Mahasiswa</h3>
                    <p>Akses informasi kegiatan, kehadiran, nilai, kelulusan, dan sertifikat SIK.</p>
                </article>
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="attendance" /></div>
                    <h3>Layanan Presensi</h3>
                    <p>Catat dan pantau kehadiran dalam kegiatan dan pertemuan SIK.</p>
                </article>
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="book" /></div>
                    <h3>Nilai dan Transkrip</h3>
                    <p>Kelola nilai SIK dan lihat ringkasan hasil belajar dalam transkrip.</p>
                </article>
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="graduation" /></div>
                    <h3>Informasi Kelulusan</h3>
                    <p>Lihat status kelulusan berdasarkan hasil evaluasi SIK.</p>
                </article>
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="certificate" /></div>
                    <h3>Layanan Sertifikat Digital</h3>
                    <p>Kelola dan unduh sertifikat SIK yang sudah tersedia.</p>
                </article>
                <article class="service-card">
                    <div class="service-icon"><x-sik-icon name="users" /></div>
                    <h3>Layanan Pengelolaan Data</h3>
                    <p>Kelola data santri, kelompok, periode, dan pengguna sesuai peran.</p>
                </article>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="site-footer-inner">
            <div class="site-footer-grid">
                <section class="footer-brand" aria-label="Tentang SIKVERSE">
                    <a class="footer-brand-lockup" href="{{ route('beranda') }}">
                        <img src="{{ asset('images/logo-fst.png') }}" alt="Logo Fakultas Sains dan Teknologi UIN Imam Bonjol Padang">
                        <span>
                            <strong>SIKVERSE</strong>
                            <small>Fakultas Sains &amp; Teknologi</small>
                        </span>
                    </a>
                    <p>One Platform, Every School Connection</p>
                </section>
                <nav class="footer-navigation" aria-label="Navigasi footer">
                    <h3>Navigasi</h3>
                    <a href="{{ route('beranda') }}">Beranda</a>
                    <a href="{{ route('tentang-sik') }}">Tentang SIK</a>
                    <a href="{{ route('layanan') }}">Layanan</a>
                    <a href="{{ route('login') }}">Masuk akun</a>
                </nav>
                <section class="footer-location" aria-label="Lokasi kampus">
                    <span class="footer-kicker">LOKASI KAMPUS SIK</span>
                    <h3>UIN Imam Bonjol Padang</h3>
                    <p>Fakultas Sains dan Teknologi<br>Kampus III Sungai Bangek, Kel. Balai Gadang,<br>Kec. Koto Tangah, Kota Padang, Sumatera Barat 25174</p>
                </section>
            </div>
            <div class="footer-bottom">
                <span>© {{ date('Y') }} SIKVERSE. Hak cipta dilindungi.</span>
                <span>Fakultas Sains &amp; Teknologi – UIN Imam Bonjol Padang</span>
            </div>
        </div>
    </footer>
</body>
</html>
