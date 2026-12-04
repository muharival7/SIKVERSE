<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Tentang SIKVERSE, sistem informasi layanan Sekolah Islam Kebangsaan Fakultas Sains dan Teknologi UIN Imam Bonjol Padang.">
    <title>Tentang SIK | SIKVERSE</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&family=Konkhmer+Sleokchher&family=Kanchenjunga&family=Laila&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('Css/beranda.css') }}?v={{ filemtime(public_path('Css/beranda.css')) }}">
</head>
<body class="sik-home-page sik-public-page">
    <x-public-navigation active="tentang" />

    <main class="sik-public-main">
        <section class="section about-section sik-about-page-section" id="tentang" aria-labelledby="about-title">
            <div class="section-title">
                <div class="line" aria-hidden="true"></div>
                <h2 id="about-title">Mengenal <span>SIKVERSE</span></h2>
            </div>
            <div class="about-layout">
                <div class="about-copy">
                    <p>Sekolah Islam Kebangsaan (SIK) merupakan program unggulan Fakultas Sains dan Teknologi UIN Imam Bonjol Padang. Program ini membantu mahasiswa memperdalam pemahaman keislaman sekaligus membangun karakter yang berlandaskan nilai keislaman, kebangsaan, dan kepedulian terhadap sesama.</p>
                    <p>SIKVERSE adalah sistem informasi layanan SIK yang menyatukan pengelolaan santri, kelompok, kegiatan, kehadiran, kelulusan, dan sertifikat dalam satu tempat.</p>
                    <p>Santri dapat melihat perkembangan kehadirannya, sementara instruktur dan admin mengelola kegiatan serta memantau peserta sesuai tanggung jawab masing-masing.</p>
                    <p>Laporan kehadiran dan kelulusan membantu pengelola mengevaluasi pelaksanaan program SIK secara teratur.</p>
                </div>
                <figure class="about-visual">
                    <img src="{{ asset('images/tentang-sik.jpg') }}" alt="Dokumentasi kegiatan Sekolah Islam Kebangsaan">
                </figure>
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
