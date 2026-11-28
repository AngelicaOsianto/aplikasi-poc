{{-- resources/views/mahasiswa/pending-deletion.blade.php --}}
<x-app-layout>
<div class="max-w-7xl mx-auto py-8 px-4">

    {{-- ── Header ──────────────────────────────────────────────────────────── --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">🗑️ Antrean Penghapusan</h1>
            <p class="text-sm text-gray-500 mt-1">
                Akun di bawah ini sedang dalam masa tunggu 20 hari sebelum dihapus permanen dari Google Workspace.
            </p>
        </div>
        <a href="{{ route('mahasiswa.index') }}"
           class="text-sm text-blue-600 hover:underline self-start">← Kembali ke Daftar Mahasiswa</a>
    </div>

    {{-- ── Notifikasi ───────────────────────────────────────────────────────── --}}
    @if(session('success'))
        <div class="bg-green-50 border border-green-300 text-green-800 px-4 py-3 rounded-lg mb-4 flex items-center gap-2">
            <span class="text-green-600">✅</span>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 border border-red-300 text-red-800 px-4 py-3 rounded-lg mb-4 flex items-center gap-2">
            <span class="text-red-600">❌</span>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    {{-- ── Stats Cards ──────────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div class="bg-white border border-gray-200 rounded-xl p-4 flex items-center gap-4">
            <div class="bg-blue-100 rounded-full p-3">
                <span class="text-blue-600 text-xl">📋</span>
            </div>
            <div>
                <p class="text-2xl font-bold text-gray-800">{{ number_format($stats['total']) }}</p>
                <p class="text-xs text-gray-500">Total dalam antrean</p>
            </div>
        </div>

        <div class="bg-white border border-yellow-200 rounded-xl p-4 flex items-center gap-4">
            <div class="bg-yellow-100 rounded-full p-3">
                <span class="text-yellow-600 text-xl">⚠️</span>
            </div>
            <div>
                <p class="text-2xl font-bold text-yellow-700">{{ number_format($stats['warning']) }}</p>
                <p class="text-xs text-gray-500">Sisa 3–7 hari</p>
            </div>
        </div>

        <div class="bg-white border border-red-200 rounded-xl p-4 flex items-center gap-4">
            <div class="bg-red-100 rounded-full p-3">
                <span class="text-red-600 text-xl">🚨</span>
            </div>
            <div>
                <p class="text-2xl font-bold text-red-700">{{ number_format($stats['critical']) }}</p>
                <p class="text-xs text-gray-500">Sisa < 3 hari</p>
            </div>
        </div>
    </div>

    {{-- ── Info Banner ──────────────────────────────────────────────────────── --}}
    <div class="bg-amber-50 border border-amber-200 rounded-lg p-4 mb-6 text-sm text-amber-800">
        <strong>ℹ️ Cara kerja:</strong>
        Akun Google Workspace sudah di-<em>suspend</em> (tidak bisa login).
        Setelah masa tunggu 20 hari, akun dihapus <strong>permanen</strong> dari Google — tidak bisa dipulihkan.
        Klik <strong>"Batalkan & Aktifkan"</strong> untuk membatalkan penghapusan sebelum batas waktu.
    </div>

    {{-- ── Search ────────────────────────────────────────────────────────────── --}}
    <form method="GET" action="{{ route('mahasiswa.pending-deletion') }}" class="mb-4">
        <div class="flex gap-2">
            <input type="text"
                   name="search"
                   value="{{ $search }}"
                   placeholder="Cari NIM, nama, atau email..."
                   class="flex-1 border border-gray-300 rounded-lg px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="submit"
                    class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm hover:bg-blue-700 transition">
                🔍 Cari
            </button>
            @if($search)
                <a href="{{ route('mahasiswa.pending-deletion') }}"
                   class="bg-gray-100 text-gray-700 px-4 py-2 rounded-lg text-sm hover:bg-gray-200 transition">
                    ✕ Reset
                </a>
            @endif
        </div>
    </form>

    {{-- ── Tabel Pending Deletion ───────────────────────────────────────────── --}}
    @if($pending->isEmpty())
        <div class="text-center py-16 bg-white rounded-xl border border-gray-200">
            <p class="text-5xl mb-3">✅</p>
            <p class="text-gray-600 font-medium">Tidak ada akun dalam antrean penghapusan.</p>
            <p class="text-gray-400 text-sm mt-1">
                @if($search) Coba kata kunci lain. @else Semua akun aman. @endif
            </p>
        </div>
    @else
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-4 py-3 text-gray-600 font-semibold">Mahasiswa</th>
                        <th class="text-left px-4 py-3 text-gray-600 font-semibold">Fakultas</th>
                        <th class="text-left px-4 py-3 text-gray-600 font-semibold">Dihapus Sejak</th>
                        <th class="text-center px-4 py-3 text-gray-600 font-semibold">Sisa Waktu</th>
                        <th class="text-center px-4 py-3 text-gray-600 font-semibold">Hapus Permanen</th>
                        <th class="text-center px-4 py-3 text-gray-600 font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($pending as $mahasiswa)
                    @php
                        $days  = $mahasiswa->days_until_deletion;
                        $color = $mahasiswa->countdown_color;
                        $colorMap = [
                            'red'    => ['bg' => 'bg-red-100',    'text' => 'text-red-700',    'border' => 'border-red-200',    'badge' => 'bg-red-500'],
                            'yellow' => ['bg' => 'bg-yellow-100', 'text' => 'text-yellow-700', 'border' => 'border-yellow-200', 'badge' => 'bg-yellow-500'],
                            'green'  => ['bg' => 'bg-green-100',  'text' => 'text-green-700',  'border' => 'border-green-200',  'badge' => 'bg-green-500'],
                            'gray'   => ['bg' => 'bg-gray-100',   'text' => 'text-gray-700',   'border' => 'border-gray-200',   'badge' => 'bg-gray-500'],
                        ];
                        $c = $colorMap[$color];
                    @endphp
                    <tr class="hover:bg-gray-50 transition-colors {{ $days !== null && $days < 3 ? 'bg-red-50/30' : '' }}">
                        {{-- Mahasiswa Info --}}
                        <td class="px-4 py-3">
                            <div>
                                <p class="font-semibold text-gray-800">{{ $mahasiswa->nama }}</p>
                                <p class="text-gray-500 text-xs">{{ $mahasiswa->nim }}</p>
                                <p class="text-gray-400 text-xs">{{ $mahasiswa->email }}</p>
                            </div>
                        </td>

                        {{-- Fakultas & Angkatan --}}
                        <td class="px-4 py-3 text-gray-600">
                            <p>{{ $mahasiswa->fakultas }}</p>
                            <p class="text-xs text-gray-400">Angkatan {{ $mahasiswa->angkatan }}</p>
                        </td>

                        {{-- Kapan dihapus dari DB --}}
                        <td class="px-4 py-3 text-gray-600">
                            <p>{{ $mahasiswa->google_suspended_at?->format('d M Y') }}</p>
                            <p class="text-xs text-gray-400">
                                {{ $mahasiswa->google_suspended_at?->diffForHumans() }}
                            </p>
                        </td>

                        {{-- Countdown --}}
                        <td class="px-4 py-3 text-center">
                            @if($days !== null)
                                <div class="inline-flex flex-col items-center">
                                    <div @class([
                                        'w-12 h-12 rounded-full flex items-center justify-center font-bold text-lg border-2',
                                        $c['bg'], $c['text'], $c['border']
                                    ])>
                                        {{ $days }}
                                    </div>
                                    <span class="text-xs text-gray-500 mt-1">hari</span>
                                </div>
                            @else
                                <span class="text-gray-400 text-xs">—</span>
                            @endif
                        </td>

                        {{-- Tanggal hapus permanen --}}
                        <td class="px-4 py-3 text-center">
                            @if($mahasiswa->scheduled_deletion_date)
                                <p class="text-sm {{ $days !== null && $days < 3 ? 'text-red-600 font-semibold' : 'text-gray-600' }}">
                                    {{ $mahasiswa->scheduled_deletion_date->format('d M Y') }}
                                </p>
                                <p class="text-xs text-gray-400">
                                    {{ $mahasiswa->scheduled_deletion_date->format('H:i') }} WIB
                                </p>
                            @endif
                        </td>

                        {{-- Aksi --}}
                        <td class="px-4 py-3 text-center">
                            @if($mahasiswa->can_restore)
                                <form action="{{ route('mahasiswa.restore-pending', $mahasiswa->id) }}"
                                      method="POST"
                                      onsubmit="return confirm('Batalkan penghapusan dan aktifkan kembali akun {{ addslashes($mahasiswa->nama) }} ({{ $mahasiswa->nim }})?\n\nAkun akan kembali aktif dan mahasiswa bisa login ke Google.')">
                                    @csrf
                                    <button type="submit"
                                            class="bg-green-600 hover:bg-green-700 text-white text-xs font-medium px-3 py-2 rounded-lg transition-colors whitespace-nowrap">
                                        🔄 Batalkan & Aktifkan
                                    </button>
                                </form>
                            @else
                                <span class="text-xs text-gray-400 italic">Tidak bisa restore</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="px-4 py-3 border-t border-gray-100 flex items-center justify-between">
            <p class="text-sm text-gray-500">
                Menampilkan {{ $pending->firstItem() }}–{{ $pending->lastItem() }}
                dari {{ number_format($pending->total()) }} akun
            </p>
            {{ $pending->links() }}
        </div>
    </div>
    @endif

</div>
</x-app-layout>