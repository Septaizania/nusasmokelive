<?php

namespace App\Support;

class Ispu
{
    // Batas PM2.5 rata-rata 24 jam (µg/m³) untuk kategori ISPU (Permen LHK P.14/2020).
    // Cocokkan sekali lagi dengan dokumen resmi di daftar pustaka Anda.
    const UNHEALTHY = 55.5;   // batas bawah ISPU >= 101 (Tidak Sehat)

    public static function category(?float $pm25): array
    {
        return match (true) {
            $pm25 === null => self::c('Tidak ada data', '#9ca3af', '#111827', 'Data belum tersedia untuk kota ini.'),
            $pm25 <= 15.5  => self::c('Baik', '#16a34a', '#ffffff', 'Udara bersih. Aman untuk beraktivitas di luar ruangan.'),
            $pm25 <= 55.4  => self::c('Sedang', '#facc15', '#111827', 'Dapat diterima. Orang yang sangat sensitif sebaiknya mengurangi aktivitas berat di luar ruangan.'),
            $pm25 <= 150.4 => self::c('Tidak Sehat', '#f97316', '#111827', 'Anak-anak, lansia, ibu hamil, dan penderita asma atau jantung sebaiknya mengurangi aktivitas di luar ruangan.'),
            $pm25 <= 250.4 => self::c('Sangat Tidak Sehat', '#dc2626', '#ffffff', 'Berisiko bagi semua orang. Gunakan masker (N95/KN95) bila harus keluar dan batasi aktivitas luar ruangan.'),
            default        => self::c('Berbahaya', '#7e22ce', '#ffffff', 'Berbahaya bagi semua orang. Sebaiknya tetap berada di dalam ruangan.'),
        };
    }

    private static function c(string $name, string $color, string $text, string $advice): array
    {
        return compact('name', 'color', 'text', 'advice');
    }

    // Korelasi Pearson (r) antara dua deret angka
    public static function pearson(array $x, array $y): ?float
    {
        $n = min(count($x), count($y));
        if ($n < 30) return null;   // data terlalu sedikit untuk korelasi yang berarti
        $mx = array_sum($x) / $n;
        $my = array_sum($y) / $n;
        $sxy = $sx = $sy = 0;
        for ($i = 0; $i < $n; $i++) {
            $sxy += ($x[$i] - $mx) * ($y[$i] - $my);
            $sx  += ($x[$i] - $mx) ** 2;
            $sy  += ($y[$i] - $my) ** 2;
        }
        return ($sx > 0 && $sy > 0) ? round($sxy / sqrt($sx * $sy), 2) : null;
    }
}
