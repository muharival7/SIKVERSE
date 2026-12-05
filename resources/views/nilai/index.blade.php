@extends('layouts.app')

@push('styles')
<link rel="stylesheet" href="{{ asset('Css/nilai.css') }}?v={{ filemtime(public_path('Css/nilai.css')) }}">
@endpush

@section('content')
<div class="container-fluid py-4 nilai-page">
    <div class="nilai-header">
        <div>
            <span class="nilai-eyebrow">SIKVERSE · Akademik</span>
            <h1 class="h3 fw-bold mb-1">Kelayakan Ujian Santri</h1>
            <p class="text-muted mb-0">
                Catat dan perbarui nilai ujian santri. Kelayakan dihitung dari kehadiran pada pertemuan Terlaksana
                di kelompok yang Anda ampu. Batas kehadiran: {{ number_format($minimumPercentage, 1, ',', '.') }}%.
            </p>
        </div>
    </div>

    <form class="card border-0 shadow-sm nilai-filter-card mb-4" method="GET" action="{{ route('nilai.index') }}">
        <div class="card-body">
            <div class="nilai-filter">
                <div class="nilai-filter-field">
                    <label class="form-label" for="nilai-search">Cari santri</label>
                    <input class="form-control" id="nilai-search" type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau NIM santri">
                    <div class="form-text">Cari berdasarkan nama atau NIM.</div>
                </div>
                <div class="nilai-filter-field">
                    <x-kelompok-multiselect
                        :kelompoks="$kelompoks"
                        :selected-groups="$selectedGroupIds"
                        id="nilai-group"
                        label="Kelompok tanggung jawab"
                        helper="Pilih satu atau beberapa kelompok."
                        :allow-all="false"
                        empty-label="Kelompok saya"
                        empty-badge="Aktif"
                        empty-helper="Hanya kelompok aktif tanggung jawab Anda."
                    />
                </div>
                <div class="nilai-filter-actions">
                    <button class="btn btn-primary" type="submit">Terapkan</button>
                    @if ($search !== '' || $selectedGroupIds !== [])
                        <a class="btn btn-outline-secondary" href="{{ route('nilai.index') }}">Reset</a>
                    @endif
                </div>
            </div>
        </div>
    </form>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @forelse ($santris as $santri)
        @php
            $candidates = collect($santri->anggota_periode_nilai_candidates ?? []);
            $selectedAnggotaId = filled($santri->anggota_periode_nilai_id)
                ? (int) $santri->anggota_periode_nilai_id
                : null;
            $selectedCandidate = $selectedAnggotaId ? $candidates->firstWhere('id', $selectedAnggotaId) : null;
            $eligibilitasUjian = $selectedCandidate['exam_eligibility']
                ?? ($santri->exam_eligibility ?? ['eligible' => false, 'alasan' => 'Kelayakan ujian belum dapat dihitung.']);
            $metrik = $eligibilitasUjian['metric'] ?? null;
            $persentase = $metrik['persentase'] ?? null;
            $persentaseDisplay = $persentase === null
                ? '—'
                : number_format((float) $persentase, 2, ',', '.').'%';
            $candidatePayload = $candidates->values();
            $isAmbiguous = $candidates->count() > 1;
            $examRecords = $santri->nilai->where('jenis_nilai', 'Ujian');
            $oldNilaiId = old('nilai_id');
            $hasCreateError = (string) old('santri_id') === (string) $santri->id && blank($oldNilaiId);
            $formAnggotaId = filled(old('anggota_periode_sik_id'))
                ? old('anggota_periode_sik_id')
                : $selectedAnggotaId;
        @endphp
        <section class="card border-0 shadow-sm nilai-student-card mb-4">
            <div class="card-body">
                <div class="nilai-student-head">
                    <div class="nilai-student-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($santri->nama, 0, 1)) }}</div>
                    <div class="nilai-student-identity">
                        <h2 class="h5 fw-bold mb-0">{{ $santri->nama }}</h2>
                        <div class="nilai-student-meta">
                            <span class="nilai-meta-chip">
                                <span class="nilai-meta-label">NIM</span>
                                <span>{{ $santri->nomor_induk }}</span>
                            </span>
                            <span class="nilai-meta-chip">
                                <span class="nilai-meta-label">Konteks periode</span>
                                <span class="nilai-konteks-label" data-santri="{{ $santri->id }}">
                                    @if ($selectedCandidate)
                                        {{ $selectedCandidate['label'] ?? 'Periode · Kelompok' }}
                                    @elseif ($isAmbiguous)
                                        Pilih konteks periode/kelompok
                                    @else
                                        Tidak ada konteks aktif
                                    @endif
                                </span>
                            </span>
                        </div>
                    </div>
                    <span class="badge nilai-eligibility {{ ($eligibilitasUjian['eligible'] ?? false) ? 'bg-success' : 'bg-secondary' }}" data-eligibility-badge="{{ $santri->id }}">
                        Kelayakan ujian: {{ ($eligibilitasUjian['eligible'] ?? false) ? 'Memenuhi' : 'Tidak Memenuhi' }}
                    </span>
                </div>

                <div class="small text-muted mt-2" data-eligibility-reason="{{ $santri->id }}">
                    {{ $eligibilitasUjian['alasan'] ?? 'Kelayakan ujian belum dapat dihitung.' }}
                </div>

                @if ($candidates->isEmpty())
                    <div class="alert alert-warning mt-3 mb-0">Santri ini tidak memiliki konteks keanggotaan aktif yang dapat dievaluasi.</div>
                @elseif ($isAmbiguous)
                    <div class="nilai-field nilai-field--konteks mt-3">
                        <label class="form-label" for="konteks-{{ $santri->id }}">Konteks periode/kelompok</label>
                        <select class="form-select" id="konteks-{{ $santri->id }}" data-anggota-context="{{ $santri->id }}" data-candidates='@json($candidatePayload)'>
                            <option value="">Pilih konteks periode/kelompok</option>
                            @foreach ($candidates as $candidate)
                                <option value="{{ $candidate['id'] }}" @selected((string) $formAnggotaId === (string) $candidate['id'])>
                                    {{ $candidate['label'] ?? 'Periode · Kelompok' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text">Kelayakan dan rincian kehadiran mengikuti konteks yang dipilih.</div>
                    </div>
                @endif

                <div class="nilai-section-title">Rincian kehadiran</div>
                <div class="row g-2" data-anggota-metric="{{ $santri->id }}">
                    <div class="col-6 col-lg-3">
                        <div class="nilai-metric-tile">
                            <span class="nilai-metric-label">Hadir</span>
                            <span class="nilai-metric-value" data-metric-hadir="{{ $santri->id }}">{{ $metrik['jumlah_hadir'] ?? '—' }}</span>
                            <span class="nilai-metric-caption">pertemuan</span>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="nilai-metric-tile">
                            <span class="nilai-metric-label">Pertemuan Terlaksana</span>
                            <span class="nilai-metric-value" data-metric-total="{{ $santri->id }}">{{ $metrik['total_pertemuan'] ?? '—' }}</span>
                            <span class="nilai-metric-caption">pertemuan</span>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="nilai-metric-tile">
                            <span class="nilai-metric-label">Persentase kehadiran</span>
                            <span class="nilai-metric-value" data-metric-persentase="{{ $santri->id }}">{{ $persentaseDisplay }}</span>
                            <span class="nilai-metric-caption" data-metric-status="{{ $santri->id }}">{{ $metrik['status'] ?? 'Belum tersedia' }}</span>
                        </div>
                    </div>
                    <div class="col-6 col-lg-3">
                        <div class="nilai-metric-tile nilai-metric-tile--batas">
                            <span class="nilai-metric-label">Batas kehadiran</span>
                            <span class="nilai-metric-value">{{ number_format($minimumPercentage, 1, ',', '.') }}%</span>
                            <span class="nilai-metric-caption">syarat mengikuti ujian</span>
                        </div>
                    </div>
                </div>

                <div class="nilai-section-title">Nilai Ujian</div>
                @forelse ($examRecords as $catatan)
                    <div class="nilai-readonly-entry">
                        <div class="nilai-readonly-main">
                            <div class="fw-semibold">Nilai Ujian</div>
                            <div class="small text-muted">
                                Semester {{ $catatan->semester }}
                                · Tahun ajaran {{ $catatan->tahun_ajaran }}
                            </div>
                            @if (filled($catatan->keterangan))
                                <div class="small text-muted mt-1">{{ $catatan->keterangan }}</div>
                            @endif
                        </div>
                        <div class="nilai-readonly-score">
                            <span class="fs-5 fw-bold">{{ number_format((float) $catatan->nilai, 2, ',', '.') }}</span>
                            <span class="small text-muted d-block">Nilai</span>
                        </div>
                    </div>

                    <details class="nilai-edit-details" @if ((string) $oldNilaiId === (string) $catatan->id) open @endif>
                        <summary>Ubah nilai ujian</summary>
                        @include('nilai.partials.form', [
                            'isUpdate' => true,
                            'catatan' => $catatan,
                            'santri' => $santri,
                            'formOld' => (string) $oldNilaiId === (string) $catatan->id,
                            'selectedAnggotaId' => $formAnggotaId,
                        ])
                    </details>
                @empty
                    <p class="text-muted mb-0">Belum ada nilai ujian yang tercatat.</p>
                @endforelse

                <details class="nilai-add-details" @if ($hasCreateError) open @endif>
                    <summary>Tambah Nilai Ujian</summary>
                    @include('nilai.partials.form', [
                        'isUpdate' => false,
                        'catatan' => null,
                        'santri' => $santri,
                        'formOld' => $hasCreateError,
                        'selectedAnggotaId' => $formAnggotaId,
                    ])
                </details>
            </div>
        </section>
    @empty
        <div class="alert alert-info nilai-empty">Belum ada santri aktif dalam kelompok yang Anda ampu.</div>
    @endforelse
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const formatNumber = function (value) {
        if (value === null || value === undefined || value === '') return '—';
        return new Intl.NumberFormat('id-ID').format(value);
    };

    const formatPercentage = function (value) {
        if (value === null || value === undefined || value === '') return '—';
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(value) + '%';
    };

    const updateEligibilityUi = function (santriId, field) {
        let candidates = [];
        try { candidates = JSON.parse(field.dataset.candidates || '[]'); } catch (e) { candidates = []; }
        const selected = candidates.find(c => String(c.id) === String(field.value));
        const badge = document.querySelector('[data-eligibility-badge="' + santriId + '"]');
        const reason = document.querySelector('[data-eligibility-reason="' + santriId + '"]');
        const label = document.querySelector('.nilai-konteks-label[data-santri="' + santriId + '"]');
        const hadir = document.querySelector('[data-metric-hadir="' + santriId + '"]');
        const total = document.querySelector('[data-metric-total="' + santriId + '"]');
        const persentase = document.querySelector('[data-metric-persentase="' + santriId + '"]');
        const status = document.querySelector('[data-metric-status="' + santriId + '"]');

        document.querySelectorAll('[data-anggota-hidden="' + santriId + '"]').forEach(function (hidden) {
            hidden.value = field.value;
        });

        if (label) label.textContent = selected ? (selected.label || 'Konteks terpilih') : 'Pilih konteks periode/kelompok';
        if (!badge || !reason) return;

        if (!selected) {
            badge.classList.remove('bg-success');
            badge.classList.add('bg-secondary');
            badge.textContent = 'Kelayakan ujian: Tidak Memenuhi';
            reason.textContent = 'Pilih konteks periode/kelompok santri terlebih dahulu untuk mengevaluasi kelayakan ujian.';
            if (hadir) hadir.textContent = '—';
            if (total) total.textContent = '—';
            if (persentase) persentase.textContent = '—';
            if (status) status.textContent = 'Belum tersedia';
            return;
        }

        const eligibility = selected.exam_eligibility || {};
        const metric = eligibility.metric || {};
        const eligible = !!eligibility.eligible;
        badge.classList.toggle('bg-success', eligible);
        badge.classList.toggle('bg-secondary', !eligible);
        badge.textContent = 'Kelayakan ujian: ' + (eligible ? 'Memenuhi' : 'Tidak Memenuhi');
        reason.textContent = eligibility.alasan || '';

        if (hadir) hadir.textContent = formatNumber(metric.jumlah_hadir);
        if (total) total.textContent = formatNumber(metric.total_pertemuan);
        if (persentase) persentase.textContent = formatPercentage(metric.persentase);
        if (status) status.textContent = metric.status || 'Belum tersedia';
    };

    document.querySelectorAll('select[data-anggota-context]').forEach(function (field) {
        field.addEventListener('change', function () {
            const santriId = field.dataset.anggotaContext;

            document.querySelectorAll('select[data-anggota-context="' + santriId + '"]').forEach(function (other) {
                if (other === field) return;
                const hasValue = Array.from(other.options).some(function (option) {
                    return String(option.value) === String(field.value);
                });
                if (hasValue) {
                    other.value = field.value;
                }
            });

            updateEligibilityUi(santriId, field);
        });
    });
});
</script>
@endpush
