<?php

namespace App\Mail;

use App\Models\CashierShift;
use App\Models\PhotoboxStore;
use App\Models\PhotoboxStoreSchedule;
use App\Services\CashierShiftService;
use App\Services\StoreScheduleService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CashierShiftClosingReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Nama bulan Bahasa Indonesia, tidak bergantung pada locale server supaya
     * format tanggal di judul & isi email selalu konsisten "11 JULI 2026".
     */
    private const MONTHS_ID = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public array $summary;

    public string $dateLabel;

    /** Nama toko + nama akun kasir untuk judul, supaya email beberapa toko / akun mudah dibedakan. */
    public string $titleLabel;

    public function __construct(public CashierShift $cashierShift)
    {
        // Tanggal judul = tanggal shift DIBUKA (hari kerja), bukan tanggal tutup: shift yang ditutup lewat tengah malam / besok paginya tetap berjudul hari kerjanya.
        $referenceDate = $this->cashierShift->opened_at ?? $this->cashierShift->closed_at ?? now();
        $this->dateLabel = sprintf(
            '%d %s %d',
            $referenceDate->day,
            self::MONTHS_ID[(int) $referenceDate->month],
            $referenceDate->year
        );

        $this->summary = $this->buildSummary();
        $this->titleLabel = $this->buildTitleLabel();
    }

    public function envelope(): Envelope
    {
        $suffix = match ($this->summary['source'] ?? 'all') {
            PhotoboxStoreSchedule::SOURCE_MANUAL => ' (KASIR)',
            PhotoboxStoreSchedule::SOURCE_PHOTOBOX => ' (PHOTOBOX)',
            default => ' (KASIR + PHOTOBOX)',
        };

        // Pengirim per toko (opsional). Kosong = MAIL_FROM_ADDRESS / MAIL_FROM_NAME server.
        $mail = app(StoreScheduleService::class)->mailSettingsFor($this->cashierShift->photobox_store_id);
        $from = $mail['from_address']
            ? new Address($mail['from_address'], $mail['from_name'] ?? config('mail.from.name'))
            : null;

        return new Envelope(
            from: $from,
            subject: mb_strtoupper("Tutup Kasir {$this->titleLabel} {$this->dateLabel}").$suffix,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cashier-shifts.closing-report',
            with: [
                'shift' => $this->cashierShift,
                'summary' => $this->summary,
                'dateLabel' => $this->dateLabel,
                'titleLabel' => $this->titleLabel,
                'storeLabel' => config('cashier_shift_report.store_label', 'POPSNAP'),
            ],
        );
    }

    /** "<Nama toko> - <Nama akun>"; kalau shift belum terikat toko, pakai label bawaan (POPSNAP). Nama yang sama tidak diulang. */
    private function buildTitleLabel(): string
    {
        $shift = $this->cashierShift;
        $store = $shift->photobox_store_id ? trim((string) PhotoboxStore::query()->whereKey($shift->photobox_store_id)->value('name')) : '';
        $store = $store !== '' ? $store : (string) config('cashier_shift_report.store_label', 'POPSNAP');
        $who = trim((string) $shift->user?->name);

        return ($who !== '' && strcasecmp($who, $store) !== 0) ? "{$store} - {$who}" : $store;
    }

    /** Voucher / transaksi uji hanya dilaporkan bila toko menyalakannya (Jadwal & laporan toko). */
    private function buildExtras(CashierShiftService $service, CashierShift $shift): array
    {
        $opt = app(StoreScheduleService::class)->reportExtrasFor($shift->photobox_store_id);

        // Test sudah tampil sebagai kolom di rekap per studio; di sini cukup rincian kode voucher.
        return $service->calculatePhotoboxExtras($shift, $opt['voucher'], false);
    }

    private function buildSummary(): array
    {
        $shift = $this->cashierShift;

        $service = app(CashierShiftService::class);

        $cash = (int) $shift->cash_sales_total;
        $qris = (int) $shift->non_cash_sales_total;
        $storeTotal = $cash + $qris;
        // Penjualan booth Photobox (lunas, bukan transaksi uji) selama shift ikut masuk laporan.
        $photobox = $service->photoboxTotalsFor($shift);
        $photoboxTotal = $photobox['photobox_sales_total'];

        // Sumber isi laporan diatur per toko (Jadwal & laporan toko): keduanya | kasir manual saja | photobox saja.
        $source = app(StoreScheduleService::class)->reportSourceFor($shift);
        $showStore = $source !== PhotoboxStoreSchedule::SOURCE_PHOTOBOX;
        $showPhotobox = $source !== PhotoboxStoreSchedule::SOURCE_MANUAL;
        $opt = app(StoreScheduleService::class)->reportExtrasFor($shift->photobox_store_id);
        if (! $showStore) {
            $cash = 0;
            $qris = 0;
            $storeTotal = 0;
        }
        if (! $showPhotobox) {
            $photoboxTotal = 0;
        }
        $total = $storeTotal + $photoboxTotal;
        $expense = $showStore ? (int) $shift->expense_total : 0;

        return [
            'source' => $source,
            'show_store' => $showStore,
            'show_photobox' => $showPhotobox,
            'cash' => $cash,
            'qris' => $qris,
            'photobox' => $photoboxTotal,
            'photobox_count' => $showPhotobox ? $photobox['photobox_transactions_count'] : 0,
            'photobox_recap' => $showPhotobox ? $service->calculatePhotoboxRecap($shift, $opt['voucher'], $opt['test']) : ['sessions' => 0, 'items' => []],
            'photobox_extras' => $showPhotobox ? $this->buildExtras($service, $shift) : ['voucher' => null, 'test' => null],
            'photobox_detail' => $showPhotobox ? $service->calculatePhotoboxDetail($shift) : ['rows' => [], 'counts' => []],
            'studios' => $service->studiosOf($shift),
            'studio_label' => $service->scopeLabel($shift),
            'store_total' => $storeTotal,
            'total' => $total,
            'expense' => $expense,
            'note' => $showStore ? $shift->expense_notes : null,
            // Rekap item terjual (per kategori) supaya penerima laporan langsung tahu paket apa saja yang laku.
            'items' => $showStore ? $service->calculateItemRecap($shift) : null,
        ];
    }
}
