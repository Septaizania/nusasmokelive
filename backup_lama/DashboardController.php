<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $cities = DB::table('cities')->orderBy('name')->get();
        $validCityIds = $cities->pluck('id')->toArray();

        // 1. Security: Whitelisting input kota & tahun
        $cityId = in_array((int) $request->city_id, $validCityIds)
            ? (int) $request->city_id
            : ($cities->firstWhere('name', 'Palembang')->id ?? $cities->first()->id);

        $year = in_array((int) $request->year, [2023, 2024, 2025])
            ? (int) $request->year
            : 2023;

        $selectedCity = $cities->firstWhere('id', $cityId);

        // Deteksi otomatis nama kolom koordinat di tabel cities (latitude/lat, longitude/lon/lng)
        $lat = $selectedCity->latitude ?? $selectedCity->lat ?? -2.9909;
        $lon = $selectedCity->longitude ?? $selectedCity->lon ?? $selectedCity->lng ?? 104.7566;

        // 2. Live API Open-Meteo (di-cache 30 menit agar cepat & aman)
        $liveAir = Cache::remember("live_air_{$cityId}", 1800, function () use ($lat, $lon) {
            $res = Http::timeout(10)->get('https://air-quality-api.open-meteo.com/v1/air-quality', [
                'latitude'  => $lat,
                'longitude' => $lon,
                'current'   => 'pm2_5,pm10,carbon_monoxide',
                'timezone'  => 'Asia/Jakarta',
            ]);
            return $res->ok() ? ($res->json()['current'] ?? null) : null;
        });

        // 3. Agregasi Big Data Historis (memanfaatkan index city_id + observed_at)
        $stats = DB::table('air_readings')
            ->where('city_id', $cityId)
            ->whereYear('observed_at', $year)
            ->selectRaw('
                COUNT(*) as total_rows,
                ROUND(AVG(pm25), 2) as avg_pm25,
                ROUND(MAX(pm25), 2) as max_pm25,
                SUM(CASE WHEN pm25 > 55.4 THEN 1 ELSE 0 END) as unhealthy_hours
            ')
            ->first();

        // 4. Tren Bulanan PM2.5 (untuk menjelaskan pola musiman)
        $monthlyTrend = DB::table('air_readings')
            ->where('city_id', $cityId)
            ->whereYear('observed_at', $year)
            ->selectRaw("strftime('%m', observed_at) as month, ROUND(AVG(pm25), 2) as avg_pm25")
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $hotspotCount = DB::table('hotspots')
            ->where('city_id', $cityId)
            ->whereYear('acq_date', $year)
            ->count();

        // 5. Konversi sederhana PM2.5 ke Kategori ISPU Permen LHK P.14/2020
        $livePm25 = $liveAir['pm2_5'] ?? 0;
        $ispuStatus = match (true) {
            $livePm25 <= 15.5  => ['label' => 'Baik', 'color' => 'bg-emerald-600'],
            $livePm25 <= 55.4  => ['label' => 'Sedang', 'color' => 'bg-yellow-500'],
            $livePm25 <= 150.4 => ['label' => 'Tidak Sehat', 'color' => 'bg-orange-600'],
            $livePm25 <= 250.4 => ['label' => 'Sangat Tidak Sehat', 'color' => 'bg-red-600'],
            default            => ['label' => 'Berbahaya', 'color' => 'bg-purple-700'],
        };

        return view('dashboard', compact(
            'cities', 'selectedCity', 'year', 'liveAir', 'ispuStatus', 'stats', 'monthlyTrend', 'hotspotCount'
        ));
    }
}