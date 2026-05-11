@extends('mahasiswa.index')

@section('content')
<div class="card">
    <div class="card-header bg-warning text-dark">✏️ Edit Mahasiswa</div>
    <div class="card-body">
        <form action="{{ route('mahasiswa.update', $mahasiswa) }}" method="POST">
            @csrf @method('PUT')
            <div class="mb-3">
                <label>Email *</label>
                <input type="email" name="email" class="form-control" value="{{ old('email', $mahasiswa->email) }}" required>
                @error('email') <small class="text-danger">{{ $message }}</small> @enderror
            </div>
            <div class="mb-3">
                <label>Nama Lengkap *</label>
                <input type="text" name="nama" class="form-control" value="{{ old('nama', $mahasiswa->nama) }}" required>
            </div>
            <div class="mb-3">
                <label>Status *</label>
                <select name="status" class="form-select">
                    <option value="Aktif" {{ old('status', $mahasiswa->status) == 'Aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="Non-aktif" {{ old('status', $mahasiswa->status) == 'Non-aktif' ? 'selected' : '' }}>Non-aktif</option>
                </select>
            </div>
            <div class="mb-3">
                <label>Unit / Fakultas</label>
                <input type="text" name="org_unit" class="form-control" value="{{ old('org_unit', $mahasiswa->org_unit) }}" placeholder="/Fakultas Teknik">
            </div>
            <button type="submit" class="btn btn-primary">🔄 Update Lokal</button>
            <a href="{{ route('mahasiswa.index') }}" class="btn btn-secondary">Kembali</a>
        </form>
    </div>
</div>
@endsection