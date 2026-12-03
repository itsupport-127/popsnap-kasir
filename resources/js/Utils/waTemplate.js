// Isi template WhatsApp (Pengaturan > Sapaan WhatsApp). Variabel tak dikenal dibiarkan apa adanya.
export function fillWaTemplate(tpl, vars) {
    return String(tpl || "").replace(/\{(\w+)\}/g, (m, k) => (vars[k] ?? m));
}
