<?php

namespace App\Services;

use App\Models\PhotoboxTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Setiap kali layar bayar di booth membuat QR, booth mencatat satu transaksi baru. Tamu yang mundur / telat / bikin QR ulang
 * jadi meninggalkan beberapa baris Menunggu / Kedaluwarsa. Di daftar, percobaan itu dilipat ke baris terakhirnya,
 * tapi tetap bisa dibuka supaya progress pembayaran terlihat. Status tiap baris tetap apa adanya dari booth.
 *
 * Aturan: percobaan yang belum lunas (menunggu / kedaluwarsa / gagal) dianggap bagian dari percobaan berikutnya kalau studio,
 * jumlah, jenis (photo / addprint ...) dan status uji-nya sama dan jaraknya paling lama GAP_MINUTES menit.
 * Yang lunas (atau refund) tidak pernah dilipat ke baris lain.
 */
class PhotoboxAttempts
{
    public const GAP_MINUTES = 10;

    public const FOLDABLE = ['pending', 'expired', 'failed'];

    private const AT = 'COALESCE(%s.booth_created_at, %s.created_at)';

    private static function at(string $alias): string
    {
        return sprintf(self::AT, $alias, $alias);
    }

    private static function diffSeconds(string $from, string $to): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "(CAST(strftime('%s', {$to}) AS INTEGER) - CAST(strftime('%s', {$from}) AS INTEGER))"
            : "TIMESTAMPDIFF(SECOND, {$from}, {$to})";
    }

    /** Sisakan baris yang tampil: bukan percobaan gagal-bayar, atau percobaan terakhir (belum ada percobaan sesudahnya). */
    public static function onlyHeads(Builder $q): Builder
    {
        $t = (new PhotoboxTransaction)->getTable();
        $gap = self::GAP_MINUTES * 60;
        $diff = self::diffSeconds(self::at($t), self::at('s'));
        $foldable = "'".implode("','", self::FOLDABLE)."'";

        return $q->where(function ($w) use ($t, $gap, $diff, $foldable) {
            $w->whereNotIn("{$t}.status", self::FOLDABLE)
                ->orWhereRaw("NOT EXISTS (SELECT 1 FROM {$t} s WHERE s.deleted_at IS NULL AND s.id <> {$t}.id
                    AND s.studio_id = {$t}.studio_id AND s.amount = {$t}.amount AND COALESCE(s.mode,'') = COALESCE({$t}.mode,'')
                    AND s.is_test = {$t}.is_test
                    AND ({$diff} > 0 OR ({$diff} = 0 AND s.id > {$t}.id)) AND {$diff} <= {$gap})");
        });
    }

    /**
     * Percobaan yang dilipat ke tiap baris tampil, urut dari yang paling awal.
     *
     * @param  iterable<int,array{id:int,studio_id:?int,amount:int,mode:?string,is_test:bool,at:?string}>  $heads
     * @param  callable|null  $scope  menambah batasan hak lihat ke query percobaan
     * @return array<int,array<int,array{id:int,order_no:string,status:string,at:?string}>> id baris tampil => daftar percobaan
     */
    public static function childrenFor(iterable $heads, ?callable $scope = null): array
    {
        $heads = collect($heads)->filter(fn ($h) => $h['at'] && $h['studio_id'])->values();
        if ($heads->isEmpty()) {
            return [];
        }
        $gap = self::GAP_MINUTES * 60;
        $from = $heads->min('at');
        $to = $heads->max('at');
        $cands = PhotoboxTransaction::query()
            ->whereIn('status', self::FOLDABLE)
            ->whereIn('studio_id', $heads->pluck('studio_id')->unique()->all())
            ->whereIn('amount', $heads->pluck('amount')->unique()->all())
            ->whereRaw(self::at('photobox_transactions').' >= ?', [\Carbon\Carbon::parse($from)->subHours(3)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')])
            ->whereRaw(self::at('photobox_transactions').' <= ?', [\Carbon\Carbon::parse($to)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')])
            ->when($scope, fn ($q) => $scope($q))
            ->get(['id', 'order_no', 'status', 'studio_id', 'amount', 'mode', 'is_test', 'booth_created_at', 'created_at'])
            ->map(fn ($c) => [
                'id' => (int) $c->id, 'order_no' => $c->order_no, 'status' => $c->status, 'studio_id' => (int) $c->studio_id,
                'amount' => (int) $c->amount, 'mode' => (string) $c->mode, 'is_test' => (bool) $c->is_test,
                'ts' => ($c->booth_created_at ?? $c->created_at)->getTimestamp(),
                'at' => ($c->booth_created_at ?? $c->created_at)->toIso8601String(),
            ]);
        $headIds = $heads->pluck('id')->all();
        $taken = [];
        $out = [];
        foreach ($heads->sortByDesc('at') as $h) {
            $key = fn ($x) => [$x['studio_id'], (int) $x['amount'], (string) ($x['mode'] ?? ''), (bool) $x['is_test']];
            $cursor = \Carbon\Carbon::parse($h['at'])->getTimestamp();
            $mine = [];
            $pool = $cands->filter(fn ($c) => $key($c) === $key($h) && $c['id'] !== $h['id'] && ! in_array($c['id'], $headIds, true))
                ->sortByDesc(fn ($c) => $c['ts'].'-'.str_pad((string) $c['id'], 12, '0', STR_PAD_LEFT));
            // Baris tampil lain (mis. tamu berikutnya yang lunas) yang sejenis: percobaan di sebelum baris itu miliknya, bukan milik kita.
            $blockers = $heads->filter(fn ($o) => $o['id'] !== $h['id'] && $key($o) === $key($h))
                ->map(fn ($o) => \Carbon\Carbon::parse($o['at'])->getTimestamp())->filter(fn ($ts) => $ts <= $cursor)->all();
            foreach ($pool as $c) {
                if (isset($taken[$c['id']]) || $c['ts'] > $cursor || $cursor - $c['ts'] > $gap) {
                    continue;
                }
                if ($blockers && max($blockers) >= $c['ts']) {
                    break;
                }
                $mine[] = ['id' => $c['id'], 'order_no' => $c['order_no'], 'status' => $c['status'], 'at' => $c['at']];
                $taken[$c['id']] = true;
                $cursor = $c['ts'];
            }
            if ($mine) {
                $out[$h['id']] = array_reverse($mine);
            }
        }

        return $out;
    }
}
