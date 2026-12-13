<?php

namespace App\Console\Commands;

use App\Models\{AirReading, City, Hotspot};
use Illuminate\Console\Command;

class CheckData extends Command
{
    protected $signature = 'smoke:check';
    protected $description = 'Periksa jumlah dan kualitas data';

    public function handle(): int
    {
        $expected = 26304;  // 8.760 + 8.784 + 8.760 jam (2023-2025)
        $range = ['2023-01-01 00:00:00', '2025-12-31 23:59:59'];

        $rows = []; $total = 0;
        foreach (City::orderBy('zone')->orderBy('name')->get() as $c) {
            $q = AirReading::where('city_id', $c->id)->whereBetween('observed_at', $range);
            $n = (clone $q)->count();
            $total += $n;
            $rows[] = [
                $c->name, $c->zone, $n, $n === $expected ? 'OK' : 'KURANG',
                (clone $q)->whereNull('pm25')->count(),
                round((float) (clone $q)->max('pm25'), 1),
                Hotspot::where('city_id', $c->id)->count(),
            ];
        }
        $this->table(
            ['Kota', 'Zona', 'Baris udara 2023-2025', 'Status', 'PM2.5 kosong', 'PM2.5 maks', 'Titik api'],
            $rows
        );
        $this->info("Total kualitas udara 2023-2025: {$total} baris (target laporan: 526.080)");
        $this->line($total >= 100000
            ? 'OK: target minimal 100.000 baris terpenuhi'
            : 'PERINGATAN: di bawah 100.000 baris');
        $this->info('Titik api: ' . Hotspot::count() . ' baris, '
            . Hotspot::min('acq_date') . ' s/d ' . Hotspot::max('acq_date'));
        return self::SUCCESS;
    }
}