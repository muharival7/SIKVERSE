@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="mb-4">
        <span class="text-uppercase fw-bold small" style="color:#760d12;letter-spacing:.14em">Data instruktur</span>
        <h1 class="h2 fw-bold mt-1">Tambah Instruktur</h1>
        <p class="text-muted">Lengkapi identitas instruktur. Kode instruktur dibuat otomatis oleh sistem.</p>
    </div>
    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
            <form action="{{ route('users.store') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Nama Lengkap</label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" type="text" name="name" value="{{ old('name') }}" maxlength="255" required autofocus>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="kode_instruktur">Kode Instruktur</label>
                        <input class="form-control" id="kode_instruktur" type="text" value="Dibuat otomatis (contoh: INS-0001)" readonly aria-readonly="true">
                        <div class="form-text">Kode akan dibuat otomatis saat data disimpan dan tidak dapat diubah.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control @error('email') is-invalid @enderror" id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255" required>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <p class="form-text mt-3">Sistem membuat password sementara dan meminta instruktur menggantinya saat pertama kali masuk.</p>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Simpan Instruktur</button>
                    <a class="btn btn-outline-secondary" href="{{ route('users.index') }}">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
