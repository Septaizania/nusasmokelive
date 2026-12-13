<?php

namespace App\Console\Commands;

use App\Services\FirmsService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class FetchHotspots extends Command
{
    protected $signature = 'smoke:hotspots {--from=} {--to=} {--source=VIIRS_SNPP_SP}';
    protected $description = 'Ambil titik api NASA FIRMS (live, atau historis dengan --from dan --to)';

    public function handle(FirmsService $svc): int
    {
        try {
            // Mode live: 3 hari terakhir, produk NRT
            if (!$this->option('from')) {
                $n = $svc->sync('VIIRS_SNPP_NRT', now()->subDays(2)->toDateString(), 3);
                $this->info("{$n} titik api (live) tersimpan");
                return self::SUCCESS;
            }

            // Mode historis: dipotong per 5 hari
            $d   = Carbon::parse($this->option('from'))->startOfDay();
            $end = Carbon::parse($this->option('to') ?: $this->option('from'))->startOfDay();
            $total = 0;
            while ($d <= $end) {
                $days = (int) min(5, $d->diffInDays($end) + 1);
                $n = $svc->sync($this->option('source'), $d->toDateString(), $days);
                $total += $n;
                $this->line("{$d->toDateString()} (+{$days} hari): {$n} titik api");
                $d->addDays($days);
                usleep(300000);
            }
            $this->info("Selesai: {$total} titik api tersimpan");
        } catch (\Throwable $e) {
            $this->error('GAGAL: ' . $e->getMessage());
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}