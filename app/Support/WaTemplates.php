<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Semua template pesan WhatsApp di kasir, dikelompokkan per menu asalnya.
 * Diubah di Pengaturan > Sapaan WhatsApp. Variabel ditulis {nama}; yang tidak dikenal dibiarkan apa adanya.
 * 'required' = variabel yang wajib ada supaya pesan tetap berguna (mis. {link}).
 */
class WaTemplates
{
    public const KEY_PREFIX = 'wa_tpl_';

    /** @return array<int,array{group:string,hint:string,items:array<string,array<string,mixed>>}> */
    public static function groups(): array
    {
        $inv = ['invoice' => 'Nomor invoice'];
        $rec = $inv + ['total' => 'Total tagihan (Rp)', 'sisa' => 'Sisa tagihan (Rp)', 'jatuh_tempo' => 'Tanggal jatuh tempo'];

        return [
            ['group' => 'Transaksi Photobox', 'hint' => 'Menu Transaksi Photobox, tombol Kirim link.', 'items' => [
                'gallery' => ['label' => 'Kirim link galeri', 'required' => 'link', 'vars' => ['nama' => "Nama pelanggan, 'kak' bila kosong", 'brand' => 'Popsnap / Papyrus (ikut link galeri)', 'link' => 'Link galeri', 'batas' => 'Kalimat masa aktif link (kosong bila tidak diketahui)'],
                    'default' => "Hii {nama}! Terima kasih sudah seru-seruan bareng {brand}!\nIni soft file foto kamu, yuk langsung dilihat dan diunduh:\n{link}{batas}\n\nSemoga hasilnya bikin senyum-senyum sendiri. Kami tunggu kamu lagi di {brand}, siap bergaya lebih seru!"],
            ]],
            ['group' => 'Pelanggan', 'hint' => 'Menu Pelanggan, ikon WhatsApp di data pelanggan.', 'items' => [
                'customer' => ['label' => 'Sapaan pelanggan', 'vars' => ['nama' => "Nama depan pelanggan, 'kak' bila kosong", 'brand' => 'Popsnap'],
                    'default' => "Hii {nama}! Thanks for stopping by {brand}! Here's your photobox soft file Hope you had tons of fun, come again soon"],
            ]],
            ['group' => 'Riwayat Transaksi', 'hint' => 'Menu Riwayat Transaksi, tombol Bagikan ke WhatsApp.', 'items' => [
                'history_invoice' => ['label' => 'Bagikan invoice', 'required' => 'link', 'vars' => $inv + ['link' => 'Link invoice publik'],
                    'default' => 'Invoice {invoice}: {link}'],
            ]],
            ['group' => 'Piutang', 'hint' => 'Menu Piutang, halaman detail piutang, tombol bagikan.', 'items' => [
                'receivable_share' => ['label' => 'Bagikan piutang', 'vars' => $rec,
                    'default' => 'Invoice {invoice} - Total {total} - Sisa {sisa}'],
            ]],
            ['group' => 'CRM', 'hint' => 'Menu CRM: kampanye dan pengingat otomatis. Isi kampanye promo tetap diatur di kampanye masing-masing.', 'items' => [
                'crm_invoice' => ['label' => 'Bagikan invoice (kampanye invoice)', 'required' => 'link', 'vars' => $inv + ['link' => 'Link invoice publik'],
                    'default' => 'Invoice {invoice}: {link}'],
                'crm_receivable_share' => ['label' => 'Bagikan piutang (kampanye piutang)', 'vars' => $rec,
                    'default' => 'Pengingat piutang {invoice}. Sisa tagihan {sisa}. Jatuh tempo: {jatuh_tempo}'],
                'crm_receivable_reminder' => ['label' => 'Pengingat piutang otomatis', 'vars' => $rec + ['alasan' => "'jatuh tempo' atau 'overdue'"],
                    'default' => 'Pengingat {alasan} untuk invoice {invoice}. Sisa tagihan {sisa}. Jatuh tempo {jatuh_tempo}.'],
                'crm_inactive' => ['label' => 'Pelanggan lama tidak berkunjung', 'vars' => ['nama' => 'Nama pelanggan'],
                    'default' => 'Halo {nama}, kami merindukan kunjungan Anda. Yuk belanja lagi hari ini.'],
            ]],
        ];
    }

    /** @return array<string,array<string,mixed>> semua item, kunci = nama template */
    public static function items(): array
    {
        $out = [];
        foreach (self::groups() as $g) {
            $out += $g['items'];
        }

        return $out;
    }

    /** @return array<string,string> nama template => teks bawaan */
    public static function defaults(): array
    {
        return array_map(fn ($i) => $i['default'], self::items());
    }

    /** @return array<string,string> nama => teks yang dipakai (kustom, atau bawaan bila kosong) */
    public static function all(): array
    {
        $out = self::defaults();
        if (Schema::hasTable('settings')) {
            $v = Setting::query()->where('key', 'like', self::KEY_PREFIX.'%')->pluck('value', 'key');
            foreach ($out as $name => $_) {
                $t = trim((string) ($v[self::KEY_PREFIX.$name] ?? ''));
                if ($t !== '') {
                    $out[$name] = $t;
                }
            }
        }

        return $out;
    }

    /** Nama brand untuk {brand}: nama utama (domain galeri utama) + nama per subdomain brand galeri, mis. papyrus => "Papyrus Studio". */
    public static function brands(): array
    {
        $out = ['default' => 'Popsnap', 'map' => []];
        if (Schema::hasTable('settings')) {
            $raw = Setting::query()->where('key', 'wa_brands')->value('value');
            $j = json_decode((string) $raw, true);
            if (is_array($j)) {
                $out['default'] = trim((string) ($j['default'] ?? '')) ?: 'Popsnap';
                foreach ((array) ($j['map'] ?? []) as $slug => $name) {
                    if (trim((string) $name) !== '') {
                        $out['map'][strtolower((string) $slug)] = trim((string) $name);
                    }
                }
            }
        }

        return $out;
    }

    public static function get(string $name): string
    {
        return self::all()[$name] ?? (self::defaults()[$name] ?? '');
    }

    /** @param array<string,scalar|null> $vars */
    public static function fill(string $template, array $vars): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn ($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $template);
    }
}
