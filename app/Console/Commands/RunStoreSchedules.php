<?php

namespace App\Console\Commands;

use App\Services\StoreScheduleService;
use Illuminate\Console\Command;

class RunStoreSchedules extends Command
{
    protected $signature = 'cashier-shifts:run-schedule {--dry-run : Tampilkan saja tanpa membuka / menutup / mengirim email}';

    protected $description = 'Buka dan tutup shift kasir otomatis sesuai jadwal toko (Pengguna > Jadwal & laporan toko).';

    public function handle(StoreScheduleService $service): int
    {
        $r = $service->tick(null, (bool) $this->option('dry-run'));
        if ($r['opened'] || $r['closed'] || $r['emailed']) {
            $this->info("Jadwal toko: {$r['opened']} shift dibuka, {$r['closed']} ditutup, {$r['emailed']} email laporan terkirim.");
        }

        return self::SUCCESS;
    }
}
