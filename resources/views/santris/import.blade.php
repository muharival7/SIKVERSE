@extends('layouts.app')

@section('content')
<div class="container py-4 py-lg-5" style="max-width:1120px">
    <a href="{{ route('santris.index') }}" class="small text-decoration-none">← Kembali ke Data Santri</a>
    <div class="mt-3 mb-4">
        <span class="text-uppercase fw-bold small" style="color:#760d12;letter-spacing:.14em">Import data</span>
        <h1 class="h2 fw-bold mt-1 mb-1">Import Santri dari Excel</h1>
        <p class="text-muted mb-0">Unggah file, periksa setiap baris, lengkapi data wajib, lalu setujui penyimpanan.</p>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert"><strong>File belum dapat diproses.</strong><ul class="mb-0 mt-2">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @if ($failure = session('import_failure'))
        <div class="alert alert-danger"><strong>Import gagal.</strong> {{ $failure['message'] }}</div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <section class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">1. Unduh template</h2>
                    <p class="text-muted">Template membantu menyiapkan kolom yang dikenali sistem.</p>
                    <a id="santri-template-link" class="btn btn-outline-danger" href="{{ route('santris.import.template') }}" data-template-url="{{ route('santris.import.template') }}"><x-sik-icon name="download" class="me-1" /> Unduh template Excel</a>
                    <hr class="my-4">
                    <h3 class="h6 fw-bold">Ketentuan data</h3>
                    <ul class="small text-muted ps-3 mb-0">
                        <li><strong>Wajib:</strong> NIM, Nama, Kelompok, dan periode yang dapat dikenali.</li>
                        <li><strong>NIM:</strong> Hanya angka 0-9. Awalan 0 harus tetap ditulis dan kolom sebaiknya bertipe teks.</li>
                        <li>Jenis kelamin tidak perlu diisi pada import; data jenis kelamin lama tetap dipertahankan.</li>
                        <li>Header boleh berada di beberapa baris awal, misalnya baris ke-4. Nama kolom yang dikenali antara lain NO., NIM, NAMA, PROGRAM STUDI/PRODI, dan KELOMPOK/KELAS.</li>
                        <li>Baris judul di atas tabel dan kolom periode dapat digunakan untuk mengenali periode. Sistem tidak menebak periode dari nama file.</li>
                        <li>Jika file tidak memuat periode, pilih periode import yang aktif pada formulir. Sistem tidak membuat periode baru otomatis.</li>
                        <li>Kelompok harus sudah aktif pada periode tersebut. Perbaiki kelompok pada pratinjau bila perlu; kelompok tidak dibuat atau diganti otomatis.</li>
                        <li>NIM duplikat di dalam file atau yang sudah terdaftar akan ditolak seluruhnya. Duplikasi identik dan konflik kelompok ditampilkan terpisah untuk diperiksa; sistem tidak menggabungkan atau menghapus baris otomatis.</li>
                        <li>Program Studi boleh kosong. Status kosong mengikuti status awal database: Aktif.</li>
                        @if (config('sik.auth.require_email_verification'))
                            <li class="text-danger">Email asli wajib diisi karena verifikasi email aktif.</li>
                        @else
                            <li>Email boleh kosong; sistem membuat username dari NIM. Password sementara tersedia setelah import.</li>
                        @endif
                        <li>Format harus .xlsx, maksimal 10 MB dan 1.500 baris data. Kolom NIM sebaiknya bertipe teks.</li>
                    </ul>
                </div>
            </section>
        </div>

        <div class="col-12 col-lg-7">
            <section class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">2. Unggah dan pratinjau</h2>
                    <p class="text-muted">Belum ada data yang disimpan pada tahap ini. Admin meninjau hasil terlebih dahulu dan menekan Import untuk menyimpan.</p>
                    <form action="{{ route('santris.import.preview') }}" method="POST" enctype="multipart/form-data" class="vstack gap-3">
                        @csrf
                        <div>
                            <label for="santri-periode" class="form-label fw-semibold">Periode import</label>
                            <select id="santri-periode" class="form-select" name="periode_sik_id">
                                <option value="">Gunakan periode dari file</option>
                                @foreach ($periodes as $periode)
                                    <option value="{{ $periode->id }}" @selected((string) old('periode_sik_id') === (string) $periode->id)>{{ $periode->nama_periode }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Pilih periode hanya jika file tidak memuat semester dan tahun. Template yang diunduh mengikuti periode yang dipilih di sini.</div>
                        </div>
                        <div>
                            <label for="santri-xlsx" class="form-label fw-semibold">File Excel (.xlsx)</label>
                            <input id="santri-xlsx" class="form-control" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                            <div class="form-text">Sistem akan mencari header di beberapa baris pertama dan mengabaikan baris kosong.</div>
                        </div>
                        <div><button class="btn btn-danger" type="submit">Validasi dan lihat pratinjau</button></div>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const periodSelect = document.getElementById('santri-periode');
        const templateLink = document.getElementById('santri-template-link');

        if (!periodSelect || !templateLink) {
            return;
        }

        const syncTemplateLink = () => {
            const baseUrl = templateLink.dataset.templateUrl;
            templateLink.href = periodSelect.value === ''
                ? baseUrl
                : baseUrl + '?periode_sik_id=' + encodeURIComponent(periodSelect.value);
        };

        periodSelect.addEventListener('change', syncTemplateLink);
        syncTemplateLink();
    });
</script>
@endpush
