<?php

namespace App\Services;

use App\Models\{City, AirReading};
use Illuminate\Support\Facades\{DB, Http, Log};

class OpenMeteoService
{
    // nama variabel API => nama kolom
    const VARS = [
        'pm2_5' => 'pm25', 'pm10' => 'pm10', 'carbon_monoxide' => 'co',
        'nitrogen_dioxide' => 'no2', 'sulphur_dioxide' => 'so2', 'ozone' => 'o3',
    ];
    // batas nilai tidak masuk akal (µg/m³)
    const MAX = ['pm25' => 1500, 'pm10' => 1500, 'co' => 50000, 'no2' => 2000, 'so2' => 2000, 'o3' => 2000];

    public function sync(City $city, string $start, string $end): int
    {
        $res = Http::retry(3, 2000)->timeout(60)
            ->get('https://air-quality-api.open-meteo.com/v1/air-quality', [
                'latitude'   => $city->lat,
                'longitude'  => $city->lng,
                'hourly'     => implode(',', array_keys(self::VARS)),
                'start_date' => $start,
                'end_date'   => $end,
                'timezone'   => 'Asia/Jakarta',   // penyeragaman zona waktu WIB
            ])->throw();

        $h = $res->json('hourly');
        $rows = [];
        foreach ($h['time'] as $i => $time) {
            $row = [
                'city_id'     => $city->id,
                'observed_at' => str_replace('T', ' ', $time) . ':00',
            ];
            foreach (self::VARS as $api => $col) {
                $v = $h[$api][$i] ?? null;
                // pembersihan: nilai negatif / tidak wajar dijadikan kosong (NULL)
                $row[$col] = ($v === null || $v < 0 || $v > self::MAX[$col]) ? null : $v;
            }
            $rows[] = $row;
        }

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                AirReading::upsert($chunk, ['city_id', 'observed_at'], array_values(self::VARS));
            }
        });

        Log::channel('ingest')->info('open-meteo sync', [
            'city' => $city->name, 'rows' => count($rows), 'from' => $start, 'to' => $end,
        ]);
        return count($rows);
    }
}