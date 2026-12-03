<?php

namespace App\Http\Controllers\Apps;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogService;
use App\Services\LoyaltyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SettingController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly LoyaltyService $loyaltyService
    ) {}

    /**
     * Show the target settings page
     */
    public function target()
    {
        $settings = [
            'monthly_sales_target' => Setting::get('monthly_sales_target', 0),
        ];

        return Inertia::render('Dashboard/Settings/Target', [
            'settings' => $settings,
        ]);
    }

    /**
     * Update target settings
     */
    public function updateTarget(Request $request)
    {
        $request->validate([
            'monthly_sales_target' => 'required|numeric|min:0',
        ]);

        Setting::set(
            'monthly_sales_target',
            $request->monthly_sales_target,
            'Target penjualan bulanan'
        );

        return back()->with('success', 'Target berhasil disimpan');
    }

    /**
     * Store profile settings page
     */
    public function storeProfile()
    {
        $settings = [
            'store_name' => Setting::get('store_name', ''),
            'store_logo' => Setting::get('store_logo', ''),
            'store_address' => Setting::get('store_address', ''),
            'store_phone' => Setting::get('store_phone', ''),
            'store_email' => Setting::get('store_email', ''),
            'store_website' => Setting::get('store_website', ''),
            'store_city' => Setting::get('store_city', ''),
        ];

        return Inertia::render('Dashboard/Settings/Store', [
            'settings' => $settings,
        ]);
    }

    /**
     * Update store profile settings
     */
    public function updateStoreProfile(Request $request)
    {
        $request->validate([
            'store_name' => 'required|string|max:255',
            'store_address' => 'required|string|max:500',
            'store_phone' => 'nullable|string|max:50',
            'store_email' => 'nullable|email|max:255',
            'store_website' => 'nullable|string|max:255',
            'store_city' => 'nullable|string|max:255',
            'store_logo' => 'nullable|image|max:2048',
        ]);

        $before = [
            'store_name' => Setting::get('store_name', ''),
            'store_address' => Setting::get('store_address', ''),
            'store_phone' => Setting::get('store_phone', ''),
            'store_email' => Setting::get('store_email', ''),
            'store_website' => Setting::get('store_website', ''),
            'store_city' => Setting::get('store_city', ''),
            'store_logo_changed' => false,
        ];

        $logoPath = Setting::get('store_logo');
        $logoChanged = false;

        if ($request->file('store_logo')) {
            if ($logoPath) {
                Storage::disk('public')->delete($logoPath);
            }
            $logoPath = $request->file('store_logo')->store('store', 'public');
            $logoChanged = true;
        }

        Setting::set('store_name', $request->store_name, 'Nama toko');
        Setting::set('store_address', $request->store_address, 'Alamat toko');
        Setting::set('store_phone', $request->store_phone, 'Telepon toko');
        Setting::set('store_email', $request->store_email, 'Email toko');
        Setting::set('store_website', $request->store_website, 'Website toko');
        Setting::set('store_city', $request->store_city, 'Kota/Kabupaten toko');
        Setting::set('store_logo', $logoPath, 'Logo toko');

        $this->auditLogService->log(
            event: 'store.setting.updated',
            module: 'store_settings',
            auditable: ['target_label' => 'Store Profile'],
            description: 'Profil toko diperbarui.',
            before: $before,
            after: [
                'store_name' => $request->store_name,
                'store_address' => $request->store_address,
                'store_phone' => $request->store_phone,
                'store_email' => $request->store_email,
                'store_website' => $request->store_website,
                'store_city' => $request->store_city,
                'store_logo_changed' => $logoChanged,
            ],
        );

        return back()->with('success', 'Profil toko berhasil diperbarui');
    }

    public const PRINT_VIEWS = ['invoice', 'thermal80', 'thermal58', 'shipping'];

    /**
     * Pengaturan printer / halaman print (dipakai Print.jsx & QZ Tray).
     */
    public static function printSettings(): array
    {
        $view = Setting::get('print_default_view', 'thermal58');

        return [
            'defaultView' => in_array($view, self::PRINT_VIEWS, true) ? $view : 'thermal58',
            'printerName' => trim((string) Setting::get('print_printer_name', 'POS-58')) ?: 'POS-58',
        ];
    }

    public function printer()
    {
        return Inertia::render('Dashboard/Settings/Printer', [
            'settings' => self::printSettings(),
        ]);
    }

    public function updatePrinter(Request $request)
    {
        $validated = $request->validate([
            'default_view' => ['required', 'in:'.implode(',', self::PRINT_VIEWS)],
            'printer_name' => ['required', 'string', 'max:100'],
        ]);

        Setting::set('print_default_view', $validated['default_view'], 'Tampilan default halaman print transaksi');
        Setting::set('print_printer_name', trim($validated['printer_name']), 'Nama printer struk (QZ Tray)');

        return back()->with('success', 'Pengaturan printer disimpan');
    }

    public function waGreeting()
    {
        return Inertia::render('Dashboard/Settings/WaGreeting', [
            'groups' => \App\Support\WaTemplates::groups(),
            'templates' => \App\Support\WaTemplates::all(),
            'brands' => \App\Support\WaTemplates::brands(),
        ]);
    }

    public function updateWaGreeting(Request $request)
    {
        $items = \App\Support\WaTemplates::items();
        $v = $request->validate([
            'templates' => ['required', 'array'], 'templates.*' => ['nullable', 'string', 'max:1500'],
            'brand_default' => ['nullable', 'string', 'max:60'],
            'brand_map' => ['nullable', 'array', 'max:30'],
            'brand_map.*.slug' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]*$/'],
            'brand_map.*.name' => ['nullable', 'string', 'max:60'],
        ]);
        $errors = [];
        foreach ($items as $name => $item) {
            $t = trim((string) ($v['templates'][$name] ?? ''));
            if ($t !== '' && ! empty($item['required']) && ! str_contains($t, '{'.$item['required'].'}')) {
                $errors["templates.$name"] = '"'.$item['label'].'" harus memuat {'.$item['required'].'}, kalau tidak penerima tidak mendapat link-nya.';
            }
        }
        if ($errors) {
            return back()->withErrors($errors);
        }
        $map = [];
        foreach ((array) ($v['brand_map'] ?? []) as $row) {
            $slug = strtolower(trim((string) ($row['slug'] ?? '')));
            $name = trim((string) ($row['name'] ?? ''));
            if ($slug !== '' && $name !== '') {
                $map[$slug] = $name;
            }
        }
        \App\Models\Setting::set('wa_brands', json_encode(['default' => trim((string) ($v['brand_default'] ?? '')), 'map' => $map]), 'Nama brand untuk pesan WhatsApp');
        foreach ($items as $name => $item) {
            \App\Models\Setting::set(\App\Support\WaTemplates::KEY_PREFIX.$name, trim((string) ($v['templates'][$name] ?? '')), 'Template WhatsApp: '.$item['label']);
        }

        return back()->with('success', 'Sapaan WhatsApp disimpan.');
    }

    public function loyalty()
    {
        return Inertia::render('Dashboard/Settings/Loyalty', [
            'settings' => $this->loyaltyService->settingsPayload(),
        ]);
    }

    public function updateLoyalty(Request $request)
    {
        $validated = $request->validate([
            'enable_earn' => ['required', 'boolean'],
            'enable_redeem' => ['required', 'boolean'],
            'earn_rate_amount' => ['required', 'integer', 'min:1'],
            'redeem_point_value' => ['required', 'integer', 'min:1'],
            'tiers' => ['required', 'array'],
            'tiers.regular' => ['required', 'integer', 'min:0'],
            'tiers.silver' => ['required', 'integer', 'min:0'],
            'tiers.gold' => ['required', 'integer', 'min:0'],
            'tiers.platinum' => ['required', 'integer', 'min:0'],
        ]);

        $orderedThresholds = [
            'regular' => (int) $validated['tiers']['regular'],
            'silver' => (int) $validated['tiers']['silver'],
            'gold' => (int) $validated['tiers']['gold'],
            'platinum' => (int) $validated['tiers']['platinum'],
        ];

        if (
            $orderedThresholds['silver'] < $orderedThresholds['regular']
            || $orderedThresholds['gold'] < $orderedThresholds['silver']
            || $orderedThresholds['platinum'] < $orderedThresholds['gold']
        ) {
            return back()
                ->withErrors([
                    'tiers' => 'Threshold tier harus berurutan dari Regular ke Platinum.',
                ])
                ->withInput();
        }

        $before = $this->loyaltyService->settingsPayload();
        $this->loyaltyService->updateSettings([
            ...$validated,
            'tiers' => $orderedThresholds,
        ]);
        $this->loyaltyService->syncAllMemberTiers();

        $this->auditLogService->log(
            event: 'loyalty.setting.updated',
            module: 'loyalty_settings',
            auditable: ['target_label' => 'Loyalty Settings'],
            description: 'Pengaturan loyalty diperbarui.',
            before: $before,
            after: $this->loyaltyService->settingsPayload()
        );

        return back()->with('success', 'Pengaturan loyalty berhasil disimpan');
    }
}
