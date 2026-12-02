<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Jadwal buka / tutup shift otomatis dan sumber laporan email untuk satu toko photobox. */
class PhotoboxStoreSchedule extends Model
{
    public const SOURCE_ALL = 'all';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_PHOTOBOX = 'photobox';

    public const SOURCES = [self::SOURCE_ALL, self::SOURCE_MANUAL, self::SOURCE_PHOTOBOX];

    public const DAY_NAMES = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

    protected $fillable = [
        'store_id', 'auto_open_enabled', 'auto_close_enabled', 'open_cashier_id', 'opening_cash',
        'days', 'report_source', 'auto_email_enabled', 'report_recipients', 'mail_from_address', 'mail_from_name',
        'report_include_voucher', 'report_include_test',
    ];

    protected $casts = [
        'auto_open_enabled' => 'boolean',
        'auto_close_enabled' => 'boolean',
        'auto_email_enabled' => 'boolean',
        'report_include_voucher' => 'boolean',
        'report_include_test' => 'boolean',
        'opening_cash' => 'integer',
        'days' => 'array',
    ];

    public function store()
    {
        return $this->belongsTo(PhotoboxStore::class, 'store_id');
    }

    public function openCashier()
    {
        return $this->belongsTo(User::class, 'open_cashier_id');
    }

    /** @return array<int, array{open: bool, from: string, to: string}> */
    public static function defaultDays(): array
    {
        return array_fill(0, 7, ['open' => true, 'from' => '09:00', 'to' => '21:00']);
    }

    /** Tujuh hari yang sudah dirapikan (hari yang hilang / rusak memakai bawaan). */
    public function normalizedDays(): array
    {
        $out = [];
        $stored = is_array($this->days) ? $this->days : [];
        foreach (range(0, 6) as $i) {
            $d = is_array($stored[$i] ?? null) ? $stored[$i] : [];
            $from = $this->validTime($d['from'] ?? null) ?? '09:00';
            $to = $this->validTime($d['to'] ?? null) ?? '21:00';
            $out[$i] = ['open' => (bool) ($d['open'] ?? true), 'from' => $from, 'to' => $to];
        }

        return $out;
    }

    /** Jadwal untuk tanggal tertentu; null kalau hari itu libur / jamnya tidak masuk akal. */
    public function windowFor(Carbon $date): ?array
    {
        $d = $this->normalizedDays()[$date->dayOfWeek];
        if (! $d['open'] || $d['to'] <= $d['from']) {
            return null;
        }

        return [
            'from' => $date->copy()->setTimeFromTimeString($d['from'])->startOfMinute(),
            'to' => $date->copy()->setTimeFromTimeString($d['to'])->startOfMinute(),
        ];
    }

    private function validTime(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
    }
}
