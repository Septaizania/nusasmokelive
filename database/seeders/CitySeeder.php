<?php

namespace Database\Seeders;

use App\Models\City;
use Illuminate\Database\Seeder;

class CitySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            // 10 kota rawan karhutla
            ['Palembang',     'Sumatra Selatan',    -2.9761, 104.7754, 'rawan'],
            ['Jambi',         'Jambi',              -1.6101, 103.6131, 'rawan'],
            ['Pekanbaru',     'Riau',                0.5071, 101.4478, 'rawan'],
            ['Dumai',         'Riau',                1.6667, 101.4500, 'rawan'],
            ['Pontianak',     'Kalimantan Barat',   -0.0263, 109.3425, 'rawan'],
            ['Palangka Raya', 'Kalimantan Tengah',  -2.2161, 113.9135, 'rawan'],
            ['Sampit',        'Kalimantan Tengah',  -2.5333, 112.9500, 'rawan'],
            ['Banjarmasin',   'Kalimantan Selatan', -3.3194, 114.5908, 'rawan'],
            ['Samarinda',     'Kalimantan Timur',   -0.5022, 117.1536, 'rawan'],
            ['Balikpapan',    'Kalimantan Timur',   -1.2654, 116.8312, 'rawan'],
            // 10 kota pembanding
            ['Jakarta',       'DKI Jakarta',        -6.2088, 106.8456, 'pembanding'],
            ['Bandung',       'Jawa Barat',         -6.9175, 107.6191, 'pembanding'],
            ['Semarang',      'Jawa Tengah',        -6.9667, 110.4167, 'pembanding'],
            ['Surabaya',      'Jawa Timur',         -7.2575, 112.7521, 'pembanding'],
            ['Medan',         'Sumatra Utara',       3.5952,  98.6722, 'pembanding'],
            ['Padang',        'Sumatra Barat',      -0.9471, 100.4172, 'pembanding'],
            ['Makassar',      'Sulawesi Selatan',   -5.1477, 119.4327, 'pembanding'],
            ['Denpasar',      'Bali',               -8.6705, 115.2126, 'pembanding'],
            ['Manado',        'Sulawesi Utara',      1.4748, 124.8421, 'pembanding'],
            ['Mataram',       'Nusa Tenggara Barat', -8.5833, 116.1167, 'pembanding'],
        ];

        foreach ($rows as [$name, $province, $lat, $lng, $zone]) {
            City::updateOrCreate(
                ['name' => $name],
                ['province' => $province, 'lat' => $lat, 'lng' => $lng, 'zone' => $zone]
            );
        }
    }
}