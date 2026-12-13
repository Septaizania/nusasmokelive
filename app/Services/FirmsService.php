<?php

namespace App\Services;

use App\Models\{City, Hotspot};
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Http, Log};

class FirmsService
{
    const AREA = '95,-11,141,6';   // kotak Indonesia: barat,selatan,timur,utara
    const RADIUS_KM = 100;         // titik api dihitung jika <= 100 km dari kota
    const KEEP = ['n', 'h', 'nominal', 'high'];  // buang confidence 'low'
    const SOURCES = ['VIIRS_SNPP_SP', 'VIIRS_SNPP_NRT', 'VIIRS_NOAA20_SP', 'VIIRS_NOAA20_NRT'];

    private $cities;

    public function sync(string $source, string $startDate, int $days): int
    {
        // Validasi input sebelum dipakai membentuk URL
        if (!in_array($source, self::SOURCES, true)) {
            throw new \InvalidArgumentException('Sumber FIRMS tidak diizinkan.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || $days < 1 || $days > 5) {
            throw new \InvalidArgumentException('Tanggal atau jumlah hari tidak valid.');
        }

        $key = config('services.firms.key');
        if (!$key) {
            throw new \RuntimeException('FIRMS_MAP_KEY belum diisi di .env');
        }

        $url = "https://firms.modaps.eosdis.nasa.gov/api/area/csv/{$key}/{$source}/"
             . self::AREA . "/{$days}/{$startDate}";

        try {
            $csv = Http::retry(3, 3000)->timeout(120)->get($url)->throw()->body();
        } catch (\Throwable $e) {
            // URL memuat key, jadi disamarkan agar tidak bocor ke layar atau log
            throw new \RuntimeException(str_replace($key, '***', $e->getMessage()));
        }

        if (trim($csv) === '') return 0;
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $head  = str_getcsv(array_shift($lines));
        if (!in_array('latitude', $head)) {
            throw new \RuntimeException('Respons FIRMS tidak valid: ' . str_replace($key, '***', substr($csv, 0, 150)));
        }

        $this->cities ??= City::all();
        $rows = [];

        foreach ($lines as $line) {
            $cols = str_getcsv($line);
            if (count($cols) !== count($head)) continue;
            $r = array_combine($head, $cols);

            // Saring tingkat kepercayaan: hotspot belum tentu kebakaran
            if (!in_array(strtolower($r['confidence'] ?? ''), self::KEEP)) continue;

            // Simpan hanya titik api dalam radius 100 km dari salah satu kota
            $near = $this->nearest((float) $r['latitude'], (float) $r['longitude']);
            if ($near === null) continue;

            // FIRMS memakai UTC, diubah ke WIB
            $utc = Carbon::createFromFormat('Y-m-d Hi',
                $r['acq_date'] . ' ' . str_pad($r['acq_time'], 4, '0', STR_PAD_LEFT), 'UTC');
            $wib = $utc->setTimezone('Asia/Jakarta');

            $row = [
                'city_id'     => $near[0],
                'latitude'    => $r['latitude'],
                'longitude'   => $r['longitude'],
                'acquired_at' => $wib->format('Y-m-d H:i:s'),
                'acq_date'    => $wib->toDateString(),
                'confidence'  => $r['confidence'],
                'frp'         => $r['frp'] ?? null,
                'distance_km' => round($near[1], 1),
            ];
            // kunci unik agar duplikat tidak ikut tersimpan
            $rows[$row['latitude'] . '|' . $row['longitude'] . '|' . $row['acquired_at']] = $row;
        }
        $rows = array_values($rows);

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                Hotspot::upsert($chunk, ['latitude', 'longitude', 'acquired_at'],
                    ['city_id', 'acq_date', 'confidence', 'frp', 'distance_km']);
            }
        });

        Log::channel('ingest')->info('firms sync', [
            'source' => $source, 'start' => $startDate, 'days' => $days, 'rows' => count($rows),
        ]);
        return count($rows);
    }

    // kota terdekat dalam radius; satu titik api hanya dimiliki satu kota
    private function nearest(float $lat, float $lng): ?array
    {
        $best = null;
        foreach ($this->cities as $c) {
            if (abs($c->lat - $lat) > 1 || abs($c->lng - $lng) > 1) continue; // saring cepat
            $d = $this->haversine($lat, $lng, $c->lat, $c->lng);
            if ($d <= self::RADIUS_KM && ($best === null || $d < $best[1])) {
                $best = [$c->id, $d];
            }
        }
        return $best;
    }

    private function haversine(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $dLa = deg2rad($la2 - $la1);
        $dLo = deg2rad($lo2 - $lo1);
        $a = sin($dLa / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin($dLo / 2) ** 2;
        return 2 * 6371 * asin(sqrt($a));
    }
}