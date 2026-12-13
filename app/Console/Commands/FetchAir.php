<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Services\OpenMeteoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class FetchAir extends Command
{
    protected $signature = 'smoke:air {--from=} {--to=} {--city=}';
    protected $description = 'Ambil data kualitas udara per jam dari Open-Meteo';

    public function handle(OpenMeteoService $svc): int
    {
        $from = $this->option('from') ?: now()->subDays(2)->toDateString();
        $to   = $this->option('to')   ?: now()->toDateString();

        $cities = City::query()
            ->when($this->option('city'), fn ($q, $n) => $q->where('name', $n))
            ->get();

        foreach ($cities as $city) {
            try {
                $n = $svc->sync($city, $from, $to);
                $this->info("{$city->name}: {$n} baris");
            } catch (\Throwable $e) {
                $this->error("{$city->name}: GAGAL - {$e->getMessage()}");
                Log::channel('ingest')->error('open-meteo gagal', ['city' => $city->name]);
            }
            usleep(500000); // jeda 0,5 detik agar tidak kena batas permintaan
        }
        return self::SUCCESS;
    }
}