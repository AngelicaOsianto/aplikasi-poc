<!DOCTYPE html>
<html lang="id">
<body>
    <p>Yth. {{ $studentName }},</p>

    <p>
        Akun Google Workspace Anda dijadwalkan untuk dihapus permanen pada
        <strong>{{ $scheduledDeletionAt->format('d/m/Y') }}</strong>.
    </p>

    <p>
        Jika Anda merasa penghapusan ini tidak sesuai, segera hubungi administrator
        untuk meminta pemeriksaan sebelum tanggal tersebut.
    </p>
</body>
</html>
