<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Mahasiswa - KP Integration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .card { border-radius: 15px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1); }
        .badge-status { padding: 6px 12px; border-radius: 20px; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h4 class="mb-0">Database Mahasiswa dan Dosen</h4>
            <span class="badge bg-light text-dark">{{ $mahasiswas->total() }} Total Data</span>
        </div>
        
        <div class="card-body">
            <!-- Form Search & Filter -->
            <form method="GET" class="row g-3 mb-4">
                <div class="col-md-6">
                    <input type="text" name="search" class="form-control" placeholder=" Cari nama, email, atau unit..." value="{{ request('search') }}">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="">Semua Status</option>
                        <option value="Aktif" {{ request('status') == 'Aktif' ? 'selected' : '' }}>Aktif</option>
                        <option value="Non-aktif" {{ request('status') == 'Non-aktif' ? 'selected' : '' }}>Non-aktif</option>
                    </select>
                </div>
                <div class="col-md-3 d-grid">
                    <button type="submit" class="btn btn-primary">Filter</button>
                </div>
            </form>

            <div class="d-flex justify-content-between mb-3">
                <h5 class="card-title mb-0">Daftar Mahasiswa</h5>
                <a href="{{ route('mahasiswa.create') }}" class="btn btn-success btn-sm">➕ Tambah Baru</a>
            </div>

            <!-- Form Search & Filter -->
            <form method="GET" class="row g-3 mb-4"></form>

            <!-- Tabel Data -->
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Nama Lengkap</th>
                            <th>Email</th>
                            <th>Unit / Fakultas</th>
                            <th>Status</th>
                            <th>Terakhir Login</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($mahasiswas as $mhs)
                        <tr>
                            <td>{{ $loop->iteration + ($mahasiswas->currentPage() - 1) * 25 }}</td>
                            <td><strong>{{ $mhs->nama ?? '-' }}</strong></td>
                            <td><a href="mailto:{{ $mhs->email }}" class="text-decoration-none">{{ $mhs->email }}</a></td>
                            <td>{{ $mhs->org_unit ?? '-' }}</td>
                            <td>
                                <span class="badge {{ $mhs->status == 'Aktif' ? 'bg-success' : 'bg-danger' }} badge-status">
                                    {{ $mhs->status }}
                                </span>
                            </td>
                            <td>
                                @if($mhs->last_login)
                                    {{ \Carbon\Carbon::parse($mhs->last_login)->format('d M Y') }}
                                @else
                                    <span class="text-muted">Belum pernah</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ route('mahasiswa.edit', $mhs) }}" class="btn btn-sm btn-warning">✏️ Edit</a>
                                <form action="{{ route('mahasiswa.destroy', $mhs) }}" method="POST" class="d-inline" onsubmit="return confirm('Yakin ingin menghapus data ini?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">Tidak ada data yang sesuai</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="d-flex justify-content-between align-items-center mt-3">
                <small class="text-muted">
                    Menampilkan {{ $mahasiswas->firstItem() }} - {{ $mahasiswas->lastItem() }} 
                    dari {{ $mahasiswas->total() }} data
                </small>
                {{ $mahasiswas->links('pagination::bootstrap-5') }}
            </div>
        </div>
    </div>
</div>
</body>
</html>