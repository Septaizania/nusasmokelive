<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class FetchHotspotsCommand extends Command
{
    protected $signature = 'smoke:hotspot {--days=10 : Jumlah hari ke belakang (maks 10 untuk NRT)} {--date= : Tanggal mulai YYYY-MM-DD (opsional)}';
    protected $description = 'Tarik data titik api NASA FIRMS berdasarkan bounding box 20 kota';

    public function handle(): int
    {
        $key = env('FIRMS_MAP_KEY');
        if (!$key) {
            $this->error('FIRMS_MAP_KEY belum diisi di .env');
            return self::FAILURE;
        }

        $cities = DB::table('cities')->get();
        $days = min(10, max(1, (int) $this->option('days')));
        $dateParam = $this->option('date') ? '/' . $this->option('date') : '';

        foreach ($cities as $city) {
            // Bounding box ±0.5 derajat (~55 km) di sekitar koordinat kota
            $minLon = $city->longitude - 0.5;
            $minLat = $city->latitude - 0.5;
            $maxLon = $city->longitude + 0.5;
            $maxLat = $city->latitude + 0.5;
            $area = "{$minLon},{$minLat},{$maxLon},{$maxLat}";

            $url = "https://firms.modaps.eosdis.nasa.gov/api/area/csv/{$key}/VIIRS_SNPP_NRT/{$area}/{$days}{$dateParam}";
            $response = Http::timeout(20)->get($url);

            if (!$response->ok()) {
                $this->warn("{$city->name}: gagal ambil data ({$response->status()})");
                continue;
            }

            $lines = array_filter(explode("\n", trim($response->body())));
            if (count($lines) <= 1) {
                $this->line("{$city->name}: 0 hotspot");
                continue;
            }

            $header = str_getcsv(array_shift($lines));
            $batch = [];

            foreach ($lines as $line) {
                $row = array_combine($header, str_getcsv($line));
                $conf = strtolower($row['confidence'] ?? '');
                if ($conf === 'l') continue; // Filter confidence rendah

                $time = str_pad($row['acq_time'] ?? '0000', 4, '0', STR_PAD_LEFT);
                $wib = Carbon::parse($row['acq_date'] . ' ' . substr($time, 0, 2) . ':' . substr($time, 2, 2), 'UTC')
                    ->setTimezone('Asia/Jakarta');

                $batch[] = [
                    'city_id'     => $city->id,
                    'latitude'    => (float) $row['latitude'],
                    'longitude'   => (float) $row['longitude'],
                    'acquired_at' => $wib->format('Y-m-d H:i:s'),
                    'acq_date'    => $wib->format('Y-m-d'),
                    'confidence'  => $conf,
                    'frp'         => (float) ($row['frp'] ?? 0),
                    'distance_km' => null,
                ];
            }

            if ($batch) {
                DB::table('hotspots')->upsert(
                    $batch,
                    ['latitude', 'longitude', 'acquired_at'],
                    ['city_id', 'acq_date', 'confidence', 'frp']
                );
            }

            $this->info("{$city->name}: " . count($batch) . " hotspot");
        }

        return self::SUCCESS;
    }
}