<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Akun Mahasiswa - KP Integration</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .card { border-radius: 15px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1); }
        .badge-status { padding: 6px 12px; border-radius: 20px; }
        .main-tab .nav-link {
            border-radius: 10px 10px 0 0;
            font-weight: 500;
            color: #6c757d;
        }
        .main-tab .nav-link.active {
            background-color: #fff;
            color: #0d6efd;
            border-bottom: 3px solid #0d6efd;
        }
        .sub-tab .nav-link {
            border-radius: 8px;
            font-size: 0.9rem;
            padding: 8px 16px;
        }
        .sub-tab .nav-link.active {
            background-color: #0d6efd;
            color: white;
        }
        .account-card {
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        .account-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
        }
        .countdown {
            font-size: 2rem;
            font-weight: bold;
            line-height: 1;
        }
        .countdown-danger { color: #dc3545; }
        .countdown-warning { color: #ffc107; }
        .countdown-success { color: #198754; }
    </style>
</head>
<body>
<div class="container py-5">
    <div class="card">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h4 class="mb-0"><i class="bi bi-people-fill me-2"></i>Manajemen Akun Mahasiswa</h4>
            <span class="badge bg-light text-dark">
                <i class="bi bi-database me-1"></i>
                {{ $mahasiswas->total() }} Total Data
            </span>
        </div>

        <div class="card-body">
            {{-- Main Tab Navigation --}}
            <ul class="nav nav-tabs main-tab mb-4" id="mainTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ ($mainTab ?? 'mahasiswa') === 'mahasiswa' ? 'active' : '' }}" id="mahasiswa-tab" data-bs-toggle="tab"
                            data-bs-target="#mahasiswa" type="button" role="tab">
                        <i class="bi bi-list-ul me-1"></i> Daftar Mahasiswa
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link {{ ($mainTab ?? 'mahasiswa') === 'akun' ? 'active' : '' }}" id="akun-tab" data-bs-toggle="tab"
                            data-bs-target="#akun" type="button" role="tab">
                        <i class="bi bi-shield-lock me-1"></i> Kelola Akun
                        @php
                            $urgentCount = \App\Models\Mahasiswa::pendingDeletion()
                                ->where('google_suspended_at', '<=', now()->subDays(17))
                                ->count();
                        @endphp
                        @if($urgentCount > 0)
                            <span class="badge bg-danger ms-1">{{ $urgentCount }}</span>
                        @endif
                    </button>
                </li>
            </ul>

            {{-- Tab Content --}}
            <div class="tab-content" id="mainTabContent">

                {{-- ═══════════════════════════════════════════════════════ --}}
                {{-- TAB 1: DAFTAR MAHASISWA --}}
                {{-- ═══════════════════════════════════════════════════════ --}}
                <div class="tab-pane fade {{ ($mainTab ?? 'mahasiswa') === 'mahasiswa' ? 'show active' : '' }}" id="mahasiswa" role="tabpanel">

                    {{-- Form Search & Filter --}}
                    <form method="GET" class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input type="text" name="search" class="form-control"
                                       placeholder="Cari nama, email, atau unit..."
                                       value="{{ request('search') }}">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <select name="status" class="form-select">
                                <option value="">Semua Status</option>
                                <option value="Aktif" {{ request('status') == 'Aktif' ? 'selected' : '' }}>Aktif</option>
                                <option value="Non-Aktif" {{ request('status') == 'Non-Aktif' ? 'selected' : '' }}>Non-Aktif</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-funnel me-1"></i>Filter
                            </button>
                        </div>
                    </form>

                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0"><i class="bi bi-mortarboard me-2"></i>Daftar Mahasiswa</h5>
                        <a href="{{ route('mahasiswa.create') }}" class="btn btn-success btn-sm">
                            <i class="bi bi-plus-circle me-1"></i>Tambah Baru
                        </a>
                    </div>

                    {{-- Notifikasi --}}
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    {{-- Tabel Data --}}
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
                                    <td>
                                        <a href="mailto:{{ $mhs->email }}" class="text-decoration-none">
                                            <i class="bi bi-envelope me-1"></i>{{ $mhs->email }}
                                        </a>
                                    </td>
                                    <td>{{ $mhs->org_unit ?? '-' }}</td>
                                    <td>
                                        <span class="badge {{ $mhs->status == 'Aktif' ? 'bg-success' : 'bg-danger' }} badge-status">
                                            <i class="bi {{ $mhs->status == 'Aktif' ? 'bi-check-circle' : 'bi-x-circle' }} me-1"></i>
                                            {{ $mhs->status }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($mhs->last_login)
                                            <i class="bi bi-clock me-1"></i>
                                            {{ \Carbon\Carbon::parse($mhs->last_login)->format('d M Y') }}
                                        @else
                                            <span class="text-muted"><i class="bi bi-dash"></i> Belum pernah</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('mahasiswa.edit', $mhs) }}"
                                           class="btn btn-sm btn-warning me-1" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form action="{{ route('mahasiswa.destroy', $mhs) }}" method="POST"
                                              class="d-inline" onsubmit="return confirm('Yakin ingin menghapus data ini?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                        Tidak ada data yang sesuai
                                    </td>
                                </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination --}}
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <small class="text-muted">
                            Menampilkan {{ $mahasiswas->firstItem() }} - {{ $mahasiswas->lastItem() }}
                            dari {{ $mahasiswas->total() }} data
                        </small>
                        {{ $mahasiswas->links('pagination::bootstrap-5') }}
                    </div>
                </div>

                {{-- ═══════════════════════════════════════════════════════ --}}
                {{-- TAB 2: KELOLA AKUN --}}
                {{-- ═══════════════════════════════════════════════════════ --}}
                <div class="tab-pane fade {{ ($mainTab ?? 'mahasiswa') === 'akun' ? 'show active' : '' }}" id="akun" role="tabpanel">

                    {{-- Notifikasi --}}
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if($errors->has('restore'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle me-2"></i>{{ $errors->first('restore') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    {{-- Sub Tab Navigation --}}
                    <ul class="nav nav-pills sub-tab mb-4" id="accountTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <a href="{{ route('accounts.index', ['tab' => 'nonaktif']) }}"
                               class="nav-link {{ ($tab ?? 'nonaktif') === 'nonaktif' ? 'active' : '' }}">
                                <i class="bi bi-pause-circle me-1"></i>
                                Dinonaktifkan
                                <span class="badge bg-warning text-dark ms-1">{{ $nonaktifList->total() }}</span>
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a href="{{ route('accounts.index', ['tab' => 'deleted']) }}"
                               class="nav-link {{ $tab === 'deleted' ? 'active' : '' }}">
                                <i class="bi bi-trash me-1"></i>
                                Dihapus (>20 hari)
                                <span class="badge bg-danger ms-1">{{ $deletedList->total() }}</span>
                            </a>
                        </li>
                        <li class="nav-item" role="presentation">
                            <a href="{{ route('accounts.index', ['tab' => 'alumni']) }}"
                               class="nav-link {{ $tab === 'alumni' ? 'active' : '' }}">
                                <i class="bi bi-mortarboard-fill me-1"></i>
                                Alumni
                                <span class="badge bg-secondary ms-1">{{ $alumniList->total() }}</span>
                            </a>
                        </li>
                    </ul>

                    {{-- ═══════════════════════════════════════════════════════ --}}
                    {{-- SUB-TAB 1: DINONAKTIFKAN --}}
                    {{-- ═══════════════════════════════════════════════════════ --}}
                    @if(($tab ?? 'nonaktif') === 'nonaktif')
                    <div class="alert alert-warning border-0" role="alert">
                        <h6 class="alert-heading"><i class="bi bi-exclamation-triangle me-2"></i>Akun Dinonaktifkan</h6>
                        <p class="mb-0 small">
                            Status Non-Aktif hanya dicatat di aplikasi. Akun Google tetap aktif dan tidak ada penghapusan otomatis.
                        </p>
                    </div>

                    @forelse($nonaktifList as $student)
                    <div class="card account-card mb-3 border-warning">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h6 class="mb-1">
                                        <i class="bi bi-person-circle text-warning me-2"></i>
                                        <strong>{{ $student->nama }}</strong>
                                    </h6>
                                    <p class="mb-1 text-muted small">
                                        <i class="bi bi-card-text me-1"></i>{{ $student->nim }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-envelope me-1"></i>{{ $student->email }}
                                    </p>
                                    <p class="mb-0 text-muted small">
                                        <i class="bi bi-building me-1"></i>{{ $student->fakultas ?? 'Belum diisi' }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-calendar-event me-1"></i>Angkatan {{ $student->angkatan ?? '-' }}
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <p class="small text-muted">Akun Google tetap aktif</p>
                                    <form action="{{ route('accounts.restore', $student->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                onclick="return confirm('Aktifkan kembali akun {{ $student->nama }}?')"
                                                class="btn btn-success btn-sm">
                                            <i class="bi bi-arrow-repeat me-1"></i>Reaktivasi
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-check-circle fs-1 d-block mb-3 text-success"></i>
                        <h5>Tidak ada akun yang dinonaktifkan</h5>
                        <p class="small">Semua akun mahasiswa dalam status aktif</p>
                    </div>
                    @endforelse

                    {{ $nonaktifList->links('pagination::bootstrap-5') }}
                    @endif

                    {{-- ═══════════════════════════════════════════════════════ --}}
                    {{-- SUB-TAB 2: DIHAPUS >20 HARI --}}
                    {{-- ═══════════════════════════════════════════════════════ --}}
                    @if($tab === 'deleted')
                    <div class="alert alert-danger border-0" role="alert">
                        <h6 class="alert-heading"><i class="bi bi-trash me-2"></i>Akun Dihapus</h6>
                        <p class="mb-0 small">
                            Akun Google Workspace sudah tidak ada. Reaktivasi akan membuat akun Google
                            <em>baru</em> dengan email yang sama (jika tersedia) atau email baru.
                            Password default = NIM.
                        </p>
                    </div>

                    @forelse($deletedList as $student)
                    <div class="card account-card mb-3 border-danger">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h6 class="mb-1">
                                        <i class="bi bi-person-x text-danger me-2"></i>
                                        <strong>{{ $student->nama }}</strong>
                                    </h6>
                                    <p class="mb-1 text-muted small">
                                        <i class="bi bi-card-text me-1"></i>{{ $student->nim }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-envelope me-1"></i>{{ $student->email }}
                                    </p>
                                    <p class="mb-0 text-muted small">
                                        <i class="bi bi-calendar-x me-1"></i>
                                        Disuspend Google: {{ $student->google_suspended_at?->format('d M Y') ?? '-' }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-calendar-minus me-1"></i>
                                        Dihapus: {{ $student->google_deleted_at?->format('d M Y') ?? '-' }}
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <form action="{{ route('accounts.restore', $student->id) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit"
                                                onclick="return confirm('Buat akun Google baru untuk {{ $student->nama }}? Password default = NIM.')"
                                                class="btn btn-primary btn-sm">
                                            <i class="bi bi-plus-circle me-1"></i>Buat Akun Baru
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-check-circle fs-1 d-block mb-3 text-success"></i>
                        <h5>Tidak ada akun yang dihapus</h5>
                        <p class="small">Semua akun masih tersedia</p>
                    </div>
                    @endforelse

                    {{ $deletedList->links('pagination::bootstrap-5') }}
                    @endif

                    {{-- ═══════════════════════════════════════════════════════ --}}
                    {{-- SUB-TAB 3: ALUMNI --}}
                    {{-- ═══════════════════════════════════════════════════════ --}}
                    @if($tab === 'alumni')
                    <div class="alert alert-secondary border-0" role="alert">
                        <h6 class="alert-heading"><i class="bi bi-mortarboard-fill me-2"></i>Data Alumni</h6>
                        <p class="mb-0 small">
                            Akun Google sudah dihapus. Data akademik tersimpan untuk arsip.
                            Status alumni bersifat <strong>final</strong> dan tidak dapat di-restore.
                        </p>
                    </div>

                    @forelse($alumniList as $student)
                    <div class="card account-card mb-3 border-secondary">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-8">
                                    <h6 class="mb-1">
                                        <i class="bi bi-mortarboard text-secondary me-2"></i>
                                        <strong>{{ $student->nama }}</strong>
                                    </h6>
                                    <p class="mb-1 text-muted small">
                                        <i class="bi bi-card-text me-1"></i>{{ $student->nim }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-envelope me-1"></i>{{ $student->email }}
                                    </p>
                                    <p class="mb-0 text-muted small">
                                        <i class="bi bi-building me-1"></i>{{ $student->fakultas ?? '-' }}
                                        <span class="mx-2">·</span>
                                        <i class="bi bi-calendar-event me-1"></i>Angkatan {{ $student->angkatan ?? '-' }}
                                        <span class="mx-2">|</span>
                                        <i class="bi bi-award me-1"></i>Lulus: {{ $student->tahun_lulus ?? '-' }}
                                    </p>
                                </div>
                                <div class="col-md-4 text-end">
                                    <span class="badge bg-secondary px-3 py-2">
                                        <i class="bi bi-mortarboard-fill me-1"></i>Alumni
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-mortarboard-fill fs-1 d-block mb-3"></i>
                        <h5>Belum ada data alumni</h5>
                        <p class="small">Data alumni akan muncul setelah mahasiswa lulus</p>
                    </div>
                    @endforelse

                    {{ $alumniList->links('pagination::bootstrap-5') }}
                    @endif

                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Auto-switch to Kelola Akun tab if URL has tab parameter
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab');

        if (tabParam) {
            const akunTab = new bootstrap.Tab(document.getElementById('akun-tab'));
            akunTab.show();
        }
    });
</script>
</body>
</html>