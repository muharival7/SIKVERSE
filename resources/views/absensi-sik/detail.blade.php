@extends('layouts.app')

@push('styles')
    <link rel="stylesheet" href="{{ asset('Css/absensi.css') }}?v={{ filemtime(public_path('Css/absensi.css')) }}">
@endpush

@section('content')
<div class="container-fluid py-4 px-4 sik-attendance-page">
    <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <span class="attendance-kicker">DETAIL KEHADIRAN</span>
            <h1 class="h2 fw-bold mb-1">Detail Kehadiran — {{ $anggotaPeriodeSik->santri?->nama ?? 'Santri' }}</h1>
            <p class="text-muted mb-0">
                NIM: {{ $anggotaPeriodeSik->santri?->nomor_induk ?? '—' }}
                · Kelompok: {{ $anggotaPeriodeSik->kelompok?->nama_kelompok ?? '—' }}
                · Periode: {{ $anggotaPeriodeSik->periode?->nama_periode ?? '—' }}
            </p>
        </div>
        <a class="btn btn-outline-secondary" href="{{ route('absensi-sik.index', $backQuery) }}">Kembali ke daftar</a>
    </header>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h2 class="h5 fw-bold mb-0">Identitas Santri</h2>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-sm-6 col-lg-3">
                    <div class="text-muted small">NIM</div>
                    <div class="fw-semibold">{{ $anggotaPeriodeSik->santri?->nomor_induk ?? '—' }}</div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="text-muted small">Nama santri</div>
                    <div class="fw-semibold">{{ $anggotaPeriodeSik->santri?->nama ?? '—' }}</div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="text-muted small">Kelompok</div>
                    <div class="fw-semibold">{{ $anggotaPeriodeSik->kelompok?->nama_kelompok ?? '—' }}</div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="text-muted small">Periode SIK</div>
                    <div class="fw-semibold">{{ $anggotaPeriodeSik->periode?->nama_periode ?? '—' }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ([
            ['Total Pertemuan', $metric['total_pertemuan']],
            ['Hadir', $metric['jumlah_hadir']],
            ['Izin', $metric['jumlah_izin']],
            ['Sakit', $metric['jumlah_sakit']],
            ['Alpa', $metric['jumlah_alpha']],
            ['Persentase', $persentaseDisplay],
        ] as [$label, $value])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body">
                        <div class="text-muted small">{{ $label }}</div>
                        <div class="fs-4 fw-bold" style="color:#760d12">
                            {{ is_numeric($value) ? number_format($value) : $value }}
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="small text-muted mb-4">
        Total dan persentase mengikuti aturan rekap SIKVERSE: hanya pertemuan berstatus Terlaksana yang dihitung,
        dengan ambang {{ number_format($minimumPercentage, 2, ',', '.') }}%.
    </p>

    <section class="attendance-table-card card border-0 shadow-sm" aria-labelledby="attendance-history-title">
        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 class="h5 fw-bold mb-0" id="attendance-history-title">Riwayat Kehadiran</h2>
                <p class="small text-muted mb-0">Seluruh catatan absensi santri ini, diurutkan berdasarkan tanggal pertemuan.</p>
            </div>
            <span class="badge text-bg-light border">{{ number_format($riwayat->count()) }} catatan</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Pertemuan</th>
                        <th>Kegiatan</th>
                        <th>Tanggal</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($riwayat as $item)
                        @php
                            $pertemuan = $item->pertemuan;
                            $dapatDiubah = $pertemuan && in_array($pertemuan->id, $completablePertemuanIds, true);
                            $badgeStatus = match ($item->status) {
                                'Hadir' => 'text-bg-success',
                                'Izin' => 'text-bg-info',
                                'Sakit' => 'text-bg-warning',
                                'Alpha' => 'text-bg-danger',
                                default => 'text-bg-secondary',
                            };
                        @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td class="text-nowrap">
                                Ke-{{ $pertemuan?->pertemuan_ke ?? '—' }}
                                <div class="small text-muted mt-1">Status pertemuan: {{ $pertemuan?->status ?? '—' }}</div>
                                @if ($pertemuan && $pertemuan->status === 'Terjadwal' && $dapatDiubah)
                                    <form action="{{ route('absensi-sik.pertemuan.selesai', $pertemuan) }}" method="POST" class="mt-1">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success" type="submit">Tandai Selesai</button>
                                    </form>
                                @endif
                            </td>
                            <td>{{ $pertemuan?->kegiatan?->nama_kegiatan ?? 'Kegiatan SIK' }}</td>
                            <td class="text-nowrap">
                                {{ $pertemuan?->tanggal?->format('d/m/Y') ?? '—' }}
                                @if ($pertemuan && $dapatDiubah && $pertemuan->status !== 'Dibatalkan')
                                    @php
                                        $tanggalKelompok = $pertemuan->kelompokHost ?? $pertemuan->kegiatan?->kelompok;
                                        $tanggalPeriode = $pertemuan->kegiatan?->periode ?? $tanggalKelompok?->periode;
                                    @endphp
                                    <details class="attendance-date-change mt-1">
                                        <summary>Ubah Tanggal Pertemuan</summary>
                                        <form action="{{ route('absensi-sik.pertemuan.ubah-tanggal', $pertemuan) }}" method="POST" class="mt-2">
                                            @csrf
                                            @if ($tanggalKelompok)
                                                <input type="hidden" name="kelompok_id" value="{{ $tanggalKelompok->id }}">
                                            @endif
                                            @if ($tanggalPeriode)
                                                <input type="hidden" name="periode_sik_id" value="{{ $tanggalPeriode->id }}">
                                            @endif
                                            <div class="small text-muted mb-1">Tanggal saat ini: {{ $pertemuan->tanggal->format('d/m/Y') }}</div>
                                            <label class="visually-hidden" for="tanggal-baru-{{ $item->id }}">Tanggal baru pertemuan</label>
                                            <input class="form-control form-control-sm" id="tanggal-baru-{{ $item->id }}" type="date" name="tanggal_baru" value="{{ old('tanggal_baru', $pertemuan->tanggal->toDateString()) }}" required>
                                            <div class="form-check mt-1">
                                                <input class="form-check-input" type="checkbox" name="konfirmasi" value="1" id="konfirmasi-tanggal-{{ $item->id }}" required>
                                                <label class="form-check-label small" for="konfirmasi-tanggal-{{ $item->id }}">Saya yakin mengubah tanggal pertemuan ini</label>
                                            </div>
                                            <div class="d-flex gap-1 mt-2">
                                                <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
                                                <button class="btn btn-sm btn-outline-secondary" type="button" onclick="this.closest('details').open = false">Batal</button>
                                            </div>
                                            <div class="form-text mt-1">Tanggal baru tidak mengubah nomor pertemuan maupun catatan absensi.</div>
                                        </form>
                                    </details>
                                @endif
                            </td>
                            <td class="attendance-edit-cell">
                                @if ($dapatDiubah && $pertemuan?->status !== 'Dibatalkan')
                                    <form action="{{ route('absensi-sik.update', $item) }}" method="POST" class="attendance-edit-form">
                                        @csrf @method('PUT')
                                        <div class="d-flex gap-2">
                                            <select class="form-select form-select-sm" name="status" aria-label="Status kehadiran">@foreach (['Hadir', 'Izin', 'Sakit', 'Alpha', 'Tidak Lengkap'] as $status)<option value="{{ $status }}" @selected($item->status === $status)>{{ $status }}</option>@endforeach</select>
                                            <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
                                        </div>
                                        <details class="attendance-edit-details"><summary>Ubah waktu / keterangan</summary>
                                            <div class="row g-2 mt-1">
                                                <div class="col-6"><label class="form-label small" for="in-{{ $item->id }}">Masuk</label><input class="form-control form-control-sm" id="in-{{ $item->id }}" type="time" name="waktu_masuk" value="{{ $item->waktu_masuk ? substr($item->waktu_masuk, 0, 5) : '' }}"></div>
                                                <div class="col-6"><label class="form-label small" for="out-{{ $item->id }}">Pulang</label><input class="form-control form-control-sm" id="out-{{ $item->id }}" type="time" name="waktu_pulang" value="{{ $item->waktu_pulang ? substr($item->waktu_pulang, 0, 5) : '' }}"></div>
                                                <div class="col-12"><label class="form-label small" for="note-{{ $item->id }}">Keterangan</label><input class="form-control form-control-sm" id="note-{{ $item->id }}" name="keterangan" value="{{ $item->keterangan }}"></div>
                                                <div class="col-12"><label class="form-label small" for="reason-{{ $item->id }}">Alasan perubahan</label><input class="form-control form-control-sm" id="reason-{{ $item->id }}" name="alasan_perubahan"></div>
                                            </div>
                                        </details>
                                    </form>
                                @else
                                    <span class="badge rounded-pill {{ $badgeStatus }}">{{ $item->status }}</span>
                                    <div class="small text-muted mt-1">Hanya baca</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-5">Belum ada riwayat absensi untuk santri ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
