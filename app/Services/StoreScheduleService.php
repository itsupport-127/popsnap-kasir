<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\PhotoboxStoreSchedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Buka / tutup shift otomatis per toko sesuai jadwal, dan pilihan isi laporan email (kasir manual / photobox / keduanya).
 * Dijalankan tiap menit oleh `cashier-shifts:run-schedule`. Semua jam memakai zona waktu aplikasi (APP_TIMEZONE).
 * Tidak ada baris jadwal untuk sebuah toko = tidak ada otomatisasi (perilaku lama).
 */
class StoreScheduleService
{
    public function __construct(private CashierShiftService $shifts, private AuditLogService $audit) {}

    public function schemaReady(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('photobox_store_schedules');
    }

    /**
     * Penerima & pengirim email laporan untuk toko ini. Kosong / belum ada kolom = pakai bawaan server.
     *
     * @return array{recipients: array<int,string>, from_address: ?string, from_name: ?string}
     */
    public function mailSettingsFor(?int $storeId): array
    {
        $out = ['recipients' => [], 'from_address' => null, 'from_name' => null];
        if (! $storeId || ! $this->schemaReady()) {
            return $out;
        }
        static $hasCols = null;
        $hasCols ??= Schema::hasColumn('photobox_store_schedules', 'report_recipients');
        if (! $hasCols) {
            return $out;
        }
        $row = PhotoboxStoreSchedule::query()->where('store_id', $storeId)->first(['report_recipients', 'mail_from_address', 'mail_from_name']);
        if (! $row) {
            return $out;
        }
        $out['recipients'] = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/[\s,;]+/', (string) $row->report_recipients) ?: []),
            fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)
        )));
        $out['from_address'] = filter_var($row->mail_from_address, FILTER_VALIDATE_EMAIL) ? $row->mail_from_address : null;
        $out['from_name'] = trim((string) $row->mail_from_name) ?: null;

        return $out;
    }

    /**
     * Opsi isi laporan toko ini: sertakan transaksi voucher/gratis dan/atau transaksi uji. Bawaan mati (juga bila kolom belum ada).
     *
     * @return array{voucher: bool, test: bool}
     */
    public function reportExtrasFor(?int $storeId): array
    {
        $out = ['voucher' => false, 'test' => false];
        if (! $storeId || ! $this->schemaReady()) {
            return $out;
        }
        static $has = null;
        $has ??= Schema::hasColumn('photobox_store_schedules', 'report_include_voucher');
        if (! $has) {
            return $out;
        }
        $row = PhotoboxStoreSchedule::query()->where('store_id', $storeId)->first(['report_include_voucher', 'report_include_test']);

        return $row ? ['voucher' => (bool) $row->report_include_voucher, 'test' => (bool) $row->report_include_test] : $out;
    }

    /** Sumber isi laporan email untuk shift ini: all | manual | photobox (bawaan all). */
    public function reportSourceFor(CashierShift $shift): string
    {
        if (! $shift->photobox_store_id || ! $this->schemaReady()) {
            return PhotoboxStoreSchedule::SOURCE_ALL;
        }
        $src = PhotoboxStoreSchedule::query()->where('store_id', $shift->photobox_store_id)->value('report_source');

        return in_array($src, PhotoboxStoreSchedule::SOURCES, true) ? $src : PhotoboxStoreSchedule::SOURCE_ALL;
    }

    /**
     * Satu putaran jadwal pada waktu $now. Aman dipanggil berulang (idempoten): shift dibuka paling banyak sekali per hari per toko,
     * dan shift yang sudah tertutup tidak disentuh lagi.
     *
     * @return array{opened: int, closed: int, emailed: int}
     */
    public function tick(?Carbon $now = null, bool $dry = false): array
    {
        $now = ($now ?? now())->copy();
        $out = ['opened' => 0, 'closed' => 0, 'emailed' => 0];
        if (! $this->schemaReady()) {
            return $out;
        }

        PhotoboxStoreSchedule::query()
            ->where(fn ($q) => $q->where('auto_open_enabled', true)->orWhere('auto_close_enabled', true))
            ->with('store:id,name')
            ->get()
            ->each(function (PhotoboxStoreSchedule $sch) use ($now, $dry, &$out) {
                if (! $sch->store) {
                    return;
                }
                if ($sch->auto_close_enabled) {
                    $this->closeDue($sch, $now, $dry, $out);
                }
                if ($sch->auto_open_enabled && $this->openDue($sch, $now, $dry)) {
                    $out['opened']++;
                }
            });

        return $out;
    }

    /** Tutup shift terbuka toko ini yang jam tutup (menurut hari saat shift dibuka) sudah lewat. */
    private function closeDue(PhotoboxStoreSchedule $sch, Carbon $now, bool $dry, array &$out): void
    {
        CashierShift::query()->open()->where('photobox_store_id', $sch->store_id)->with('user:id,name')->get()
            ->each(function (CashierShift $shift) use ($sch, $now, $dry, &$out) {
                $w = $sch->windowFor($shift->opened_at->copy());
                // Shift yang dibuka SETELAH jam tutup hari itu (lembur) tidak ditutup jadwal; batas 48 jam yang lama tetap berlaku.
                if (! $w || $now->lt($w['to']) || $shift->opened_at->gte($w['to'])) {
                    return;
                }
                if ($dry) {
                    $out['closed']++;

                    return;
                }
                $note = 'Ditutup otomatis sesuai jadwal toko '.$sch->store->name.' (jam tutup '.$w['to']->format('H:i').'). Kas fisik belum dihitung — isi lewat "Koreksi kas fisik" di halaman shift.';
                $done = $this->shifts->autoCloseForgottenShift($shift, $note);
                if (! $done) {
                    return;
                }
                $out['closed']++;
                $this->audit->log(
                    event: 'cashier_shift.schedule_closed',
                    module: 'cashier_shift',
                    auditable: $done,
                    description: "Shift #{$done->id} ({$sch->store->name}) ditutup otomatis sesuai jadwal ({$w['to']->format('H:i')}).",
                    meta: ['store' => $sch->store->name, 'cashier' => $done->user?->name],
                );
                if ($sch->auto_email_enabled && $this->emailAuto($done)) {
                    $out['emailed']++;
                }
            });
    }

    /** Kirim laporan email otomatis. Gagal kirim tidak boleh menghentikan jadwal: dicatat saja. */
    private function emailAuto(CashierShift $shift): bool
    {
        try {
            $this->shifts->sendClosingReportEmail($shift, null);

            return true;
        } catch (ValidationException $e) {
            Log::warning("[jadwal toko] email laporan shift #{$shift->id} tidak dikirim: ".collect($e->errors())->flatten()->implode(' '));
        } catch (\Throwable $e) {
            Log::warning("[jadwal toko] email laporan shift #{$shift->id} gagal: ".$e->getMessage());
        }

        return false;
    }

    /** Buka shift otomatis kalau sekarang di dalam jam buka dan belum ada shift toko ini sejak jam buka hari ini. */
    private function openDue(PhotoboxStoreSchedule $sch, Carbon $now, bool $dry): bool
    {
        $w = $sch->windowFor($now);
        if (! $w || $now->lt($w['from']) || $now->gte($w['to']) || ! $sch->open_cashier_id) {
            return false;
        }
        $already = CashierShift::query()->where('photobox_store_id', $sch->store_id)->where('opened_at', '>=', $w['from'])->exists();
        if ($already) {
            return false;
        }
        $failKey = "store-schedule-open-fail:{$sch->store_id}:".$now->toDateString();
        if (Cache::has($failKey)) {
            return false;
        }
        $cashier = User::query()->whereKey($sch->open_cashier_id)->first();
        if (! $cashier) {
            return false;
        }
        if ($dry) {
            return true;
        }
        try {
            $shift = $this->shifts->openShift($cashier, $cashier, (int) $sch->opening_cash, 'Dibuka otomatis sesuai jadwal toko '.$sch->store->name.'.', [], (int) $sch->store_id);
        } catch (ValidationException $e) {
            // mis. akun itu masih punya shift terbuka di toko lain, atau tidak boleh memegang toko ini: coba lagi 10 menit kemudian
            Cache::put($failKey, 1, now()->addMinutes(10));
            Log::warning("[jadwal toko] buka otomatis {$sch->store->name} gagal: ".collect($e->errors())->flatten()->implode(' '));

            return false;
        }
        $this->audit->log(
            event: 'cashier_shift.schedule_opened',
            module: 'cashier_shift',
            auditable: $shift,
            description: "Shift #{$shift->id} ({$sch->store->name}) dibuka otomatis sesuai jadwal ({$w['from']->format('H:i')}) atas nama {$cashier->name}.",
            meta: ['store' => $sch->store->name, 'cashier' => $cashier->name, 'opening_cash' => (int) $sch->opening_cash],
        );

        return true;
    }
}
