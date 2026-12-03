import React, { useEffect, useMemo, useState } from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";
import Swal from "sweetalert2";
import toast from "react-hot-toast";
import DashboardLayout from "@/Layouts/DashboardLayout";
import {
    IconArrowLeft,
    IconCashBanknote,
    IconEye,
    IconMail,
    IconMailForward,
    IconReceipt,
    IconRotateClockwise2,
    IconWallet,
} from "@tabler/icons-react";
import { useAuthorization } from "@/Utils/authorization";

const formatCurrency = (value = 0) =>
    new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(value);

const formatDateTime = (value) => {
    if (!value) return "-";

    return new Intl.DateTimeFormat("id-ID", {
        dateStyle: "full",
        timeStyle: "short",
    }).format(new Date(value));
};

const MONTHS_ID = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

const EXPENSE_PRESETS = ["Beli Galon", "Selisih Kembalian", "Lainnya"];

const appendPreset = (current, label) => {
    const trimmed = (current || "").trim();
    if (!trimmed) return `• ${label}`;
    if (trimmed.includes(label)) return trimmed;
    return `${trimmed}\n• ${label}`;
};

function MetricCard({ title, value, icon: Icon }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div className="flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                <Icon size={18} />
                <span>{title}</span>
            </div>
            <p className="mt-3 text-xl font-semibold text-slate-900 dark:text-white">
                {value}
            </p>
        </div>
    );
}

function ExpensePresetChips({ onPick }) {
    return (
        <div className="flex flex-wrap gap-2">
            {EXPENSE_PRESETS.map((label) => (
                <button
                    key={label}
                    type="button"
                    onClick={() => onPick(label)}
                    className="rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-medium text-amber-700 transition-colors hover:bg-amber-100 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-300"
                >
                    {label}
                </button>
            ))}
        </div>
    );
}

/**
 * Rekap item terjual selama shift, dikelompokkan per kategori, lengkap dengan nominalnya
 * (mis. "Emma's Room 12 = Rp 420.000"). Dipakai di halaman shift dan di preview email laporan.
 * `salesTotal` = Total Penjualan shift; kalau beda dengan total nominal item, selisihnya ditampilkan.
 */
function ItemRecapTable({ recap, salesTotal = null }) {
    const groups = recap?.groups ?? [];

    if (groups.length === 0) {
        return <p className="text-sm text-slate-500 dark:text-slate-400">Belum ada item terjual pada shift ini.</p>;
    }

    const showReturned = (recap.totals?.returned ?? 0) > 0;
    const num = "px-3 py-2 text-right tabular-nums whitespace-nowrap";
    const diff = salesTotal === null ? 0 : salesTotal - recap.totals.net_revenue;
    const money = (value) => `${value < 0 ? "-" : ""}${formatCurrency(Math.abs(value))}`;

    return (
        <div className="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
            <table className="w-full text-sm">
                <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                    <tr>
                        <th className="px-3 py-2 text-left font-semibold">Item</th>
                        {showReturned && <th className="px-3 py-2 text-right font-semibold">Terjual</th>}
                        {showReturned && <th className="px-3 py-2 text-right font-semibold">Retur</th>}
                        <th className="px-3 py-2 text-right font-semibold">{showReturned ? "Bersih" : "Jumlah"}</th>
                        <th className="px-3 py-2 text-right font-semibold">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    {groups.map((group) => (
                        <React.Fragment key={group.category}>
                            <tr className="bg-slate-100/70 dark:bg-slate-800/40">
                                <td className="px-3 py-2 font-semibold text-slate-900 dark:text-white">{group.category}</td>
                                {showReturned && <td className={`${num} font-semibold text-slate-900 dark:text-white`}>{group.qty}</td>}
                                {showReturned && <td className={`${num} font-semibold text-amber-600`}>{group.returned || ""}</td>}
                                <td className={`${num} font-semibold text-slate-900 dark:text-white`}>{group.net_qty}</td>
                                <td className={`${num} font-semibold text-slate-900 dark:text-white`}>{money(group.net_revenue)}</td>
                            </tr>
                            {group.items.map((item) => (
                                <tr key={item.product_id} className="border-t border-slate-100 dark:border-slate-800">
                                    <td className="px-3 py-2 text-slate-700 dark:text-slate-300">
                                        {item.title}
                                        {!showReturned && item.returned > 0 && (
                                            <span className="ml-1 text-xs text-amber-600">(retur {item.returned})</span>
                                        )}
                                    </td>
                                    {showReturned && <td className={`${num} text-slate-600 dark:text-slate-400`}>{item.qty}</td>}
                                    {showReturned && <td className={`${num} text-amber-600`}>{item.returned || ""}</td>}
                                    <td className={`${num} font-semibold text-slate-900 dark:text-white`}>{item.net_qty}</td>
                                    <td className={`${num} text-slate-600 dark:text-slate-400`}>{money(item.net_revenue)}</td>
                                </tr>
                            ))}
                        </React.Fragment>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                        <td className="px-3 py-2 font-bold text-slate-900 dark:text-white">Total item kasir</td>
                        {showReturned && <td className={`${num} font-bold text-slate-900 dark:text-white`}>{recap.totals.qty}</td>}
                        {showReturned && <td className={`${num} font-bold text-amber-600`}>{recap.totals.returned}</td>}
                        <td className={`${num} font-bold text-slate-900 dark:text-white`}>{recap.totals.net_qty}</td>
                        <td className={`${num} font-bold text-slate-900 dark:text-white`}>{money(recap.totals.net_revenue)}</td>
                    </tr>
                    {diff !== 0 && (
                        <tr>
                            <td colSpan={showReturned ? 4 : 2} className="px-3 py-2 text-xs text-slate-400">
                                Selisih dengan Total Penjualan (ongkir, retur, atau transaksi belum lunas)
                            </td>
                            <td className="px-3 py-2 text-right text-xs tabular-nums text-slate-400">{money(diff)}</td>
                        </tr>
                    )}
                </tfoot>
            </table>
        </div>
    );
}

function PhotoboxRecapTable({ recap }) {
    const items = recap?.items ?? [];
    const hasStores = (recap?.stores ?? []).length > 0;

    if (items.length === 0) {
        return <p className="text-sm text-slate-500 dark:text-slate-400">Belum ada sesi photobox pada shift ini.</p>;
    }

    const num = "px-3 py-2 text-right tabular-nums whitespace-nowrap";
    const xv = !!recap?.extras?.voucher;
    const xt = !!recap?.extras?.test;
    const storeName = (n) => (n ? (/^toko/i.test(n) ? n : `Toko ${n}`) : "Tanpa toko");
    const cell = (v) => (v ? v : "-");

    return (
        <div className="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
            <table className="w-full text-sm">
                <thead>
                    <tr className="text-[11px] uppercase tracking-wide text-slate-400">
                        <th className="px-3 py-2 text-left font-medium">Studio</th>
                        <th className="px-3 py-2 text-right font-medium">Sesi</th>
                        <th className="px-3 py-2 text-right font-medium">Nominal</th>
                        {xv && <th className="px-3 py-2 text-right font-medium">Voucher</th>}
                        {xt && <th className="px-3 py-2 text-right font-medium text-amber-600">Test</th>}
                    </tr>
                </thead>
                <tbody>
                    {items.map((item, idx) => {
                        const showStore = hasStores && !item.sub && (idx === 0 || (items[idx - 1].store ?? null) !== (item.store ?? null));
                        const sub = showStore ? (recap.stores || []).find((x) => (x.name ?? null) === (item.store ?? null)) : null;
                        return (
                        <React.Fragment key={`${idx}-${item.name}`}>
                        {showStore && (
                            <tr className="border-t border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                                <td className="px-3 py-1.5 text-xs font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300">{storeName(item.store)}</td>
                                <td className={`${num} text-xs font-semibold text-slate-500`}>{sub?.qty ?? ""}</td>
                                <td className={`${num} text-xs font-semibold text-slate-500`}>{sub ? formatCurrency(sub.revenue) : ""}</td>
                                {xv && <td className={`${num} text-xs font-semibold text-slate-500`}>{sub?.voucher ?? ""}</td>}
                                {xt && <td className={`${num} text-xs font-semibold text-amber-600`}>{sub?.test ?? ""}</td>}
                            </tr>
                        )}
                        <tr className={`border-t border-slate-100 dark:border-slate-800 ${item.sub ? "bg-amber-50/50 dark:bg-amber-500/5" : ""}`}>
                            <td className={`px-3 py-2 ${item.sub ? "pl-8 text-xs text-amber-700 dark:text-amber-400" : "text-slate-700 dark:text-slate-300"}`}>{item.sub ? `↳ ${item.name}` : item.name}</td>
                            <td className={`${num} ${item.sub ? "text-xs text-amber-700 dark:text-amber-400" : "font-semibold text-slate-900 dark:text-white"}`}>{item.qty}</td>
                            <td className={`${num} ${item.sub ? "text-xs text-amber-700 dark:text-amber-400" : "text-slate-600 dark:text-slate-400"}`}>{formatCurrency(item.revenue)}</td>
                            {xv && <td className={`${num} text-slate-600 dark:text-slate-400`}>{item.sub ? "" : cell(item.voucher)}</td>}
                            {xt && <td className={`${num} text-amber-600`}>{item.sub ? "" : cell(item.test)}</td>}
                        </tr>
                        </React.Fragment>
                        );
                    })}
                    <tr className="border-t border-slate-200 font-bold dark:border-slate-700">
                        <td className="px-3 py-2 text-slate-900 dark:text-white">Total photobox</td>
                        <td className={`${num} text-slate-900 dark:text-white`}>{recap.sessions}</td>
                        <td className={`${num} text-slate-900 dark:text-white`}>{formatCurrency(recap.revenue)}</td>
                        {xv && <td className={`${num} text-slate-900 dark:text-white`}>{recap.voucher_total ?? 0}</td>}
                        {xt && <td className={`${num} text-amber-600`}>{recap.test_total ?? 0}</td>}
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

const DETAIL_KIND = { qris: ["QRIS", "bg-slate-100 text-slate-700"], voucher: ["Voucher", "bg-violet-100 text-violet-700"], test: ["TEST", "bg-amber-100 text-amber-700"] };
const DETAIL_STATUS = { paid: ["Lunas", "bg-emerald-100 text-emerald-700"], pending: ["Menunggu", "bg-amber-100 text-amber-700"], expired: ["Kedaluwarsa", "bg-slate-200 text-slate-600"], failed: ["Gagal", "bg-rose-100 text-rose-700"], refunded: ["Refund", "bg-violet-100 text-violet-700"] };

// Rincian SEMUA transaksi photobox di shift ini (lunas, voucher, test, menunggu / kedaluwarsa / gagal). Hanya untuk dilacak.
function PhotoboxDetailTable({ detail, compact = false }) {
    const [f, setF] = useState("all");
    const rows = detail?.rows ?? [];
    const c = detail?.counts ?? {};
    if (rows.length === 0) return <p className="text-sm text-slate-400">Tidak ada transaksi photobox pada shift ini.</p>;
    const match = (r) => f === "all" || (f === "unpaid" ? r.status !== "paid" : r.status === "paid" && (f === "paid" ? r.kind === "qris" : r.kind === f));
    const shown = rows.filter(match);
    const chips = [["all", `Semua (${c.all ?? rows.length})`], ["paid", `QRIS lunas (${c.paid ?? 0})`], ["voucher", `Voucher (${c.voucher ?? 0})`], ["test", `Test (${c.test ?? 0})`], ["unpaid", `Belum lunas (${c.unpaid ?? 0})`]];
    return (
        <div>
            <div className="mb-2 flex flex-wrap gap-1.5">
                {chips.map(([k, l]) => (
                    <button key={k} type="button" onClick={() => setF(k)} className={`rounded-full border px-3 py-1 text-xs ${f === k ? "border-primary-500 bg-primary-50 font-semibold text-primary-700 dark:bg-primary-900/30" : "border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-300"}`}>{l}</button>
                ))}
            </div>
            <div className={`overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700 ${compact ? "max-h-64 overflow-y-auto" : ""}`}>
                <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 text-slate-500 dark:bg-slate-800/60">
                        <tr><th className="px-3 py-2">Jam</th><th className="px-3 py-2">No. transaksi</th><th className="px-3 py-2">Studio</th><th className="px-3 py-2">Jenis</th><th className="px-3 py-2 text-right">Nominal</th><th className="px-3 py-2">Status</th></tr>
                    </thead>
                    <tbody>
                        {shown.map((r, i) => {
                            const k = DETAIL_KIND[r.kind] || DETAIL_KIND.qris, st = DETAIL_STATUS[r.status] || ["" + r.status, "bg-slate-100 text-slate-600"];
                            return (
                                <tr key={`${r.order_no}-${i}`} className="border-t border-slate-100 dark:border-slate-800">
                                    <td className="whitespace-nowrap px-3 py-1.5 text-slate-500">{r.time}</td>
                                    <td className="px-3 py-1.5 font-mono">{r.order_no}</td>
                                    <td className="px-3 py-1.5">{r.studio}{r.mode === "addprint" && <span className="text-slate-400"> (add print)</span>}</td>
                                    <td className="px-3 py-1.5"><span className={`rounded-full px-2 py-0.5 font-semibold ${k[1]}`}>{k[0]}</span>{r.voucher_code && <span className="ml-1 font-mono text-slate-500">{r.voucher_code}</span>}</td>
                                    <td className="whitespace-nowrap px-3 py-1.5 text-right">{r.amount > 0 ? formatCurrency(r.amount) : "-"}</td>
                                    <td className="px-3 py-1.5"><span className={`rounded-full px-2 py-0.5 font-semibold ${st[1]}`}>{st[0]}</span></td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function PreviewModal({ open, onClose, summary, recap, photoboxRecap, note, subject, dateLabel, storeLabel, cashierName, closedAt, shiftId, preview }) {
    if (!open) return null;
    // Sama dengan email yang terkirim: isi mengikuti pilihan "Isi laporan email" toko (kasir manual / photobox / keduanya).
    const showStore = preview ? preview.show_store : true;
    const showPhotobox = preview ? preview.show_photobox : true;
    if (preview) {
        summary = { ...summary, cash: preview.cash, qris: preview.qris, photobox: preview.photobox, photoboxCount: preview.photobox_count, storeTotal: preview.store_total, total: preview.total, expense: preview.expense };
        note = preview.note;
        photoboxRecap = preview.photobox_recap ?? photoboxRecap;
        subject = preview.subject;
        storeLabel = preview.title_label;
    }

    const row = (label, value, muted = false) => (
        <div className="flex items-center justify-between border-b border-slate-100 py-2 last:border-0 dark:border-slate-800">
            <span className="text-sm text-slate-500 dark:text-slate-400">{label}</span>
            <span className={`text-sm font-semibold ${muted ? "text-slate-400" : "text-slate-900 dark:text-white"}`}>
                {value}
            </span>
        </div>
    );

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4" onClick={onClose}>
            <div
                className="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-xl dark:bg-slate-900"
                onClick={(event) => event.stopPropagation()}
            >
                <div className="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Preview Email Laporan</h3>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg px-2 py-1 text-sm text-slate-500 transition-colors hover:bg-slate-100 dark:hover:bg-slate-800"
                    >
                        Tutup
                    </button>
                </div>
                <div className="max-h-[70vh] overflow-y-auto p-5">
                    <div className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                        <div className="bg-slate-900 px-5 py-4">
                            <p className="text-[11px] uppercase tracking-widest text-slate-400">Laporan Tutup Kasir</p>
                            <h4 className="mt-1 text-base font-bold text-white">
                                TUTUP KASIR {storeLabel.toUpperCase()} {dateLabel.toUpperCase()}
                            </h4>
                        </div>
                        <div className="px-5 py-4">
                            {showStore && row("Cash", formatCurrency(summary.cash))}
                            {showStore && row("QRIS Toko (kasir)", formatCurrency(summary.qris))}
                            {showPhotobox && row(`QRIS Photobox (app, ${summary.photoboxCount} transaksi)`, formatCurrency(summary.photobox))}
                            {row("Total Penjualan", formatCurrency(summary.total))}
                            {showStore && showPhotobox && <p className="flex justify-between pl-3 text-xs text-slate-400"><span>↳ dari Kasir (manual): Cash + QRIS Toko</span><span>{formatCurrency((summary.cash || 0) + (summary.qris || 0))}</span></p>}
                            {showStore && showPhotobox && <p className="mb-2 flex justify-between pl-3 text-xs text-slate-400"><span>↳ dari App Photobox (booth)</span><span>{formatCurrency(summary.photobox || 0)}</span></p>}
                            {showStore && row("Pengeluaran", formatCurrency(summary.expense), true)}

                            {showStore && (
                                <div className="mt-4">
                                    <p className="mb-2 text-[11px] uppercase tracking-wide text-slate-400">Item Terjual · KASIR (manual)</p>
                                    <ItemRecapTable recap={recap} salesTotal={summary.storeTotal} />
                                </div>
                            )}

                            {showPhotobox && (
                                <div className="mt-4">
                                    <p className="mb-2 text-[11px] uppercase tracking-wide text-slate-400">Photobox · dari APP booth</p>
                                    <PhotoboxRecapTable recap={photoboxRecap} />
                                </div>
                            )}

                            {showPhotobox && preview?.photobox_detail && (
                                <div className="mt-4">
                                    <p className="mb-1 text-[11px] uppercase tracking-wide text-slate-400">Rincian semua transaksi photobox</p>
                                    <PhotoboxDetailTable detail={preview.photobox_detail} compact />
                                </div>
                            )}
                            {showPhotobox && preview?.extras?.voucher && (
                                <div className="mt-4">
                                    <p className="mb-1 text-[11px] uppercase tracking-wide text-slate-400">Voucher dipakai · per kode</p>
                                    <div className="rounded-lg border border-slate-200 text-sm dark:border-slate-700">
                                        {preview.extras.voucher.items.map((v) => (<p key={v.code} className="flex justify-between border-b border-slate-100 px-3 py-1.5 last:border-0 dark:border-slate-800"><span>{v.code}</span><span className="font-semibold">{v.qty}</span></p>))}
                                        <p className="flex justify-between px-3 py-1.5 font-bold"><span>Total voucher</span><span>{preview.extras.voucher.count}</span></p>
                                    </div>
                                </div>
                            )}
                            {showStore && (
                                <div className="mt-4 rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60">
                                    <p className="text-[11px] uppercase tracking-wide text-slate-400">Note</p>
                                    <p className="mt-1 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">
                                        {note || "-"}
                                    </p>
                                </div>
                            )}

                            <div className="mt-4 space-y-1 border-t border-slate-100 pt-3 text-xs text-slate-400 dark:border-slate-800">
                                <div className="flex justify-between">
                                    <span>Kasir</span>
                                    <span className="text-slate-600 dark:text-slate-300">{cashierName}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span>Ditutup</span>
                                    <span className="text-slate-600 dark:text-slate-300">
                                        {closedAt ? new Date(closedAt).toLocaleString("id-ID") : "-"}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span>Shift #</span>
                                    <span className="text-slate-600 dark:text-slate-300">{shiftId}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p className="mt-3 text-center text-[11px] text-slate-400">
                        Subject: {subject}
                    </p>
                </div>
            </div>
        </div>
    );
}

export default function Show({
    cashierShift,
    itemRecap = null,
    photoboxRecap = null,
    photoboxVoucherCodes = null,
    photoboxDetail = null,
    canForceClose = false,
    canSendReportEmail = false,
    reportRecipients = [],
    storeLabel = "POPSNAP",
    reportPreview = null,
    justClosed = false,
}) {
    const { auth, errors } = usePage().props;
    const { can } = useAuthorization();
    const [actualCash, setActualCash] = useState(
        cashierShift.actual_cash !== null ? String(cashierShift.actual_cash) : ""
    );
    const [closeNotes, setCloseNotes] = useState(cashierShift.close_notes || "");
    const [expenseTotal, setExpenseTotal] = useState(
        cashierShift.expense_total ? String(cashierShift.expense_total) : ""
    );
    const [expenseNotes, setExpenseNotes] = useState(cashierShift.expense_notes || "");
    const [sendingEmail, setSendingEmail] = useState(false);
    const [savingExpenses, setSavingExpenses] = useState(false);
    const [showPreview, setShowPreview] = useState(false);

    const canCloseShift = useMemo(() => {
        if (cashierShift.status !== "open") return false;

        return (
            can("cashier-shifts-close") &&
            (cashierShift.user?.id === auth?.user?.id ||
                auth?.super ||
                canForceClose)
        );
    }, [
        auth?.super,
        auth?.user?.id,
        can,
        canForceClose,
        cashierShift.status,
        cashierShift.user?.id,
    ]);

    const canEditExpenses = !canCloseShift && cashierShift.status !== "open" && canSendReportEmail;

    const actualCashNumber = Number(actualCash || 0);
    const expenseTotalNumber = Number(expenseTotal || 0);
    const difference = actualCash === ""
        ? null
        : actualCashNumber - (Number(cashierShift.expected_cash || 0) - expenseTotalNumber);

    const previewSummary = useMemo(() => {
        const cash = Number(cashierShift.cash_sales_total || 0);
        const qris = Number(cashierShift.non_cash_sales_total || 0);
        const photobox = Number(cashierShift.photobox_sales_total || 0);
        return {
            cash,
            qris,
            photobox,
            photoboxCount: Number(cashierShift.photobox_transactions_count || 0),
            // storeTotal = Cash + Qris (dipakai untuk membandingkan dengan rekap item toko); total = termasuk Photobox
            storeTotal: cash + qris,
            total: cash + qris + photobox,
            expense: Number(cashierShift.expense_total || 0),
        };
    }, [cashierShift.cash_sales_total, cashierShift.non_cash_sales_total, cashierShift.photobox_sales_total, cashierShift.photobox_transactions_count, cashierShift.expense_total]);

    const previewDate = useMemo(() => {
        const d = cashierShift.opened_at ? new Date(cashierShift.opened_at) : new Date();
        return `${d.getDate()} ${MONTHS_ID[d.getMonth()]} ${d.getFullYear()}`;
    }, [cashierShift.opened_at]);

    const previewSubject = `Tutup Kasir ${storeLabel} ${previewDate}`.toUpperCase();

    const handleCloseShift = (event) => {
        event.preventDefault();

        router.post(route("cashier-shifts.close", cashierShift.id), {
            actual_cash: actualCashNumber,
            close_notes: closeNotes,
            expense_total: expenseTotalNumber,
            expense_notes: expenseNotes,
        });
    };

    const saveExpenses = () => {
        setSavingExpenses(true);
        router.post(
            route("cashier-shifts.expenses.update", cashierShift.id),
            {
                actual_cash: actualCash === "" ? null : actualCashNumber,
                expense_total: expenseTotalNumber,
                expense_notes: expenseNotes,
            },
            {
                preserveScroll: true,
                onSuccess: () => toast.success("Data pengeluaran berhasil disimpan."),
                onError: () => toast.error("Gagal menyimpan data pengeluaran."),
                onFinish: () => setSavingExpenses(false),
            }
        );
    };

    const sendReportEmail = () => {
        setSendingEmail(true);
        router.post(
            route("cashier-shifts.send-report-email", cashierShift.id),
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success("Email laporan tutup kasir berhasil dikirim.");
                },
                onError: () => {
                    toast.error("Gagal mengirim email laporan tutup kasir.");
                },
                onFinish: () => setSendingEmail(false),
            }
        );
    };

    const promptSendEmail = () => {
        Swal.fire({
            title: "Kirim email tutup kasir?",
            html: `Laporan akan dikirim ke:<br/><span style="font-size:12px;color:#64748b;">${reportRecipients.join(", ")}</span>`,
            icon: "question",
            showCancelButton: true,
            confirmButtonColor: "#0ea5e9",
            cancelButtonColor: "#64748b",
            confirmButtonText: "Ya, Kirim Sekarang",
            cancelButtonText: "Nanti Saja",
        }).then((result) => {
            if (result.isConfirmed) {
                sendReportEmail();
            } else {
                toast("Oke, email bisa dikirim manual kapan saja dari halaman ini.", { icon: "📨" });
            }
        });
    };

    useEffect(() => {
        if (justClosed && canSendReportEmail && !cashierShift.report_email_sent_at) {
            promptSendEmail();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [justClosed]);

    return (
        <>
            <Head title={`Shift #${cashierShift.id}`} />

            <PreviewModal
                open={showPreview}
                onClose={() => setShowPreview(false)}
                summary={previewSummary}
                recap={itemRecap}
                photoboxRecap={photoboxRecap}
                note={cashierShift.expense_notes}
                subject={previewSubject}
                dateLabel={previewDate}
                storeLabel={storeLabel}
                preview={reportPreview}
                cashierName={cashierShift.user?.name || "-"}
                closedAt={cashierShift.closed_at}
                shiftId={cashierShift.id}
            />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div>
                        <Link
                            href={route("cashier-shifts.index")}
                            className="mb-3 inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition hover:text-primary-600 dark:text-slate-400 dark:hover:text-primary-400"
                        >
                            <IconArrowLeft size={16} />
                            <span>Kembali ke histori shift</span>
                        </Link>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-white">
                            Shift Kasir {cashierShift.user?.name || "-"}
                        </h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Dibuka {formatDateTime(cashierShift.opened_at)}
                        </p>
                    </div>
                    <span
                        className={`inline-flex rounded-full px-3 py-1.5 text-sm font-semibold ${
                            cashierShift.status === "open"
                                ? "bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400"
                                : cashierShift.status === "force_closed"
                                  ? "bg-rose-100 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400"
                                  : "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300"
                        }`}
                    >
                        {cashierShift.status === "open"
                            ? "Shift Aktif"
                            : cashierShift.status === "force_closed"
                              ? "Force Closed"
                              : "Shift Closed"}
                    </span>
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <MetricCard title="Modal Awal" value={formatCurrency(cashierShift.opening_cash)} icon={IconWallet} />
                    <MetricCard title="Expected Cash" value={formatCurrency(cashierShift.expected_cash)} icon={IconCashBanknote} />
                    <MetricCard title="Penjualan Tunai" value={formatCurrency(cashierShift.cash_sales_total)} icon={IconReceipt} />
                    <MetricCard title="Refund Tunai" value={formatCurrency(cashierShift.cash_refund_total)} icon={IconRotateClockwise2} />
                </div>

                <div className="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
                    <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                            Ringkasan Shift
                        </h2>
                        <div className="mt-5 grid gap-4 md:grid-cols-2">
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Kasir</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{cashierShift.user?.name || "-"}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Cakupan Photobox</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">
                                    {cashierShift.photobox_scope_label ||
                                        (cashierShift.photobox_studios?.length
                                            ? cashierShift.photobox_studios.map((studio) => studio.name).join(", ")
                                            : "Semua studio")}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Dibuka Oleh</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{cashierShift.opened_by?.name || "-"}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Waktu Tutup</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{formatDateTime(cashierShift.closed_at)}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Ditutup Oleh</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{cashierShift.closed_by?.name || "-"}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total Transaksi</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{cashierShift.transactions_count}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Total Retur</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{cashierShift.sales_returns_count}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Non Tunai Toko (kasir)</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{formatCurrency(cashierShift.non_cash_sales_total)}</p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">QRIS Photobox (app)</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">
                                    {formatCurrency(cashierShift.photobox_sales_total)}
                                    <span className="ml-1 text-xs text-slate-500 dark:text-slate-400">({cashierShift.photobox_transactions_count || 0} transaksi)</span>
                                </p>
                            </div>
                            <div>
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Refund Non Tunai</p>
                                <p className="mt-2 text-sm text-slate-900 dark:text-white">{formatCurrency(cashierShift.non_cash_refund_total)}</p>
                            </div>
                        </div>

                        <div className="mt-5 grid gap-4 md:grid-cols-2">
                            <div className="rounded-2xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Catatan Shift</p>
                                <p className="mt-2 text-sm text-slate-700 dark:text-slate-300">{cashierShift.notes || "Tidak ada catatan pembukaan."}</p>
                            </div>
                            <div className="rounded-2xl bg-slate-50 p-4 dark:bg-slate-800/60">
                                <p className="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Catatan Closing</p>
                                <p className="mt-2 text-sm text-slate-700 dark:text-slate-300">{cashierShift.close_notes || "Tidak ada catatan penutupan."}</p>
                            </div>
                            <div className="rounded-2xl bg-amber-50 p-4 dark:bg-amber-950/20 md:col-span-2">
                                <div className="flex items-center justify-between">
                                    <p className="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-400">Pengeluaran</p>
                                    <p className="text-sm font-semibold text-amber-700 dark:text-amber-400">{formatCurrency(cashierShift.expense_total)}</p>
                                </div>
                                <p className="mt-2 text-sm text-slate-700 dark:text-slate-300">
                                    {cashierShift.expense_notes || "Tidak ada catatan pengeluaran."}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-6">
                        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                                Tutup Kas
                            </h2>
                            <div className="mt-4 space-y-3">
                                <div className="flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800/60">
                                    <span className="text-sm text-slate-500 dark:text-slate-400">Ekspektasi Kas</span>
                                    <span className="font-semibold text-slate-900 dark:text-white">{formatCurrency(cashierShift.expected_cash)}</span>
                                </div>
                                <div className="flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800/60">
                                    <span className="text-sm text-slate-500 dark:text-slate-400">Kas Aktual</span>
                                    <span className="font-semibold text-slate-900 dark:text-white">
                                        {cashierShift.actual_cash === null ? "-" : formatCurrency(cashierShift.actual_cash)}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800/60">
                                    <span className="text-sm text-slate-500 dark:text-slate-400">Selisih</span>
                                    <span className="font-semibold text-slate-900 dark:text-white">
                                        {cashierShift.cash_difference === null ? "-" : formatCurrency(cashierShift.cash_difference)}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {canCloseShift && (
                            <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                                <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                                    Tutup Shift
                                </h2>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    Input kas fisik akhir untuk finalisasi cash closing.
                                </p>
                                <form onSubmit={handleCloseShift} className="mt-4 space-y-4">
                                    <div>
                                        <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Kas Fisik Aktual</label>
                                        <input
                                            type="number"
                                            min="0"
                                            value={actualCash}
                                            onChange={(event) => setActualCash(event.target.value)}
                                            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                        />
                                        {errors?.actual_cash && (
                                            <p className="mt-2 text-xs text-rose-500">{errors.actual_cash}</p>
                                        )}
                                    </div>
                                    <div>
                                        <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan Closing</label>
                                        <textarea
                                            rows={3}
                                            value={closeNotes}
                                            onChange={(event) => setCloseNotes(event.target.value)}
                                            className="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            placeholder="Opsional"
                                        />
                                    </div>
                                    <div className="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-900/40 dark:bg-amber-950/10">
                                        <div>
                                            <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Pengeluaran</label>
                                            <input
                                                type="number"
                                                min="0"
                                                value={expenseTotal}
                                                onChange={(event) => setExpenseTotal(event.target.value)}
                                                className="h-11 w-full rounded-xl border border-slate-200 bg-white px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                                placeholder="0"
                                            />
                                            {errors?.expense_total && (
                                                <p className="mt-2 text-xs text-rose-500">{errors.expense_total}</p>
                                            )}
                                        </div>
                                        <div className="mt-3">
                                            <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan Pengeluaran</label>
                                            <textarea
                                                rows={3}
                                                value={expenseNotes}
                                                onChange={(event) => setExpenseNotes(event.target.value)}
                                                className="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                                placeholder="mis. selisih kembalian qris, atau beli galon"
                                            />
                                            {errors?.expense_notes && (
                                                <p className="mt-2 text-xs text-rose-500">{errors.expense_notes}</p>
                                            )}
                                        </div>
                                        <div className="mt-3">
                                            <p className="mb-2 text-xs font-medium text-slate-500 dark:text-slate-400">Cepat isi:</p>
                                            <ExpensePresetChips onPick={(label) => setExpenseNotes(appendPreset(expenseNotes, label))} />
                                        </div>
                                    </div>
                                    {difference !== null && (
                                        <div
                                            className={`rounded-xl px-4 py-3 text-sm ${
                                                difference === 0
                                                    ? "bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-300"
                                                    : "bg-amber-50 text-amber-700 dark:bg-amber-950/30 dark:text-amber-300"
                                            }`}
                                        >
                                            Selisih closing: {formatCurrency(difference)}
                                        </div>
                                    )}
                                    <button
                                        type="submit"
                                        className="inline-flex items-center gap-2 rounded-xl bg-primary-500 px-4 py-2.5 text-sm font-medium text-white transition-colors hover:bg-primary-600"
                                    >
                                        <IconCashBanknote size={18} />
                                        <span>Finalisasi Closing</span>
                                    </button>
                                </form>
                            </div>
                        )}

                        {canEditExpenses && (
                            <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                                <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                                    Edit Pengeluaran & Note
                                </h2>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    Pengeluaran bisa diubah kapan saja setelah shift ditutup (mis. beli galon di hari berikutnya). Kas Fisik Aktual juga bisa dikoreksi di sini kalau ternyata salah ketik pas nutup shift kemarin.
                                </p>
                                <div className="mt-4 space-y-4">
                                    <div>
                                        <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Kas Fisik Aktual</label>
                                        <input
                                            type="number"
                                            min="0"
                                            value={actualCash}
                                            onChange={(event) => setActualCash(event.target.value)}
                                            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            placeholder="0"
                                        />
                                        <p className="mt-2 text-xs text-slate-400 dark:text-slate-500">
                                            Isi uang fisik yang beneran dihitung di laci — bukan angka Expected Cash. Selisih dihitung ulang otomatis.
                                        </p>
                                        {errors?.actual_cash && (
                                            <p className="mt-2 text-xs text-rose-500">{errors.actual_cash}</p>
                                        )}
                                    </div>
                                    <div>
                                        <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Pengeluaran</label>
                                        <input
                                            type="number"
                                            min="0"
                                            value={expenseTotal}
                                            onChange={(event) => setExpenseTotal(event.target.value)}
                                            className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 px-4 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            placeholder="0"
                                        />
                                    </div>
                                    <div>
                                        <label className="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan Pengeluaran</label>
                                        <textarea
                                            rows={3}
                                            value={expenseNotes}
                                            onChange={(event) => setExpenseNotes(event.target.value)}
                                            className="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                            placeholder="mis. selisih kembalian qris, atau beli galon"
                                        />
                                        <div className="mt-3">
                                            <p className="mb-2 text-xs font-medium text-slate-500 dark:text-slate-400">Cepat isi:</p>
                                            <ExpensePresetChips onPick={(label) => setExpenseNotes(appendPreset(expenseNotes, label))} />
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={saveExpenses}
                                        disabled={savingExpenses}
                                        className="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-medium text-white transition-colors hover:bg-amber-600 disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <IconCashBanknote size={18} />
                                        <span>{savingExpenses ? "Menyimpan..." : "Simpan Pengeluaran"}</span>
                                    </button>
                                </div>
                            </div>
                        )}

                        {cashierShift.status !== "open" && canSendReportEmail && (
                            <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                                <h2 className="flex items-center gap-2 text-lg font-semibold text-slate-900 dark:text-white">
                                    <IconMail size={20} />
                                    Laporan Email Tutup Kasir
                                </h2>
                                {cashierShift.report_email_sent_at ? (
                                    <div className="mt-3 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-300">
                                        <p className="font-medium">Terkirim {formatDateTime(cashierShift.report_email_sent_at)}</p>
                                        <p className="mt-1 text-xs text-emerald-600 dark:text-emerald-400">
                                            oleh {cashierShift.report_email_sent_by?.name || "-"} ke{" "}
                                            {cashierShift.report_email_sent_to || reportRecipients.join(", ")}
                                        </p>
                                    </div>
                                ) : (
                                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                        Belum dikirim. Kirim sekarang atau kirim manual kapan saja, misalnya di lain hari.
                                    </p>
                                )}
                                <p className="mt-3 text-xs text-slate-400 dark:text-slate-500">
                                    Penerima: {reportRecipients.join(", ")}
                                </p>
                                {reportPreview && (
                                    <p className="mt-1 text-xs text-slate-400 dark:text-slate-500">
                                        Judul: <span className="font-medium text-slate-600 dark:text-slate-300">{reportPreview.subject}</span>
                                        {" · "}Isi laporan: <span className="font-medium text-slate-600 dark:text-slate-300">{{ all: "Kasir manual + Photobox", manual: "Kasir manual saja", photobox: "Photobox saja" }[reportPreview.source] || reportPreview.source}</span>
                                    </p>
                                )}
                                <div className="mt-4 flex flex-wrap gap-3">
                                    <button
                                        type="button"
                                        onClick={() => setShowPreview(true)}
                                        className="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        <IconEye size={18} />
                                        <span>Lihat Preview</span>
                                    </button>
                                    <button
                                        type="button"
                                        onClick={sendReportEmail}
                                        disabled={sendingEmail}
                                        className="inline-flex items-center gap-2 rounded-xl border border-primary-500 px-4 py-2.5 text-sm font-medium text-primary-600 transition-colors hover:bg-primary-50 disabled:cursor-not-allowed disabled:opacity-60 dark:text-primary-400 dark:hover:bg-primary-950/30"
                                    >
                                        <IconMailForward size={18} />
                                        <span>
                                            {sendingEmail
                                                ? "Mengirim..."
                                                : cashierShift.report_email_sent_at
                                                  ? "Kirim Ulang"
                                                  : "Kirim Email Sekarang"}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Rekap Item Terjual · Kasir (manual)</h2>
                        {itemRecap?.totals?.net_qty > 0 && (
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                {itemRecap.totals.net_qty} item · {itemRecap.totals.products} produk · {formatCurrency(itemRecap.totals.net_revenue)}
                            </p>
                        )}
                    </div>
                    <p className="mb-4 mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Semua barang yang terjual di shift ini (lunas dan piutang), per kategori, lengkap dengan nominal setelah diskon. Retur yang selesai di shift ini mengurangi jumlah dan nominal. Rekap yang sama ikut terkirim di email tutup kasir.
                    </p>
                    <ItemRecapTable recap={itemRecap} salesTotal={cashierShift.sales_grand_total} />
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Rekap Photobox · dari App booth</h2>
                    <p className="mb-4 mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Per studio. <b>Sesi + Nominal</b> = QRIS yang lunas (masuk total penjualan). <b>Voucher</b> = sesi lunas tanpa bayar (Rp 0). <b className="text-amber-600">Test</b> = uji coba / sandbox. Voucher dan Test hanya untuk dilacak dan tidak masuk total penjualan. Di email, kolom Voucher dan Test ikut hanya kalau dinyalakan di Jadwal & laporan toko.
                    </p>
                    <PhotoboxRecapTable recap={photoboxRecap} />
                    {photoboxVoucherCodes?.items?.length > 0 && (
                        <div className="mt-4">
                            <p className="mb-1 text-[11px] uppercase tracking-wide text-slate-400">Voucher dipakai · per kode</p>
                            <div className="flex flex-wrap gap-2">
                                {photoboxVoucherCodes.items.map((v) => (
                                    <span key={v.code} className="rounded-full border border-slate-200 px-3 py-1 text-xs dark:border-slate-700"><span className="font-mono">{v.code}</span> <b>× {v.qty}</b></span>
                                ))}
                            </div>
                        </div>
                    )}
                </div>

                <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                    <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Rincian semua transaksi photobox</h2>
                    <p className="mb-4 mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Urut waktu: QRIS, voucher, test, dan percobaan yang menunggu / kedaluwarsa / gagal. Hanya untuk dilacak; angka total penjualan tetap hanya dari QRIS yang lunas. Daftar ini ikut tampil di email tutup shift.
                    </p>
                    <PhotoboxDetailTable detail={photoboxDetail} />
                </div>
            </div>
        </>
    );
}

Show.layout = (page) => <DashboardLayout children={page} />;
