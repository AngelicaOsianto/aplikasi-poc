@extends('mahasiswa.layout')

@section('title', 'Tambah Mahasiswa')

@section('content')
<div class="card">
    <div class="card-header bg-primary text-white">Tambah Mahasiswa Baru</div>
    <div class="card-body">

        {{-- Tampilkan Error Validasi --}}
        @if($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>⚠️ Validasi Gagal!</strong>
                <ul class="mb-0 mt-2">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- Tampilkan Pesan Sukses/Error dari Controller --}}
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <form action="{{ route('mahasiswa.store') }}" method="POST">
            @csrf

            {{-- NIM --}}
            <div class="mb-3">
                <label class="form-label">NIM <span class="text-danger">*</span></label>
                <input type="text"
                       name="nim"
                       class="form-control @error('nim') is-invalid @enderror"
                       value="{{ old('nim') }}"
                       placeholder="Contoh: H0712023001"
                       required>
                <small class="text-muted">NIM mahasiswa (harus unik)</small>
                @error('nim') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            {{-- Nama Lengkap --}}
            <div class="mb-3">
                <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                <input type="text"
                       name="nama"
                       id="nama"
                       class="form-control @error('nama') is-invalid @enderror"
                       value="{{ old('nama') }}"
                       placeholder="Contoh: Budi Gunawan Yunus"
                       required>
                @error('nama') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            {{-- Fakultas & Angkatan (2 kolom) --}}
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Fakultas <span class="text-danger">*</span></label>
                    <select name="fakultas"
                            id="fakultas"
                            class="form-select @error('fakultas') is-invalid @enderror"
                            required>
                        <option value="">-- Pilih Fakultas --</option>
                        <option value="Teknik" {{ old('fakultas') == 'Teknik' ? 'selected' : '' }}>Teknik</option>
                        <option value="MIPA" {{ old('fakultas') == 'MIPA' ? 'selected' : '' }}>MIPA</option>
                        <option value="Kedokteran" {{ old('fakultas') == 'Kedokteran' ? 'selected' : '' }}>Kedokteran</option>
                        <option value="Kedokteran Gigi" {{ old('fakultas') == 'Kedokteran Gigi' ? 'selected' : '' }}>Kedokteran Gigi</option>
                        <option value="Hukum" {{ old('fakultas') == 'Hukum' ? 'selected' : '' }}>Hukum</option>
                        <option value="Ekonomi dan Bisnis" {{ old('fakultas') == 'Ekonomi dan Bisnis' ? 'selected' : '' }}>Ekonomi dan Bisnis</option>
                        <option value="Ilmu Sosial dan Ilmu Politik" {{ old('fakultas') == 'Ilmu Sosial dan Ilmu Politik' ? 'selected' : '' }}>FISIP</option>
                        <option value="Pertanian" {{ old('fakultas') == 'Pertanian' ? 'selected' : '' }}>Pertanian</option>
                        <option value="Kehutanan" {{ old('fakultas') == 'Kehutanan' ? 'selected' : '' }}>Kehutanan</option>
                        <option value="Kelautan dan Perikanan" {{ old('fakultas') == 'Kelautan dan Perikanan' ? 'selected' : '' }}>Kelautan dan Perikanan</option>
                        <option value="Farmasi" {{ old('fakultas') == 'Farmasi' ? 'selected' : '' }}>Farmasi</option>
                        <option value="Kesehatan Masyarakat" {{ old('fakultas') == 'Kesehatan Masyarakat' ? 'selected' : '' }}>Kesehatan Masyarakat</option>
                        <option value="Ilmu Budaya" {{ old('fakultas') == 'Ilmu Budaya' ? 'selected' : '' }}>Ilmu Budaya</option>
                        <option value="Vokasi" {{ old('fakultas') == 'Vokasi' ? 'selected' : '' }}>Vokasi</option>
                    </select>
                    @error('fakultas') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Angkatan <span class="text-danger">*</span></label>
                    <input type="number"
                           name="angkatan"
                           id="angkatan"
                           class="form-control @error('angkatan') is-invalid @enderror"
                           value="{{ old('angkatan', date('Y')) }}"
                           min="2000"
                           max="2099"
                           required>
                    <small class="text-muted">Contoh: 2023</small>
                    @error('angkatan') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            {{-- Email (Auto-generated) --}}
            <div class="mb-3">
                <label class="form-label">Email <span class="text-danger">*</span></label>
                <input type="email"
                       name="email"
                       id="email"
                       class="form-control @error('email') is-invalid @enderror"
                       value="{{ old('email') }}"
                       placeholder="Akan di-generate otomatis"
                       readonly
                       style="background-color: #f8f9fa;">
                <small class="text-muted text-primary">
                    ℹ️ Email akan di-generate otomatis berdasarkan Nama, Fakultas, dan Angkatan
                </small>
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            {{-- Status --}}
            <div class="mb-3">
                <label class="form-label">Status <span class="text-danger">*</span></label>
                <select name="status" class="form-select @error('status') is-invalid @enderror">
                    <option value="Aktif" {{ old('status', 'Aktif') == 'Aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="Non-Aktif" {{ old('status') == 'Non-Aktif' ? 'selected' : '' }}>Non-Aktif</option>
                    <option value="Lulus" {{ old('status') == 'Lulus' ? 'selected' : '' }}>Lulus</option>
                </select>
                @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            {{-- Unit / Fakultas (untuk Google Workspace OU) --}}
            <div class="mb-3">
                <label class="form-label">Organizational Unit (Google Workspace)</label>
                <input type="text"
                       name="org_unit"
                       class="form-control @error('org_unit') is-invalid @enderror"
                       value="{{ old('org_unit', '/Students') }}"
                       placeholder="/Students">
                <small class="text-muted">Default: /Students</small>
                @error('org_unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>

            {{-- Buttons --}}
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success">
                    💾 Simpan & Sinkron ke Google
                </button>
                <a href="{{ route('mahasiswa.index') }}" class="btn btn-secondary">
                    Batal
                </a>
            </div>
        </form>
    </div>
</div>

{{-- Script untuk auto-generate email preview --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    const namaInput = document.getElementById('nama');
    const fakultasInput = document.getElementById('fakultas');
    const angkatanInput = document.getElementById('angkatan');
    const emailInput = document.getElementById('email');

    function generateEmailPreview() {
        const nama = namaInput.value.trim();
        const fakultas = fakultasInput.value;
        const angkatan = angkatanInput.value;

        if (nama && fakultas && angkatan) {
            // Simple preview - backend akan generate yang lebih sophisticated
            const namaClean = nama.toLowerCase().replace(/[^a-z\s]/g, '').replace(/\s+/g, '');
            const tahun = angkatan.toString().substr(-2);

            // Map fakultas ke kode
            const kodeFakultasMap = {
                'Teknik': 'd',
                'MIPA': 's',
                'Kedokteran': 'k',
                'Kedokteran Gigi': 'kg',
                'Hukum': 'h',
                'Ekonomi dan Bisnis': 'e',
                'Ilmu Sosial dan Ilmu Politik': 'f',
                'Pertanian': 'p',
                'Kehutanan': 'kh',
                'Kelautan dan Perikanan': 'kp',
                'Farmasi': 'fa',
                'Kesehatan Masyarakat': 'km',
                'Ilmu Budaya': 'ib',
                'Vokasi': 'v'
            };

            const kodeFak = kodeFakultasMap[fakultas] || 'x';
            const emailPreview = `${namaClean}.${tahun}${kodeFak}@student.unhas.ac.id`;

            emailInput.value = emailPreview;
        } else {
            emailInput.value = '';
        }
    }

    // Event listeners
    namaInput.addEventListener('input', generateEmailPreview);
    fakultasInput.addEventListener('change', generateEmailPreview);
    angkatanInput.addEventListener('input', generateEmailPreview);

    // Initial generation if fields have values
    generateEmailPreview();
});
</script>
@endsection