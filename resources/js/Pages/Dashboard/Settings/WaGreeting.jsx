import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, useForm } from "@inertiajs/react";
import { IconBrandWhatsapp, IconDeviceFloppy } from "@tabler/icons-react";
import toast from "react-hot-toast";
import { fillWaTemplate } from "@/Utils/waTemplate";

const SAMPLE = {
    nama: "Budi", brand: "Papyrus", link: "https://contoh.id/s/ABCD1234EF", invoice: "INV-0001",
    batas: "\n\nLink ini aktif sampai 10 Desember 2026 pukul 21.00 WIB, jadi jangan lupa diunduh sebelum itu ya.",
    total: "Rp 150.000", sisa: "Rp 50.000", jatuh_tempo: "10/12/2026", alasan: "jatuh tempo",
};

function Item({ name, item, value, onChange, error }) {
    const vars = Object.entries(item.vars || {});
    return (
        <div className="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
            <h3 className="font-semibold text-slate-900 dark:text-white">{item.label}</h3>
            <div className="mb-2 mt-2 flex flex-wrap gap-1.5">
                {vars.map(([v, d]) => (
                    <button key={v} type="button" title={d} onClick={() => onChange(value + `{${v}}`)} className="rounded-full border border-slate-200 px-2.5 py-1 font-mono text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">{`{${v}}`}</button>
                ))}
            </div>
            <textarea rows={4} value={value} onChange={(e) => onChange(e.target.value)} className="w-full rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
            {error && <p className="mt-1 text-xs text-rose-600">{error}</p>}
            <div className="mt-1 flex items-center justify-between text-xs text-slate-400">
                <span>{item.required ? `Wajib memuat {${item.required}}. ` : ""}Arahkan kursor ke variabel untuk keterangannya.</span>
                <button type="button" onClick={() => onChange(item.default)} className="underline">Kembalikan ke bawaan</button>
            </div>
            <p className="mb-1 mt-3 text-[11px] uppercase tracking-wide text-slate-400">Contoh hasil</p>
            <pre className="whitespace-pre-wrap rounded-xl bg-emerald-50 p-3 font-sans text-sm text-slate-700 dark:bg-emerald-950/30 dark:text-slate-200">{fillWaTemplate(value || item.default, SAMPLE)}</pre>
        </div>
    );
}

export default function WaGreeting({ groups, templates, brands }) {
    const { data, setData, post, processing, errors } = useForm({
        templates,
        brand_default: brands?.default ?? "Popsnap",
        brand_map: Object.entries(brands?.map ?? {}).map(([slug, name]) => ({ slug, name })),
    });
    const setRow = (i, k, v) => setData("brand_map", data.brand_map.map((r, j) => (j === i ? { ...r, [k]: v } : r)));
    const setOne = (name, v) => setData("templates", { ...data.templates, [name]: v });
    const submit = (e) => {
        e.preventDefault();
        post(route("settings.wa-greeting.update"), { preserveScroll: true, onSuccess: () => toast.success("Sapaan WhatsApp disimpan"), onError: () => toast.error("Gagal menyimpan, cek pesan merah") });
    };
    return (
        <>
            <Head title="Sapaan WhatsApp" />
            <div className="space-y-6">
                <div>
                    <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-white"><IconBrandWhatsapp size={26} /> Sapaan WhatsApp</h1>
                    <p className="text-sm text-slate-500 dark:text-slate-400">Isi pesan WhatsApp yang terisi otomatis di tiap menu, dikelompokkan menurut menu asalnya. Di Transaksi Photobox, <b>{"{brand}"}</b> otomatis jadi Popsnap atau Papyrus mengikuti link galeri.</p>
                </div>
                <form onSubmit={submit} className="space-y-6">
                    <section className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Nama brand ({"{brand}"})</h2>
                        <p className="mb-4 mt-1 text-sm text-slate-500 dark:text-slate-400">Nama yang tampil di pesan. Brand ditentukan dari alamat link galeri: alamat utama memakai nama utama, sedangkan subdomain brand (mis. <span className="font-mono">papyrus</span>.galeri.contoh.id) memakai nama sesuai daftar di bawah. Subdomain yang tidak didaftar memakai nama subdomainnya dengan huruf kapital di awal.</p>
                        <label className="mb-1 block text-xs text-slate-500">Nama utama (alamat galeri utama, dan menu Pelanggan)</label>
                        <input value={data.brand_default} onChange={(e) => setData("brand_default", e.target.value)} className="mb-4 w-full rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                        <label className="mb-1 block text-xs text-slate-500">Brand per subdomain galeri</label>
                        <div className="space-y-2">
                            {data.brand_map.map((r, i) => (
                                <div key={i} className="flex gap-2">
                                    <input placeholder="subdomain, mis. papyrus" value={r.slug} onChange={(e) => setRow(i, "slug", e.target.value)} className="w-1/3 rounded-xl border border-slate-200 bg-slate-50 p-2.5 font-mono text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                                    <input placeholder="nama tampil, mis. Papyrus" value={r.name} onChange={(e) => setRow(i, "name", e.target.value)} className="flex-1 rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                                    <button type="button" onClick={() => setData("brand_map", data.brand_map.filter((_, j) => j !== i))} className="rounded-xl border border-slate-200 px-3 text-sm text-rose-600 dark:border-slate-700">Hapus</button>
                                </div>
                            ))}
                        </div>
                        <button type="button" onClick={() => setData("brand_map", [...data.brand_map, { slug: "", name: "" }])} className="mt-3 text-sm font-semibold text-primary-600">+ Tambah brand</button>
                    </section>
                    {groups.map((g) => (
                        <section key={g.group} className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-lg font-semibold text-slate-900 dark:text-white">Menu: {g.group}</h2>
                            <p className="mb-4 mt-1 text-sm text-slate-500 dark:text-slate-400">{g.hint}</p>
                            <div className="space-y-4">
                                {Object.entries(g.items).map(([name, item]) => (
                                    <Item key={name} name={name} item={item} value={data.templates[name] ?? ""} onChange={(v) => setOne(name, v)} error={errors[`templates.${name}`]} />
                                ))}
                            </div>
                        </section>
                    ))}
                    <button type="submit" disabled={processing} className="inline-flex items-center gap-2 rounded-xl bg-primary-500 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><IconDeviceFloppy size={18} />Simpan semua</button>
                </form>
            </div>
        </>
    );
}

WaGreeting.layout = (page) => <DashboardLayout children={page} />;
