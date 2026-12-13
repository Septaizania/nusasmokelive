<?php

namespace App\Http\Controllers;

use App\Models\{AirReading, City, Hotspot};
use App\Support\Ispu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class SmokeController extends Controller
{
    private const YEARS = [2023, 2024, 2025, 2026];   // whitelist tahun

    // Validasi tahun: hanya nilai yang diizinkan
    private function year(Request $r): int
    {
        $d = $r->validate(['year' => ['nullable', 'integer', Rule::in(self::YEARS)]]);
        return (int) ($d['year'] ?? 2023);
    }

    // Ringkasan isi database (dihitung langsung, tidak ditulis manual)
    public function summary()
    {
        return Cache::remember('api.summary', 60, fn () => [
            'air_rows'     => AirReading::count(),
            'hotspot_rows' => Hotspot::count(),
            'cities'       => City::count(),
            'from'         => substr((string) AirReading::min('observed_at'), 0, 10),
            'to'           => substr((string) AirReading::where('observed_at', '<=', now())->max('observed_at'), 0, 10),
        ]);
    }

    public function cities()
    {
        return City::orderBy('name')->get(['id', 'name', 'zone']);
    }

    // Kondisi terkini 20 kota: kategori ISPU dari rata-rata 24 jam + jumlah titik api 24 jam
    public function map()
    {
        return Cache::remember('api.map', 60, function () {
            $since = now()->subDay();
            $fires = Hotspot::where('acquired_at', '>=', $since)
                ->selectRaw('city_id, COUNT(*) as n')->groupBy('city_id')->pluck('n', 'city_id');

            return City::all()->map(function ($c) use ($since, $fires) {
                $last = AirReading::where('city_id', $c->id)->whereNotNull('pm25')
                    ->where('observed_at', '<=', now())->orderByDesc('observed_at')->first();
                $avg24 = AirReading::where('city_id', $c->id)
                    ->whereBetween('observed_at', [$since, now()])->avg('pm25');
                if ($avg24 === null && $last !== null) {
                    $avg24 = AirReading::where('city_id', $c->id)
                        ->whereBetween('observed_at', [$last->observed_at->copy()->subDay(), $last->observed_at])
                        ->avg('pm25');
                }
                $cat = Ispu::category($avg24 !== null ? (float) $avg24 : null);

                return [
                    'id' => $c->id, 'name' => $c->name, 'zone' => $c->zone,
                    'lat' => $c->lat, 'lng' => $c->lng,
                    'pm25_24h' => $avg24 !== null ? round($avg24, 1) : null,
                    'category' => $cat['name'], 'color' => $cat['color'],
                    'text' => $cat['text'], 'advice' => $cat['advice'],
                    'hotspots24h' => (int) ($fires[$c->id] ?? 0),
                    'as_of' => $last ? $last->observed_at->format('d/m/Y H:i') . ' WIB' : null,
                ];
            })->values();
        });
    }

    // Titik api 48 jam terakhir untuk lapisan peta
    public function hotspotPoints()
    {
        return Cache::remember('api.hotspots', 60, fn () =>
            Hotspot::where('acquired_at', '>=', now()->subDays(2))
                ->limit(3000)->get(['latitude', 'longitude']));
    }

    // Tren mingguan satu kota pada satu tahun + korelasi dengan jeda + bulan puncak
    public function trend(Request $r, City $city)   // City $city = route model binding (ID salah -> 404)
    {
        $year = $this->year($r);

        return Cache::remember("api.trend.{$city->id}.{$year}", 300, function () use ($city, $year) {
            // rata-rata PM2.5 per hari (agregasi di SQL)
            $pm = AirReading::where('city_id', $city->id)->whereNotNull('pm25')
                ->whereBetween('observed_at', ["{$year}-01-01 00:00:00", "{$year}-12-31 23:59:59"])
                ->where('observed_at', '<=', now())
                ->selectRaw('DATE(observed_at) as d, AVG(pm25) as v')
                ->groupBy('d')->orderBy('d')->pluck('v', 'd');

            // jumlah titik api per hari
            $hs = Hotspot::where('city_id', $city->id)
                ->whereBetween('acq_date', ["{$year}-01-01", "{$year}-12-31"])
                ->selectRaw('acq_date as d, COUNT(*) as v')->groupBy('d')->pluck('v', 'd');

            $dates = $pm->keys()->all();
            $n = count($dates);
            if ($n === 0) return ['empty' => true];

            $pmv = array_map(fn ($d) => (float) $pm[$d], $dates);
            $hsv = array_map(fn ($d) => (int) ($hs[$d] ?? 0), $dates);

            // korelasi: titik api hari ke-t vs PM2.5 hari ke-(t+lag), lag 0..7 hari
            $best = ['lag' => 0, 'r' => null];
            for ($lag = 0; $lag <= 7; $lag++) {
                $r = Ispu::pearson(array_slice($hsv, 0, $n - $lag), array_slice($pmv, $lag));
                if ($r !== null && ($best['r'] === null || abs($r) > abs($best['r']))) {
                    $best = ['lag' => $lag, 'r' => $r];
                }
            }

            // ringkas per minggu untuk grafik
            $labels = $pmW = $hsW = [];
            for ($i = 0; $i < $n; $i += 7) {
                $p = array_slice($pmv, $i, 7);
                $labels[] = $dates[$i];
                $pmW[] = round(array_sum($p) / count($p), 1);
                $hsW[] = array_sum(array_slice($hsv, $i, 7));
            }

            // bulan puncak = bulan dengan rata-rata PM2.5 tertinggi
            $byMonth = [];
            foreach ($dates as $i => $d) {
                $byMonth[(int) substr($d, 5, 2)][] = $pmv[$i];
            }
            $avg = array_map(fn ($a) => array_sum($a) / count($a), $byMonth);
            arsort($avg);
            $peak = array_key_first($avg);

            return [
                'empty' => false,
                'labels' => $labels, 'pm25' => $pmW, 'hotspots' => $hsW,
                'best' => $best,
                'peak_month' => $peak, 'peak_value' => round($avg[$peak], 1),
                'avg' => round(array_sum($pmv) / $n, 1),
                'unhealthy_days' => count(array_filter($pmv, fn ($v) => $v >= Ispu::UNHEALTHY)),
                'days' => $n,
                'hotspot_total' => (int) $hs->sum(),
            ];
        });
    }

    // Peringkat 20 kota: jumlah hari dengan rata-rata PM2.5 >= batas tidak sehat
    public function ranking(Request $r)
    {
        $year = $this->year($r);

        return Cache::remember("api.ranking.{$year}", 600, function () use ($year) {
            $days = AirReading::whereBetween('observed_at', ["{$year}-01-01 00:00:00", "{$year}-12-31 23:59:59"])
                ->whereNotNull('pm25')
                ->selectRaw('city_id, DATE(observed_at) as d')
                ->groupBy('city_id', 'd')
                ->havingRaw('AVG(pm25) >= ?', [Ispu::UNHEALTHY])   // parameter terikat, aman dari SQL injection
                ->get()->countBy('city_id');

            return City::all()->map(fn ($c) => [
                'name' => $c->name, 'zone' => $c->zone, 'days' => (int) ($days[$c->id] ?? 0),
            ])->sortByDesc('days')->values();
        });
    }
}