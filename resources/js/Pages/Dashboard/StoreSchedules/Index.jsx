import React, { useState } from "react";
import { Head, Link, router } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import toast from "react-hot-toast";

const field = "w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950";
const card = "rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900";
const ORDER = [1, 2, 3, 4, 5, 6, 0]; // Senin ... Minggu
const SOURCES = [
    ["all", "Keduanya", "Kasir manual + Photobox"],
    ["manual", "Kasir manual saja", "Photobox tidak ikut di laporan"],
    ["photobox", "Photobox saja", "Cash / QRIS toko tidak ikut di laporan"],
];

function Toggle({ checked, onChange, label, hint }) {
    return (
        <label className="flex cursor-pointer items-start gap-3 py-1">
            <button type="button" role="switch" aria-checked={checked} onClick={() => onChange(!checked)}
                className={`relative mt-0.5 h-6 w-11 shrink-0 rounded-full transition ${checked ? "bg-emerald-500" : "bg-slate-300 dark:bg-slate-700"}`}>
                <span className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition ${checked ? "left-[22px]" : "left-0.5"}`} />
            </button>
            <span className="text-sm text-slate-800 dark:text-slate-100">{label}{hint && <span className="block text-xs text-slate-500">{hint}</span>}</span>
        </label>
    );
}

function StoreCard({ store, cashiers, dayNames, errors, defaultRecipients, defaultFrom, mailReady, extrasReady }) {
    const [f, setF] = useState(() => ({ ...store, days: store.days.map((d) => ({ ...d })) }));
    const [busy, setBusy] = useState(false);
    const set = (k, v) => setF((p) => ({ ...p, [k]: v }));
    const setDay = (i, k, v) => setF((p) => ({ ...p, days: p.days.map((d, n) => (n === i ? { ...d, [k]: v } : d)) }));
    const dirty = JSON.stringify(f) !== JSON.stringify({ ...store, days: store.days });
    const err = errors || {};
    const dayErr = f.days.some((d) => d.open && d.to <= d.from);

    const save = () => {
        setBusy(true);
        router.put(route("photobox-store-schedules.update", store.id), {
            auto_open_enabled: f.auto_open_enabled, auto_close_enabled: f.auto_close_enabled,
            open_cashier_id: f.open_cashier_id || null, opening_cash: Number(f.opening_cash) || 0,
            days: f.days, report_source: f.report_source, auto_email_enabled: f.auto_email_enabled,
            report_include_voucher: !!f.report_include_voucher, report_include_test: !!f.report_include_test,
            report_recipients: f.report_recipients || null, mail_from_address: f.mail_from_address || null, mail_from_name: f.mail_from_name || null,
        }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => toast.success("Tersimpan"), onError: () => toast.error("Periksa isian") });
    };

    return (
        <section className={card}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-bold text-slate-900 dark:text-white">{store.name}</h2>
                <button type="button" onClick={save} disabled={busy || dayErr || !dirty} className="rounded-xl bg-primary-500 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{busy ? "Menyimpan..." : "Simpan"}</button>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <div>
                    <p className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Jam buka & tutup shift</p>
                    <div className="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                        {ORDER.map((i) => (
                            <div key={i} className="grid grid-cols-[72px_64px_1fr] items-center gap-2 border-b border-slate-100 px-3 py-2 last:border-0 dark:border-slate-800">
                                <span className="text-sm font-semibold">{dayNames[i]}</span>
                                <label className="flex items-center gap-1 text-xs"><input type="checkbox" checked={f.days[i].open} onChange={(e) => setDay(i, "open", e.target.checked)} />{f.days[i].open ? "Buka" : "Libur"}</label>
                                <span className={`flex items-center gap-2 ${f.days[i].open ? "" : "pointer-events-none opacity-40"}`}>
                                    <input type="time" value={f.days[i].from} onChange={(e) => e.target.value && setDay(i, "from", e.target.value)} className={`${field} w-28`} />
                                    <span className="text-xs text-slate-500">–</span>
                                    <input type="time" value={f.days[i].to} onChange={(e) => e.target.value && setDay(i, "to", e.target.value)} className={`${field} w-28`} />
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="mt-2 flex items-center gap-2">
                        <button type="button" className="rounded-lg border border-slate-300 px-2.5 py-1 text-xs dark:border-slate-700"
                            onClick={() => { const m = f.days[1]; setF((p) => ({ ...p, days: p.days.map(() => ({ ...m })) })); }}>Salin jam Senin ke semua hari</button>
                        {dayErr && <span className="text-xs text-rose-600">Jam tutup harus setelah jam buka.</span>}
                    </div>
                    {err.days && <p className="mt-1 text-xs text-rose-600">{err.days}</p>}
                </div>

                <div className="space-y-3">
                    <div className="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <Toggle checked={f.auto_open_enabled} onChange={(v) => set("auto_open_enabled", v)} label="Buka shift otomatis" hint="Pada jam buka, shift dibuka atas nama akun di bawah (sekali per hari, kalau belum ada shift toko ini)." />
                        {f.auto_open_enabled && (
                            <div className="mt-2 grid gap-2 sm:grid-cols-2">
                                <label className="text-xs text-slate-500">Akun kasir
                                    <select value={f.open_cashier_id || ""} onChange={(e) => set("open_cashier_id", e.target.value ? Number(e.target.value) : null)} className={`${field} mt-1`}>
                                        <option value="">Pilih akun…</option>
                                        {cashiers.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                    {err.open_cashier_id && <span className="mt-1 block text-rose-600">{err.open_cashier_id}</span>}
                                </label>
                                <label className="text-xs text-slate-500">Modal awal (Rp)
                                    <input type="number" min={0} step={1000} value={f.opening_cash} onChange={(e) => set("opening_cash", e.target.value)} className={`${field} mt-1`} />
                                </label>
                            </div>
                        )}
                    </div>
                    <div className="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <Toggle checked={f.auto_close_enabled} onChange={(v) => set("auto_close_enabled", v)} label="Tutup shift otomatis" hint="Pada jam tutup, shift toko ini yang masih terbuka ditutup. Kas fisik dikosongkan; diisi kasir lewat Koreksi kas fisik." />
                        <Toggle checked={f.auto_email_enabled} onChange={(v) => set("auto_email_enabled", v)} label="Kirim laporan email otomatis" hint="Dikirim setelah shift ditutup oleh jadwal. Penerima & pengirim diatur di kotak di bawah." />
                    </div>
                    <div className="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <p className="mb-1 text-xs font-bold uppercase tracking-wide text-slate-500">Isi laporan email</p>
                        <div className="grid gap-2 sm:grid-cols-3">
                            {SOURCES.map(([v, name, desc]) => (
                                <button key={v} type="button" onClick={() => set("report_source", v)}
                                    className={`rounded-xl border px-3 py-2 text-left text-sm ${f.report_source === v ? "border-primary-500 bg-primary-50 text-primary-700 dark:bg-primary-900/20" : "border-slate-200 dark:border-slate-700"}`}>
                                    <span className="block font-semibold">{name}</span><span className="block text-[11px] text-slate-500">{desc}</span>
                                </button>
                            ))}
                        </div>
                        <p className="mt-1 text-[11px] text-slate-500">Berlaku untuk email laporan tutup kasir toko ini, baik otomatis maupun yang dikirim manual dari halaman shift.</p>
                        {extrasReady && (
                            <div className="mt-3 space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                                <p className="text-[11px] text-slate-500">Transaksi QRIS yang lunas selalu masuk laporan. Dua jenis ini bisa kamu tampilkan sebagai rincian tambahan (hanya kalau Isi laporan memuat Photobox):</p>
                                <Toggle checked={!!f.report_include_voucher} onChange={(v) => set("report_include_voucher", v)} label="Sertakan transaksi voucher / gratis" hint="Daftar sesi yang lunas tanpa bayar (Rp 0), per kode voucher, supaya pemakaian voucher bisa dilacak. Tidak masuk total penjualan." />
                                <Toggle checked={!!f.report_include_test} onChange={(v) => set("report_include_test", v)} label="Sertakan transaksi uji (TEST)" hint="Jumlah transaksi uji / sandbox per studio. Tidak pernah masuk pendapatan." />
                            </div>
                        )}
                    </div>
                    {mailReady && (
                        <div className="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                            <p className="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">Penerima & pengirim email</p>
                            <label className="text-xs text-slate-500">Dikirim ke (pisahkan dengan koma)
                                <textarea rows={2} value={f.report_recipients} onChange={(e) => set("report_recipients", e.target.value)} placeholder={defaultRecipients.join(", ") || "email1@contoh.com, email2@contoh.com"} className={`${field} mt-1`} />
                            </label>
                            {err.report_recipients && <p className="mt-1 text-xs text-red-600">{err.report_recipients}</p>}
                            <p className="mt-1 text-[11px] text-slate-500">Kosong = pakai penerima bawaan server{defaultRecipients.length ? ` (${defaultRecipients.join(", ")})` : ""}.</p>
                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                <label className="text-xs text-slate-500">Email pengirim
                                    <input type="email" value={f.mail_from_address} onChange={(e) => set("mail_from_address", e.target.value)} placeholder={defaultFrom?.address || ""} className={`${field} mt-1`} />
                                </label>
                                <label className="text-xs text-slate-500">Nama pengirim
                                    <input type="text" maxLength={80} value={f.mail_from_name} onChange={(e) => set("mail_from_name", e.target.value)} placeholder={defaultFrom?.name || ""} className={`${field} mt-1`} />
                                </label>
                            </div>
                            {(err.mail_from_address || err.mail_from_name) && <p className="mt-1 text-xs text-red-600">{err.mail_from_address || err.mail_from_name}</p>}
                            <p className="mt-1 text-[11px] text-amber-700">Alamat pengirim harus alamat yang boleh dipakai akun SMTP server (mis. sama dengan akun Gmail yang dipakai kirim). Kalau beda, Gmail biasanya menggantinya ke akun SMTP atau menolak. Kosong = pakai pengirim bawaan server.</p>
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}

export default function Index({ stores, cashiers, recipients, defaultFrom, mailReady, extrasReady, timezone, now, dayNames, errors }) {
    return (
        <>
            <Head title="Jadwal & laporan toko" />
            <div className="mb-4 flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h1 className="text-lg font-bold text-slate-900 dark:text-white">Jadwal & laporan toko</h1>
                    <p className="text-xs text-slate-500">Buka / tutup shift otomatis dan isi laporan email per toko. Jam mengikuti zona waktu aplikasi ({timezone}); sekarang {now}.</p>
                </div>
                <Link href={route("photobox-transactions.index")} className="rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700">← Kembali</Link>
            </div>
            {recipients.length === 0 && <p className="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">Belum ada penerima bawaan di server (CASHIER_SHIFT_REPORT_RECIPIENTS). Toko yang penerimanya kosong tidak akan terkirim emailnya.</p>}
            {recipients.length > 0 && <p className="mb-3 text-xs text-slate-500">Penerima bawaan (dipakai toko yang kolom penerimanya kosong): {recipients.join(", ")}</p>}
            {stores.length === 0 && <div className={card}>Belum ada toko. Buat toko dulu di Transaksi Photobox → Toko &amp; studio.</div>}
            <div className="space-y-4">
                {stores.map((s) => <StoreCard key={s.id} store={s} cashiers={cashiers} dayNames={dayNames} errors={errors} defaultRecipients={recipients} defaultFrom={defaultFrom} mailReady={mailReady} extrasReady={extrasReady} />)}
            </div>
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
