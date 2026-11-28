<?php

return [
    /*
    |----------------------------------------------------------------------
    | Kode Fakultas UNHAS
    |
    | Digunakan untuk suffix email: {nama}.{disc}{angkatan2}{kode}@domain
    | Contoh: budigunawan.y23d@student.unhas.ac.id → kode 'd' = Teknik
    |
    | Kunci = nama fakultas (lowercase, akan di-trim otomatis)
    | Nilai = kode huruf (1-2 karakter)
    |----------------------------------------------------------------------
    */
    'codes' => [
        'teknik'                                => 'd',
        'mipa'                                  => 's',
        'matematika dan ilmu pengetahuan alam'  => 's',
        'kedokteran'                            => 'k',
        'kedokteran gigi'                       => 'kg',
        'hukum'                                 => 'h',
        'ekonomi'                               => 'e',
        'ekonomi dan bisnis'                    => 'e',
        'ilmu sosial dan ilmu politik'          => 'f',
        'fisip'                                 => 'f',
        'pertanian'                             => 'p',
        'kehutanan'                             => 'kh',
        'kelautan dan perikanan'                => 'kp',
        'farmasi'                               => 'fa',
        'kesehatan masyarakat'                  => 'km',
        'ilmu budaya'                           => 'ib',
        'vokasi'                                => 'v',
    ],

    // Fallback jika fakultas tidak ada di mapping di atas
    'default_code' => 'x',
];