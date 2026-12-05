@extends('layouts.app')

@section('content')
<div class="container py-4 py-lg-5" style="max-width:1120px">
    <a href="{{ route('santris.index') }}" class="small text-decoration-none">← Kembali ke Data Santri</a>

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mt-3 mb-4">
        <div>
            <span class="text-uppercase fw-bold small" style="color:#760d12;letter-spacing:.14em">Status import</span>
            <h1 class="h2 fw-bold mt-1 mb-1">Import Santri dari Excel</h1>
            <p class="text-muted mb-0">Proses pembuatan akun berjalan di antrean agar tidak melebihi batas waktu server.</p>
        </div>
        <span class="badge {{ $batch->status->badgeClass() }} p-2 fs-6">{{ $batch->status->label() }}</span>
    </div>

    @if ($batch->status === \App\Enums\SantriImportStatus::Menunggu)
        <div class="alert alert-info d-flex align-items-start gap-3" role="status">
            <x-sik-icon name="clock" class="mt-1" />
            <div>
                <strong>Import masuk antrean.</strong>
                <div class="small mt-1">Data belum diproses. Pastikan worker queue berjalan di server. Halaman ini akan diperbarui otomatis.</div>
            </div>
        </div>
    @elseif ($batch->status === \App\Enums\SantriImportStatus::Diproses)
        <div class="alert alert-info d-flex align-items-start gap-3" role="status">
            <div class="spinner-border spinner-border-sm mt-1" role="status" aria-hidden="true"></div>
            <div>
                <strong>Import sedang diproses.</strong>
                <div class="small mt-1">Akun santri dibuat dalam satu transaksi. Jangan tutup halaman ini sampai status berubah.</div>
            </div>
        </div>
        @if ($batch->isStale())
            <div class="alert alert-warning">
                <strong>Proses terlihat berhenti.</strong>
                <div class="small mt-1 mb-2">Batch ini sudah berjalan lebih dari {{ \App\Models\SantriImportBatch::STALE_AFTER_MINUTES }} menit tanpa pembaruan. Pastikan worker queue aktif sebelum menjalankan ulang proses.</div>
                <form method="POST" action="{{ route('santris.import.retry', $batch) }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-danger" type="submit">Jalankan ulang proses</button>
                </form>
            </div>
        @endif
    @elseif ($batch->status === \App\Enums\SantriImportStatus::Berhasil)
        <div class="alert alert-success" role="status">
            <strong>Import berhasil.</strong> {{ number_format((int) $batch->created_count) }} akun santri dibuat dan dihubungkan ke kelompok aktif pada periode yang dikenali.
        </div>
    @else
        <div class="alert alert-danger" role="alert">
            <strong>Import gagal.</strong>
            <div class="small mt-1">{{ $batch->error_message ?: 'Proses import tidak dapat diselesaikan. Unggah ulang file setelah memeriksa data.' }}</div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Total baris</div><strong class="fs-3" style="color:#760d12">{{ number_format((int) $batch->total_rows) }}</strong></div></div></div>
        <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Baris valid</div><strong class="fs-3 text-success">{{ number_format((int) $batch->valid_rows) }}</strong></div></div></div>
        <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Tidak valid</div><strong class="fs-3 text-warning">{{ number_format((int) $batch->invalid_rows) }}</strong></div></div></div>
        <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Duplikat</div><strong class="fs-3 text-secondary">{{ number_format((int) $batch->duplicate_rows) }}</strong></div></div></div>
    </div>

    <section class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <h2 class="h5 fw-bold mb-3">Ringkasan proses</h2>
            <dl class="row mb-0 small">
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Akun berhasil dibuat</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->created_count === null ? '—' : number_format((int) $batch->created_count) }}</dd>
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Baris gagal disimpan</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->failed_count === null ? '—' : number_format((int) $batch->failed_count) }}</dd>
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Periode import</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->periode?->nama_periode ?? 'Mengikuti periode pada file' }}</dd>
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Masuk antrean</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->created_at?->format('d M Y H:i:s') ?? '—' }}</dd>
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Mulai diproses</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->started_at?->format('d M Y H:i:s') ?? '—' }}</dd>
                <dt class="col-sm-4 col-lg-3 text-muted fw-normal">Selesai</dt>
                <dd class="col-sm-8 col-lg-9">{{ $batch->finished_at?->format('d M Y H:i:s') ?? '—' }}</dd>
            </dl>
        </div>
    </section>

    @if ($batch->status === \App\Enums\SantriImportStatus::Berhasil && $batch->credentials_token !== null)
        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-3">
            <span>File kredensial sementara hanya dapat diunduh satu kali. Simpan dan bagikan dengan aman; santri diminta mengganti kata sandi saat masuk.</span>
            <a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ route('santris.import.credentials', $batch->credentials_token) }}">Unduh kredensial CSV</a>
        </div>
    @endif

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted">{{ $batch->status->isFinished() ? 'Proses sudah selesai.' : 'Kemajuan diperbarui otomatis setiap 5 detik selama proses berjalan.' }}</span>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('santris.import.status', $batch) }}">Muat ulang status</a>
            @if ($batch->status->isFinished())
                <a class="btn btn-danger" href="{{ route('santris.import') }}">Import file lain</a>
            @endif
        </div>
    </div>
</div>
@endsection

@php
    $shouldRefresh = $batch->status === \App\Enums\SantriImportStatus::Menunggu
        || ($batch->status === \App\Enums\SantriImportStatus::Diproses && ! $batch->isStale());
@endphp

@if ($shouldRefresh)
    @push('scripts')
    <script>
        window.setTimeout(() => window.location.reload(), 5000);
    </script>
    @endpush
@endif
