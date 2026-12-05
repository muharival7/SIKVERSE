@php
    $uid = $isUpdate ? 'edit-'.$catatan->id : 'baru-'.$santri->id;
    $semesterValue = $formOld ? old('semester') : ($catatan?->semester);
    $tahunAjaranValue = $formOld ? old('tahun_ajaran', '2026/2027') : ($catatan?->tahun_ajaran ?? '2026/2027');
    $nilaiValue = $formOld ? old('nilai') : $catatan?->nilai;
@endphp

<form method="POST" action="{{ $isUpdate ? route('nilai.update', $catatan) : route('nilai.store') }}" class="nilai-entry-form {{ $isUpdate ? 'nilai-entry-form--edit' : 'nilai-entry-form--create' }}">
    @csrf
    @if ($isUpdate)
        @method('PUT')
        <input type="hidden" name="nilai_id" value="{{ $catatan->id }}">
    @endif
    <input type="hidden" name="santri_id" value="{{ $santri->id }}">
    <input type="hidden" name="jenis_nilai" value="Ujian">
    <input type="hidden" name="anggota_periode_sik_id" value="{{ $selectedAnggotaId }}" data-anggota-hidden="{{ $santri->id }}">

    <div class="nilai-form-grid">
        <div class="nilai-field nilai-field--jenis">
            <label class="form-label" for="jenis-{{ $uid }}">Jenis Penilaian</label>
            <div class="nilai-fixed-value" id="jenis-{{ $uid }}">
                <span class="nilai-fixed-badge">Ujian</span>
            </div>
            <div class="form-text">Halaman ini hanya mencatat nilai ujian.</div>
            @if ($formOld)
                @error('jenis_nilai')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @endif
        </div>

        <div class="nilai-field nilai-field--semester">
            <label class="form-label" for="semester-{{ $uid }}">Semester</label>
            <input class="form-control @if ($formOld && $errors->has('semester')) is-invalid @endif" id="semester-{{ $uid }}" name="semester" value="{{ $semesterValue }}" maxlength="50" required>
            @if ($formOld)
                @error('semester')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @endif
        </div>

        <div class="nilai-field nilai-field--tahun">
            <label class="form-label" for="tahun-{{ $uid }}">Tahun Ajaran</label>
            <input class="form-control @if ($formOld && $errors->has('tahun_ajaran')) is-invalid @endif" id="tahun-{{ $uid }}" name="tahun_ajaran" value="{{ $tahunAjaranValue }}" maxlength="20" placeholder="2026/2027" required>
            @if ($formOld)
                @error('tahun_ajaran')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @endif
        </div>

        <div class="nilai-field nilai-field--nilai">
            <label class="form-label" for="nilai-{{ $uid }}">Nilai (0–100)</label>
            <input class="form-control @if ($formOld && $errors->has('nilai')) is-invalid @endif" id="nilai-{{ $uid }}" type="number" name="nilai" min="0" max="100" step="0.01" value="{{ $nilaiValue }}" required>
            @if ($formOld)
                @error('nilai')<div class="invalid-feedback">{{ $message }}</div>@enderror
            @endif
        </div>
    </div>

    <div class="nilai-form-footer">
        <button class="btn btn-primary" type="submit">{{ $isUpdate ? 'Simpan Perubahan' : 'Simpan Nilai Ujian' }}</button>
    </div>
</form>
