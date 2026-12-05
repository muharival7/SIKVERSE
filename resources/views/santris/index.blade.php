@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('Css/santri.css') }}?v={{ filemtime(public_path('Css/santri.css')) }}">
@endpush

@section('content')
<div class="container-fluid py-4 px-4 px-xl-5">
    <header class="santri-toolbar mb-4">
        <div class="santri-toolbar-heading">
            <span class="santri-toolbar-eyebrow">Pengelolaan peserta SIK</span>
            <h1 class="santri-toolbar-title">Data Santri</h1>
            <p class="santri-toolbar-description">Kelola identitas, kelompok, periode, status, dan akun santri dalam satu halaman.</p>
        </div>

        <div class="santri-toolbar-actions">
            <nav class="santri-toolbar-support" aria-label="Aksi pendukung data santri">
                <a href="{{ route('kelompok.index') }}" class="btn santri-btn santri-btn--support">
                    <x-sik-icon name="group" />
                    <span>Kelola Kelompok</span>
                </a>
                <a href="{{ route('anggota-periode-sik.create') }}" class="btn santri-btn santri-btn--support">
                    <x-sik-icon name="users" />
                    <span>Tetapkan Kelompok</span>
                </a>
                <a href="{{ route('periode-sik.index') }}" class="btn santri-btn santri-btn--support">
                    <x-sik-icon name="calendar" />
                    <span>Periode SIK</span>
                </a>
                <a href="{{ route('nilai.index') }}" class="btn santri-btn santri-btn--support">
                    <x-sik-icon name="book" />
                    <span>Rekap Nilai Santri</span>
                </a>
            </nav>

            <div class="santri-toolbar-primary">
                <a href="{{ route('santris.import') }}" class="btn santri-btn santri-btn--import">
                    <x-sik-icon name="upload" />
                    <span>Import Excel</span>
                </a>
                <a href="{{ route('santris.create') }}" class="btn santri-btn santri-btn--primary">
                    <x-sik-icon name="user" />
                    <span>Tambah Santri</span>
                </a>
            </div>
        </div>
    </header>

    @if (session('success'))<div class="alert alert-success alert-dismissible fade show" role="alert">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>@endif
    @if (session('error'))<div class="alert alert-danger alert-dismissible fade show" role="alert">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>@endif

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Total Santri</div><div class="fs-3 fw-bold" style="color:#760d12">{{ number_format($totalSantri) }}</div></div></div></div>
        <div class="col-sm-6 col-xl-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Santri Aktif</div><div class="fs-3 fw-bold text-success">{{ number_format($santriAktif) }}</div></div></div></div>
        <div class="col-sm-6 col-xl-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body"><div class="text-muted small">Santri Tidak Aktif</div><div class="fs-3 fw-bold text-secondary">{{ number_format($totalSantri - $santriAktif) }}</div></div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form class="row g-3 align-items-end" method="GET" action="{{ route('santris.index') }}">
                <div class="col-12 col-lg-4"><label for="santri-search" class="form-label">Cari santri</label><input id="santri-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="NIM atau nama santri"></div>
                <div class="col-6 col-lg-2"><label for="santri-status" class="form-label">Status</label><select id="santri-status" name="status" class="form-select"><option value="">Semua</option><option value="Aktif" @selected(($filters['status'] ?? '') === 'Aktif')>Aktif</option><option value="Tidak Aktif" @selected(($filters['status'] ?? '') === 'Tidak Aktif')>Tidak Aktif</option></select></div>
                <div class="col-6 col-lg-3"><label for="santri-period" class="form-label">Periode</label><select id="santri-period" name="periode_sik_id" class="form-select"><option value="">Semua periode</option>@foreach ($periodes as $periode)<option value="{{ $periode->id }}" @selected((string) ($filters['periode_sik_id'] ?? '') === (string) $periode->id)>{{ $periode->nama_periode }}</option>@endforeach</select></div>
                <div class="col-8 col-lg-2"><label for="santri-group" class="form-label">Kelompok</label><select id="santri-group" name="kelompok_id" class="form-select"><option value="">Semua kelompok</option>@foreach ($kelompoks as $kelompok)<option value="{{ $kelompok->id }}" data-periode="{{ $kelompok->periode_sik_id }}" @selected((string) ($filters['kelompok_id'] ?? '') === (string) $kelompok->id)>{{ $kelompok->nama_kelompok }} · {{ $kelompok->periode?->nama_periode }}</option>@endforeach</select></div>
                <div class="col-4 col-lg-1 d-flex gap-2"><button class="btn btn-danger flex-grow-1" type="submit">Cari</button></div>
                @if (count(array_filter($filters, fn ($value) => filled($value))) > 0)<div class="col-12"><a href="{{ route('santris.index') }}" class="small">Hapus filter</a></div>@endif
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center gap-2"><h2 class="h5 fw-bold mb-0">Daftar Santri</h2><span class="small text-muted">{{ number_format($santris->total()) }} data</span></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead style="background:#fbf4f3;color:#760d12"><tr><th>No</th><th>NIM</th><th>Nama Santri</th><th>Program Studi</th><th>Kelompok</th><th>Periode</th><th>Status</th><th class="text-end">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($santris as $santri)
                        @php
                            $hasMembershipFilter = filled($filters['periode_sik_id'] ?? null) || filled($filters['kelompok_id'] ?? null);
                            $membership = $hasMembershipFilter
                                ? $santri->anggotaPeriode->first()
                                : $santri->anggotaPeriodeTerbaru;
                        @endphp
                        <tr>
                            <td>{{ $santris->firstItem() + $loop->index }}</td>
                            <td class="fw-semibold">{{ $santri->nomor_induk }}</td>
                            <td>{{ $santri->nama }}</td>
                            <td>{{ $santri->program_studi ?: '—' }}</td>
                            <td>{{ $membership?->kelompok?->nama_kelompok ?? 'Belum terdaftar' }}</td>
                            <td>{{ $membership?->periode?->nama_periode ?? '—' }}</td>
                            <td><span class="badge {{ $santri->status === 'Aktif' ? 'bg-success' : 'bg-secondary' }}">{{ $santri->status }}</span></td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-primary"
                                href="{{ route('santris.show', $santri) }}">Detail</a>

                                <a class="btn btn-sm btn-outline-warning"
                                href="{{ route('santris.edit', $santri) }}">Edit</a>
                            </td>
                    @empty
                        <tr><td colspan="8" class="text-center py-5"><div class="fw-semibold">Tidak ada data santri yang cocok</div><div class="text-muted">Ubah filter atau tambahkan santri baru.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($santris->hasPages())<div class="card-footer bg-white">{{ $santris->links() }}</div>@endif
    </div>
</div>

@pushOnce('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const periodeSelect = document.getElementById('santri-period');
        const kelompokSelect = document.getElementById('santri-group');

        if (!periodeSelect || !kelompokSelect) {
            return;
        }

        function sesuaikanKelompok() {
            const periodeTerpilih = periodeSelect.value;

            Array.from(kelompokSelect.options).forEach(function (option) {
                if (!option.value) {
                    return;
                }

                option.hidden = periodeTerpilih !== '' && option.dataset.periode !== periodeTerpilih;
                option.disabled = option.hidden;
            });

            const selected = kelompokSelect.options[kelompokSelect.selectedIndex];
            if (selected && selected.hidden) {
                kelompokSelect.value = '';
            }
        }

        periodeSelect.addEventListener('change', sesuaikanKelompok);
        sesuaikanKelompok();
    });
</script>
@endpushOnce
@endsection