@php
    $rp = fn ($num) => 'Rp '.number_format((float) ($num ?? 0), 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tutup Kasir {{ $titleLabel }} {{ $dateLabel }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f1f5f9;font-family:Arial, Helvetica, sans-serif;color:#1e293b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f1f5f9;padding:24px 0;">
        <tr>
            <td align="center">
                <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
                    <tr>
                        <td style="background-color:#0f172a;padding:20px 28px;">
                            <p style="margin:0;color:#94a3b8;font-size:12px;letter-spacing:.08em;text-transform:uppercase;">Laporan Tutup Kasir</p>
                            <h1 style="margin:4px 0 0;color:#ffffff;font-size:18px;">TUTUP KASIR {{ mb_strtoupper($titleLabel) }} {{ mb_strtoupper($dateLabel) }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 28px 8px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                                @php
                                    $showStore = $summary['show_store'] ?? true;
                                    $showPhotobox = $summary['show_photobox'] ?? true;
                                @endphp
                                @if ($showStore)
                                <tr>
                                    <td style="padding:6px 0;color:#64748b;width:40%;">Cash</td>
                                    <td style="padding:6px 0;text-align:right;font-weight:600;">{{ $rp($summary['cash']) }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:6px 0;color:#64748b;">QRIS Toko <span style="font-size:12px;color:#94a3b8;">(kasir)</span></td>
                                    <td style="padding:6px 0;text-align:right;font-weight:600;">{{ $rp($summary['qris']) }}</td>
                                </tr>
                                @endif
                                @if ($showPhotobox)
                                <tr>
                                    <td style="padding:6px 0;color:#64748b;">QRIS Photobox <span style="font-size:12px;color:#94a3b8;">({{ (int) ($summary['photobox_count'] ?? 0) }} transaksi)</span></td>
                                    <td style="padding:6px 0;text-align:right;font-weight:600;">{{ $rp($summary['photobox'] ?? 0) }}</td>
                                </tr>
                                @endif
                                <tr>
                                    <td style="padding:10px 0 6px;color:#0f172a;border-top:1px solid #e2e8f0;font-weight:700;">Total Penjualan</td>
                                    <td style="padding:10px 0 6px;text-align:right;border-top:1px solid #e2e8f0;font-weight:700;">{{ $rp($summary['total']) }}</td>
                                </tr>
                                @if ($showStore && $showPhotobox)
                                <tr>
                                    <td style="padding:2px 0 2px 12px;font-size:12px;color:#94a3b8;">↳ dari Kasir (manual): Cash + QRIS Toko</td>
                                    <td style="padding:2px 0;text-align:right;font-size:12px;color:#94a3b8;">{{ $rp((int) ($summary['cash'] ?? 0) + (int) ($summary['qris'] ?? 0)) }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:2px 0 8px 12px;font-size:12px;color:#94a3b8;">↳ dari App Photobox (booth)</td>
                                    <td style="padding:2px 0 8px;text-align:right;font-size:12px;color:#94a3b8;">{{ $rp($summary['photobox'] ?? 0) }}</td>
                                </tr>
                                @endif
                                @if ($showStore)
                                <tr>
                                    <td style="padding:6px 0;color:#64748b;">Pengeluaran</td>
                                    <td style="padding:6px 0;text-align:right;font-weight:600;color:#b45309;">{{ $rp($summary['expense']) }}</td>
                                </tr>
                                @endif
                            </table>

                            @if ($showStore)
                            @php
                                $recap = $summary['items'] ?? ['groups' => [], 'totals' => ['net_qty' => 0, 'net_revenue' => 0, 'returned' => 0]];
                                $diff = (int) ($summary['store_total'] ?? $summary['total'] ?? 0) - (int) ($recap['totals']['net_revenue'] ?? 0);
                            @endphp
                            <div style="margin-top:16px;">
                                <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">Item Terjual · KASIR (manual)</p>
                                <p style="margin:0 0 6px;font-size:11px;color:#94a3b8;">Dijual lewat kasir toko (Cash / QRIS Toko). Tidak termasuk sesi dari app photobox.</p>
                                @if (empty($recap['groups']))
                                    <p style="margin:0;font-size:14px;color:#94a3b8;">Belum ada item terjual pada shift ini.</p>
                                @else
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border:1px solid #e2e8f0;border-radius:10px;">
                                        <tr>
                                            <td style="padding:6px 12px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;">Item</td>
                                            <td style="padding:6px 8px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;text-align:right;">Jumlah</td>
                                            <td style="padding:6px 12px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;text-align:right;">Nominal</td>
                                            @if ($pbX['voucher'])<td style="{{ $pbTh }}">Voucher</td>@endif
                                            @if ($pbX['test'])<td style="{{ $pbTh }}color:#b45309;">Test</td>@endif
                                        </tr>
                                        @foreach ($recap['groups'] as $group)
                                            <tr>
                                                <td style="padding:8px 12px;background-color:#f1f5f9;font-weight:700;color:#0f172a;">{{ $group['category'] }}</td>
                                                <td style="padding:8px 8px;background-color:#f1f5f9;text-align:right;font-weight:700;color:#0f172a;">{{ $group['net_qty'] }}</td>
                                                <td style="padding:8px 12px;background-color:#f1f5f9;text-align:right;font-weight:700;color:#0f172a;white-space:nowrap;">{{ $rp($group['net_revenue']) }}</td>
                                            </tr>
                                            @foreach ($group['items'] as $item)
                                                <tr>
                                                    <td style="padding:6px 12px;color:#334155;border-top:1px solid #f1f5f9;">
                                                        {{ $item['title'] }}
                                                        @if ($item['returned'] > 0)
                                                            <span style="color:#b45309;font-size:12px;">(retur {{ $item['returned'] }})</span>
                                                        @endif
                                                    </td>
                                                    <td style="padding:6px 8px;text-align:right;font-weight:600;color:#0f172a;border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $item['net_qty'] }}</td>
                                                    <td style="padding:6px 12px;text-align:right;color:#475569;border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $rp($item['net_revenue']) }}</td>
                                                </tr>
                                            @endforeach
                                        @endforeach
                                        <tr>
                                            <td style="padding:10px 12px;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">Total item kasir</td>
                                            <td style="padding:10px 8px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">{{ $recap['totals']['net_qty'] }}</td>
                                            <td style="padding:10px 12px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;white-space:nowrap;">{{ $rp($recap['totals']['net_revenue']) }}</td>
                                        </tr>
                                        @if ($diff !== 0)
                                            <tr>
                                                <td colspan="2" style="padding:6px 12px 10px;font-size:12px;color:#94a3b8;">Selisih dengan penjualan toko (Cash + Qris)<br>(ongkir, retur, atau transaksi belum lunas)</td>
                                                <td style="padding:6px 12px 10px;text-align:right;font-size:12px;color:#94a3b8;white-space:nowrap;vertical-align:top;">{{ $diff < 0 ? '-' : '' }}{{ $rp(abs($diff)) }}</td>
                                            </tr>
                                        @endif
                                    </table>
                                @endif
                            </div>
                            @endif

                            @if ($showPhotobox)
                            @php
                                $pbRecap = $summary['photobox_recap'] ?? ['sessions' => 0, 'items' => []];
                                $pbX = $pbRecap['extras'] ?? ['voucher' => false, 'test' => false];
                                $pbCols = ($pbX['voucher'] ? 1 : 0) + ($pbX['test'] ? 1 : 0);
                                $pbTh = 'padding:6px 8px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;text-align:right;';
                            @endphp
                            <div style="margin-top:16px;">
                                <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">Photobox · dari APP booth</p>
                                <p style="margin:0 0 6px;font-size:11px;color:#94a3b8;">Per studio. <b>Sesi + Nominal</b> = QRIS yang lunas (masuk total penjualan).@if ($pbX['voucher']) <b>Voucher</b> = sesi lunas tanpa bayar (Rp 0).@endif @if ($pbX['test']) <b>Test</b> = uji coba / sandbox.@endif @if ($pbCols) Voucher dan Test tidak masuk total penjualan.@endif</p>
                                @if (empty($pbRecap['items']))
                                    <p style="margin:0;font-size:14px;color:#94a3b8;">Belum ada sesi photobox pada shift ini.</p>
                                @else
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border:1px solid #e2e8f0;border-radius:10px;">
                                        <tr>
                                            <td style="padding:6px 12px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;">Studio</td>
                                            <td style="padding:6px 8px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;text-align:right;">Sesi</td>
                                            <td style="padding:6px 12px;font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.05em;text-align:right;">Nominal</td>
                                        </tr>
                                        @php $pbHasStores = ! empty($pbRecap['stores']); $pbLastStore = '__none__'; @endphp
                                        @foreach ($pbRecap['items'] as $pbItem)
                                            @php $pbSub = (bool) ($pbItem['sub'] ?? false); @endphp
                                            @if ($pbHasStores && ! $pbSub && ($pbItem['store'] ?? null) !== $pbLastStore)
                                                @php
                                                    $pbLastStore = $pbItem['store'] ?? null;
                                                    $pbStoreRow = collect($pbRecap['stores'])->first(fn ($x) => ($x['name'] ?? null) === $pbLastStore);
                                                @endphp
                                                <tr>
                                                    <td style="padding:6px 12px;background:#f1f5f9;font-size:12px;font-weight:700;color:#334155;text-transform:uppercase;letter-spacing:.04em;border-top:1px solid #e2e8f0;">{{ $pbLastStore ? (str_starts_with(mb_strtolower($pbLastStore), 'toko') ? $pbLastStore : 'Toko '.$pbLastStore) : 'Tanpa toko' }}</td>
                                                    <td style="padding:6px 8px;background:#f1f5f9;text-align:right;font-size:12px;font-weight:700;color:#64748b;border-top:1px solid #e2e8f0;">{{ $pbStoreRow['qty'] ?? '' }}</td>
                                                    <td style="padding:6px 12px;background:#f1f5f9;text-align:right;font-size:12px;font-weight:700;color:#64748b;border-top:1px solid #e2e8f0;white-space:nowrap;">{{ $pbStoreRow ? $rp($pbStoreRow['revenue']) : '' }}</td>
                                                    @if ($pbX['voucher'])<td style="padding:6px 8px;background:#f1f5f9;text-align:right;font-size:12px;font-weight:700;color:#64748b;border-top:1px solid #e2e8f0;">{{ $pbStoreRow['voucher'] ?? '' }}</td>@endif
                                                    @if ($pbX['test'])<td style="padding:6px 8px;background:#f1f5f9;text-align:right;font-size:12px;font-weight:700;color:#b45309;border-top:1px solid #e2e8f0;">{{ $pbStoreRow['test'] ?? '' }}</td>@endif
                                                </tr>
                                            @endif
                                            <tr>
                                                <td style="padding:{{ $pbSub ? '3px 12px 3px 28px' : '6px 12px' }};color:{{ $pbSub ? '#b45309' : '#334155' }};font-size:{{ $pbSub ? '12px' : '14px' }};border-top:1px solid #f1f5f9;">{{ $pbSub ? '↳ ' : '' }}{{ $pbItem['name'] }}</td>
                                                <td style="padding:{{ $pbSub ? '3px 8px' : '6px 8px' }};text-align:right;font-weight:{{ $pbSub ? '400' : '600' }};color:{{ $pbSub ? '#b45309' : '#0f172a' }};font-size:{{ $pbSub ? '12px' : '14px' }};border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $pbItem['qty'] }}</td>
                                                <td style="padding:{{ $pbSub ? '3px 12px' : '6px 12px' }};text-align:right;color:{{ $pbSub ? '#b45309' : '#475569' }};font-size:{{ $pbSub ? '12px' : '14px' }};border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $rp($pbItem['revenue']) }}</td>
                                                @if ($pbX['voucher'])<td style="padding:{{ $pbSub ? '3px 8px' : '6px 8px' }};text-align:right;color:#475569;font-size:{{ $pbSub ? '12px' : '14px' }};border-top:1px solid #f1f5f9;">{{ $pbSub ? '' : (($pbItem['voucher'] ?? 0) ?: '-') }}</td>@endif
                                                @if ($pbX['test'])<td style="padding:{{ $pbSub ? '3px 8px' : '6px 8px' }};text-align:right;color:#b45309;font-size:{{ $pbSub ? '12px' : '14px' }};border-top:1px solid #f1f5f9;">{{ $pbSub ? '' : (($pbItem['test'] ?? 0) ?: '-') }}</td>@endif
                                            </tr>
                                        @endforeach
                                        <tr>
                                            <td style="padding:10px 12px;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">Total photobox</td>
                                            <td style="padding:10px 8px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">{{ $pbRecap['sessions'] }}</td>
                                            <td style="padding:10px 12px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;white-space:nowrap;">{{ $rp($pbRecap['revenue']) }}</td>
                                            @if ($pbX['voucher'])<td style="padding:10px 8px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">{{ $pbRecap['voucher_total'] ?? 0 }}</td>@endif
                                            @if ($pbX['test'])<td style="padding:10px 8px;text-align:right;font-weight:700;color:#b45309;border-top:1px solid #e2e8f0;">{{ $pbRecap['test_total'] ?? 0 }}</td>@endif
                                        </tr>
                                    </table>
                                @endif
                            </div>

                            @php $pbExtra = $summary['photobox_extras'] ?? ['voucher' => null, 'test' => null]; @endphp
                            @if (! empty($pbExtra['voucher']))
                            <div style="margin-top:16px;">
                                <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">Voucher dipakai · per kode</p>
                                <p style="margin:0 0 6px;font-size:11px;color:#94a3b8;">Rincian kode voucher dari kolom Voucher di atas.</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;border:1px solid #e2e8f0;border-radius:10px;">
                                    @foreach ($pbExtra['voucher']['items'] as $vx)
                                        <tr>
                                            <td style="padding:6px 12px;color:#334155;border-top:1px solid #f1f5f9;">{{ $vx['code'] }}</td>
                                            <td style="padding:6px 12px;text-align:right;font-weight:600;color:#0f172a;border-top:1px solid #f1f5f9;">{{ $vx['qty'] }}</td>
                                        </tr>
                                    @endforeach
                                    <tr>
                                        <td style="padding:10px 12px;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">Total voucher</td>
                                        <td style="padding:10px 12px;text-align:right;font-weight:700;color:#0f172a;border-top:1px solid #e2e8f0;">{{ $pbExtra['voucher']['count'] }}</td>
                                    </tr>
                                </table>
                            </div>
                            @elseif (array_key_exists('voucher', $pbExtra) && $pbExtra['voucher'] !== null)
                            <div style="margin-top:16px;"><p style="margin:0;font-size:12px;color:#94a3b8;">Voucher / gratis: tidak ada pada shift ini.</p></div>
                            @endif

                            @php
                                $pbDetail = $summary['photobox_detail'] ?? ['rows' => [], 'counts' => []];
                                $dCount = $pbDetail['counts'] ?? [];
                                $dKind = ['qris' => ['QRIS', '#0f172a'], 'voucher' => ['Voucher', '#7c3aed'], 'test' => ['TEST', '#b45309']];
                                $dStatus = ['paid' => ['Lunas', '#047857'], 'pending' => ['Menunggu', '#b45309'], 'expired' => ['Kedaluwarsa', '#64748b'], 'failed' => ['Gagal', '#be123c'], 'refunded' => ['Refund', '#7c3aed']];
                            @endphp
                            <div style="margin-top:16px;">
                                <p style="margin:0 0 6px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">Rincian semua transaksi photobox</p>
                                @if (empty($pbDetail['rows']))
                                    <p style="margin:0;font-size:12px;color:#94a3b8;">Tidak ada transaksi photobox pada shift ini.</p>
                                @else
                                    <p style="margin:0 0 6px;font-size:11px;color:#94a3b8;">{{ $dCount['all'] ?? 0 }} transaksi: {{ $dCount['paid'] ?? 0 }} lunas, {{ $dCount['voucher'] ?? 0 }} voucher, {{ $dCount['test'] ?? 0 }} test, {{ $dCount['unpaid'] ?? 0 }} belum lunas. Hanya untuk dilihat; tidak masuk total penjualan di atas kecuali yang lunas bernominal.</p>
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;border:1px solid #e2e8f0;border-radius:10px;">
                                        <tr style="background-color:#f8fafc;color:#64748b;">
                                            <td style="padding:6px 8px;">Jam</td>
                                            <td style="padding:6px 8px;">No. transaksi</td>
                                            <td style="padding:6px 8px;">Studio</td>
                                            <td style="padding:6px 8px;">Jenis</td>
                                            <td style="padding:6px 8px;text-align:right;">Nominal</td>
                                            <td style="padding:6px 8px;">Status</td>
                                        </tr>
                                        @foreach ($pbDetail['rows'] as $dr)
                                            @php $k = $dKind[$dr['kind']] ?? ['-', '#0f172a']; $st = $dStatus[$dr['status']] ?? [$dr['status'], '#64748b']; @endphp
                                            <tr>
                                                <td style="padding:5px 8px;color:#475569;border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $dr['time'] }}</td>
                                                <td style="padding:5px 8px;color:#334155;border-top:1px solid #f1f5f9;">{{ $dr['order_no'] }}</td>
                                                <td style="padding:5px 8px;color:#334155;border-top:1px solid #f1f5f9;">{{ $dr['studio'] }}@if (($dr['mode'] ?? '') === 'addprint') <span style="color:#94a3b8;">(add print)</span>@endif</td>
                                                <td style="padding:5px 8px;font-weight:600;color:{{ $k[1] }};border-top:1px solid #f1f5f9;">{{ $k[0] }}@if (! empty($dr['voucher_code'])) <span style="font-weight:400;color:#64748b;">{{ $dr['voucher_code'] }}</span>@endif</td>
                                                <td style="padding:5px 8px;text-align:right;color:#0f172a;border-top:1px solid #f1f5f9;white-space:nowrap;">{{ $dr['amount'] > 0 ? $rp($dr['amount']) : '-' }}</td>
                                                <td style="padding:5px 8px;font-weight:600;color:{{ $st[1] }};border-top:1px solid #f1f5f9;">{{ $st[0] }}</td>
                                            </tr>
                                        @endforeach
                                    </table>
                                @endif
                            </div>
                            @endif

                            @if ($showStore)
                            <div style="margin-top:16px;padding:14px 16px;background-color:#f8fafc;border-radius:10px;border:1px solid #e2e8f0;">
                                <p style="margin:0 0 4px;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.05em;">Note</p>
                                <p style="margin:0;font-size:14px;color:#1e293b;white-space:pre-line;">{{ $summary['note'] ?: '-' }}</p>
                            </div>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px 24px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:12px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:14px;">
                                <tr>
                                    <td style="padding:2px 0;">Kasir</td>
                                    <td style="padding:2px 0;text-align:right;">{{ $shift->user?->name ?? '-' }}</td>
                                </tr>
                                                                <tr>
                                    <td style="padding:2px 0;">Cakupan Photobox</td>
                                    <td style="padding:2px 0;text-align:right;">{{ $summary['studio_label'] ?? 'Semua studio' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:2px 0;">Ditutup</td>
                                    <td style="padding:2px 0;text-align:right;">{{ optional($shift->closed_at)->format('d/m/Y H:i') ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:2px 0;">Shift #</td>
                                    <td style="padding:2px 0;text-align:right;">{{ $shift->id }}</td>
                                </tr>
                            </table>
                            <p style="margin:16px 0 0;font-size:11px;color:#cbd5e1;">Email ini dikirim otomatis oleh sistem Popsnap Kasir.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
