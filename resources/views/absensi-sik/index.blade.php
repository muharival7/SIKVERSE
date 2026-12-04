@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('Css/absensi.css') }}?v={{ filemtime(public_path('Css/absensi.css')) }}">
@endpush

@section('content')
<div class="container-fluid py-4 px-4 sik-attendance-page">
    <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <span class="attendance-kicker">KEHADIRAN SIK</span>
            <h1 class="h2 fw-bold mb-1">Absensi Santri</h1>
            <p class="text-muted mb-0">Satu baris per santri. Buka Detail Kehadiran untuk melihat seluruh riwayat pertemuan dan memperbarui status.</p>
        </div>
        <span class="attendance-count">{{ number_format($daftarKehadiran->total()) }} santri</span>
    </header>

    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form class="attendance-filter card shadow-sm mb-3" method="GET" action="{{ route('absensi-sik.index') }}">
        <div class="attendance-filter-field">
            <label class="form-label small fw-semibold mb-1" for="attendance-search">Cari santri</label>
            <input class="form-control" id="attendance-search" type="search" name="q" value="{{ $search }}" placeholder="Nama atau NIM santri">
            <div class="form-text">Pencarian berlaku bersama periode dan kelompok.</div>
        </div>
        <div class="attendance-filter-field">
            <label class="form-label small fw-semibold mb-1" for="attendance-periode">Periode SIK</label>
            <select class="form-select" id="attendance-periode" name="periode_sik_id">
                <option value="">Semua periode</option>
                @foreach ($periodes as $periode)
                    <option value="{{ $periode->id }}" @selected((string) $selectedPeriodeId === (string) $periode->id)>{{ $periode->nama_periode }} · {{ $periode->tahun }}</option>
                @endforeach
            </select>
            <div class="form-text">Menentukan daftar kelompok yang tersedia.</div>
        </div>
        <x-kelompok-multiselect
            class="attendance-filter-field"
            :kelompoks="$kelompoks"
            :selected-groups="$selectedGroupIds"
            id="attendance-group"
            helper="Centang satu atau beberapa kelompok."
        />
        <div class="attendance-filter-actions">
            <button class="btn btn-primary" type="submit">Terapkan</button>
            @if ($search !== '' || $selectedPeriodeId !== null || $selectedGroupIds !== [])
                <a class="btn btn-outline-secondary" href="{{ route('absensi-sik.index') }}">Reset</a>
            @endif
        </div>
    </form>

    @if ($search !== '')
        <section class="card border-0 shadow-sm mb-4" aria-labelledby="found-santri-title">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h5 fw-bold mb-0" id="found-santri-title">Santri Ditemukan</h2>
                    <p class="text-muted small mb-0">Hasil pencarian untuk "{{ $search }}". Status "Belum ada catatan" bersifat informasi dan tidak otomatis mencatat kehadiran.</p>
                </div>
                <span class="badge text-bg-light border">{{ number_format($foundSantri->count()) }} santri</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>NIM</th>
                            <th>Nama Santri</th>
                            <th>Kelompok</th>
                            <th>Periode</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($foundSantri as $member)
                            <tr>
                                <td class="text-nowrap">{{ $member->santri?->nomor_induk ?? '—' }}</td>
                                <td><strong>{{ $member->santri?->nama ?? '—' }}</strong></td>
                                <td>{{ $member->kelompok?->nama_kelompok ?? '—' }}</td>
                                <td>{{ $member->periode?->nama_periode ?? '—' }}</td>
                                <td><span class="badge text-bg-warning">Belum ada catatan</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">Santri tidak ditemukan atau tidak sesuai filter yang dipilih.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white">
                <p class="small text-muted mb-0">Bagian ini menampilkan santri yang cocok dengan pencarian tetapi belum memiliki catatan absensi. Untuk mencatat kehadiran, gunakan form "Catat absensi manual" dan simpan secara manual.</p>
            </div>
        </section>
    @endif

    <details class="attendance-manual card border-0 shadow-sm mb-4" @if ($errors->hasAny(['pertemuan_id', 'anggota_periode_sik_id', 'status', 'waktu_masuk', 'waktu_pulang', 'keterangan'])) open @endif>
        <summary><span>Catat absensi manual</span><span class="attendance-summary-note">Pilih pertemuan dan santri untuk membuat catatan baru</span></summary>
        <div class="card-body">
            <form action="{{ route('absensi-sik.store') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-lg-4"><label class="form-label" for="pertemuan_id">Pertemuan</label><select class="form-select @error('pertemuan_id') is-invalid @enderror" id="pertemuan_id" name="pertemuan_id" required><option value="">Pilih pertemuan</option>@foreach ($pertemuan as $item)<option value="{{ $item->id }}" @selected((string) old('pertemuan_id') === (string) $item->id)>{{ $item->kegiatan?->nama_kegiatan }} · ke-{{ $item->pertemuan_ke }} · {{ $item->tanggal?->format('d/m/Y') }}</option>@endforeach</select>@error('pertemuan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <p class="form-text mt-1">Tanggal kehadiran otomatis mengikuti tanggal Pertemuan yang dipilih. Untuk mengubah tanggal pertemuan yang sudah memiliki catatan absensi, gunakan menu “Ubah Tanggal Pertemuan” pada daftar kehadiran.</p>
                    </div>
                    <div class="col-lg-4"><label class="form-label" for="anggota_periode_sik_id">Santri</label><select class="form-select @error('anggota_periode_sik_id') is-invalid @enderror" id="anggota_periode_sik_id" name="anggota_periode_sik_id" required><option value="">Pilih santri</option>@foreach ($anggota as $member)<option value="{{ $member->id }}" @selected((string) old('anggota_periode_sik_id') === (string) $member->id)>{{ $member->santri?->nama }} · {{ $member->santri?->nomor_induk }} / {{ $member->kelompok?->nama_kelompok }}</option>@endforeach</select>@error('anggota_periode_sik_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-lg-4"><label class="form-label" for="new_status">Status</label><select class="form-select @error('status') is-invalid @enderror" id="new_status" name="status" required>@foreach (['Hadir', 'Izin', 'Sakit', 'Alpha', 'Tidak Lengkap'] as $status)<option value="{{ $status }}" @selected(old('status', 'Hadir') === $status)>{{ $status }}</option>@endforeach</select>@error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="waktu_masuk">Waktu masuk</label><input class="form-control @error('waktu_masuk') is-invalid @enderror" type="time" id="waktu_masuk" name="waktu_masuk" value="{{ old('waktu_masuk') }}">@error('waktu_masuk')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="waktu_pulang">Waktu pulang</label><input class="form-control @error('waktu_pulang') is-invalid @enderror" type="time" id="waktu_pulang" name="waktu_pulang" value="{{ old('waktu_pulang') }}">@error('waktu_pulang')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label" for="keterangan">Keterangan</label><input class="form-control @error('keterangan') is-invalid @enderror" id="keterangan" name="keterangan" value="{{ old('keterangan') }}">@error('keterangan')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                </div>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3"><p class="form-text mb-0">Pencatatan fingerprint belum terhubung; catatan ini disimpan sebagai absensi manual.</p><button class="btn btn-primary" type="submit">Simpan Absensi</button></div>
            </form>
        </div>
    </details>

    @php
        $detailFilters = array_filter([
            'periode_sik_id' => $selectedPeriodeId,
            'q' => $search !== '' ? $search : null,
            'kelompok_id' => $selectedGroupIds === [] ? null : $selectedGroupIds,
        ], fn ($value): bool => $value !== null);
    @endphp

    <section class="attendance-table-card card border-0 shadow-sm" aria-labelledby="attendance-table-title">
        <div class="card-header bg-white py-3"><h2 class="h5 fw-bold mb-0" id="attendance-table-title">Daftar Kehadiran</h2></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>No</th><th>NIM</th><th>Nama Santri</th><th>Kelompok</th><th>Total Pertemuan</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftarKehadiran as $member)
                        <tr>
                            <td>{{ $daftarKehadiran->firstItem() + $loop->index }}</td>
                            <td class="text-nowrap">{{ $member->santri?->nomor_induk ?? '—' }}</td>
                            <td><strong>{{ $member->santri?->nama ?? '—' }}</strong></td>
                            <td>
                                <span class="text-nowrap">{{ $member->kelompok?->nama_kelompok ?? '—' }}</span>
                                <div class="small text-muted mt-1">{{ $member->periode?->nama_periode ?? 'Periode tidak diketahui' }}</div>
                            </td>
                            <td class="text-nowrap">
                                <span class="fw-semibold">{{ number_format($totalPertemuan[$member->id] ?? 0) }}</span>
                                <div class="small text-muted mt-1">pertemuan Terlaksana</div>
                            </td>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('absensi-sik.detail', array_merge(['anggotaPeriodeSik' => $member->id], $detailFilters)) }}">Detail Kehadiran</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Belum ada santri yang sesuai dengan pencarian, periode, dan kelompok yang dipilih.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($daftarKehadiran->hasPages())<div class="card-footer bg-white">{{ $daftarKehadiran->links() }}</div>@endif
    </section>
</div>
@endsection
