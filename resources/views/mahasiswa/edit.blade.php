@extends('mahasiswa.layout')

@section('title', 'Edit Mahasiswa')

@section('content')
<div class="card shadow-sm">
    <div class="card-header bg-warning text-dark d-flex align-items-center">
        <i class="bi bi-pencil-square me-2"></i> Edit Data Mahasiswa
    </div>
    <div class="card-body">
        
        {{-- Tampilkan Error Validasi --}}
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show">
                <strong>️ Validasi Gagal!</strong>
                <ul class="mb-0 mt-2">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <form action="{{ route('mahasiswa.update', $mahasiswa) }}" method="POST">
            @csrf
            @method('PUT')
            
            {{-- ✅ EMAIL: Readonly tapi TETAP punya name="email" agar lolos validasi --}}
            <div class="mb-3">
                <label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control bg-light" 
                       value="{{ old('email', $mahasiswa->email) }}" required readonly>
                <small class="text-muted">Email tidak dapat diubah (batasan Google Workspace API).</small>
                @error('email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
            </div>

            <div class="mb-3">
                <label class="form-label">Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control @error('nama') is-invalid @enderror" 
                       value="{{ old('nama', $mahasiswa->nama) }}" required placeholder="Contoh: Budi Santoso">
                @error('nama') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="mb-3">
                <label class="form-label">Status *</label>
                <select name="status" class="form-select @error('status') is-invalid @enderror">
                    <option value="Aktif" {{ old('status', $mahasiswa->status) == 'Aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="Non-aktif" {{ old('status', $mahasiswa->status) == 'Non-aktif' ? 'selected' : '' }}>Non-aktif</option>
                </select>
                @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            <div class="mb-3">
                <label class="form-label">Unit / Fakultas</label>
                <input type="text" name="org_unit" class="form-control @error('org_unit') is-invalid @enderror" 
                       value="{{ old('org_unit', $mahasiswa->org_unit) }}" placeholder="/Fakultas Teknik">
                @error('org_unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <small class="text-muted">Format: /Nama Unit. Kosongkan jika OU belum dibuat di Google Admin.</small>
            </div>

            {{-- Info Sync Dinamis --}}
            <div class="alert alert-info mb-4">
                <i class="bi bi-info-circle"></i> 
                <strong>Info Sync:</strong> 
                @if($mahasiswa->google_user_id)
                    <span class="badge bg-success">✅ Tersinkron dengan Google Workspace</span>
                @else
                    <span class="badge bg-warning text-dark">⏳ Belum tersinkron (lokal saja)</span>
                @endif
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <a href="{{ route('mahasiswa.index') }}" class="btn btn-secondary">
                    <i class="bi bi-x-lg"></i> Batal
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Update & Sinkron ke Google
                </button>
            </div>
        </form>
    </div>
</div>
@endsection