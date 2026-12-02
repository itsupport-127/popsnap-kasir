<?php

namespace App\Http\Controllers\Apps;

use App\Http\Controllers\Controller;
use App\Models\PhotoboxStore;
use App\Models\PhotoboxStoreSchedule;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CashierShiftService;
use App\Services\StoreScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Jadwal buka/tutup shift otomatis + sumber laporan email, per toko photobox. Hanya admin. */
class StoreScheduleController extends Controller
{
    public function __construct(
        private readonly CashierShiftService $shifts,
        private readonly StoreScheduleService $schedules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): Response
    {
        $this->requireAdmin($request);
        abort_unless($this->schedules->schemaReady(), 503, 'Jalankan php artisan migrate dulu untuk memakai jadwal toko.');

        $rows = PhotoboxStoreSchedule::query()->get()->keyBy('store_id');
        $cashiers = User::query()->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $u) => $u->can('cashier-shifts-open') || $u->hasRole('admin') || $u->isSuperAdmin())
            ->values();

        return Inertia::render('Dashboard/StoreSchedules/Index', [
            'stores' => PhotoboxStore::query()->orderBy('name')->get(['id', 'name'])->map(function (PhotoboxStore $store) use ($rows) {
                $row = $rows->get($store->id) ?? new PhotoboxStoreSchedule(['store_id' => $store->id]);

                return [
                    'id' => $store->id,
                    'name' => $store->name,
                    'auto_open_enabled' => (bool) $row->auto_open_enabled,
                    'auto_close_enabled' => (bool) $row->auto_close_enabled,
                    'open_cashier_id' => $row->open_cashier_id,
                    'opening_cash' => (int) $row->opening_cash,
                    'days' => $row->normalizedDays(),
                    'report_source' => $row->report_source ?: PhotoboxStoreSchedule::SOURCE_ALL,
                    'auto_email_enabled' => (bool) $row->auto_email_enabled,
                    'report_recipients' => (string) ($row->report_recipients ?? ''),
                    'mail_from_address' => (string) ($row->mail_from_address ?? ''),
                    'mail_from_name' => (string) ($row->mail_from_name ?? ''),
                    'report_include_voucher' => (bool) ($row->report_include_voucher ?? false),
                    'report_include_test' => (bool) ($row->report_include_test ?? false),
                ];
            })->values(),
            'cashiers' => $cashiers,
            'recipients' => $this->shifts->reportRecipients(),
            'defaultFrom' => ['address' => config('mail.from.address'), 'name' => config('mail.from.name')],
            'mailReady' => Schema::hasColumn('photobox_store_schedules', 'report_recipients'),
            'extrasReady' => Schema::hasColumn('photobox_store_schedules', 'report_include_voucher'),
            'timezone' => config('app.timezone'),
            'now' => now()->format('d/m/Y H:i'),
            'dayNames' => PhotoboxStoreSchedule::DAY_NAMES,
        ]);
    }

    public function update(Request $request, PhotoboxStore $store): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($this->schedules->schemaReady(), 503, 'Jalankan php artisan migrate dulu.');

        $data = $request->validate([
            'auto_open_enabled' => ['required', 'boolean'],
            'auto_close_enabled' => ['required', 'boolean'],
            'open_cashier_id' => ['nullable', 'integer', 'exists:users,id'],
            'opening_cash' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'days' => ['required', 'array', 'size:7'],
            'days.*.open' => ['required', 'boolean'],
            'days.*.from' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'days.*.to' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'report_source' => ['required', 'in:'.implode(',', PhotoboxStoreSchedule::SOURCES)],
            'auto_email_enabled' => ['required', 'boolean'],
            'report_recipients' => ['nullable', 'string', 'max:1000'],
            'mail_from_address' => ['nullable', 'email', 'max:190'],
            'mail_from_name' => ['nullable', 'string', 'max:80'],
            'report_include_voucher' => ['sometimes', 'boolean'],
            'report_include_test' => ['sometimes', 'boolean'],
        ]);

        $recipientList = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($data['report_recipients'] ?? '')) ?: []))));
        foreach ($recipientList as $e) {
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['report_recipients' => "Email penerima tidak valid: {$e}"]);
            }
        }
        $extraCols = Schema::hasColumn('photobox_store_schedules', 'report_include_voucher')
            ? ['report_include_voucher' => (bool) ($data['report_include_voucher'] ?? false), 'report_include_test' => (bool) ($data['report_include_test'] ?? false)]
            : [];
        $mailCols = Schema::hasColumn('photobox_store_schedules', 'report_recipients')
            ? ['report_recipients' => implode(', ', $recipientList) ?: null, 'mail_from_address' => $data['mail_from_address'] ?? null ?: null, 'mail_from_name' => trim((string) ($data['mail_from_name'] ?? '')) ?: null]
            : [];

        $days = [];
        foreach (range(0, 6) as $i) {
            $d = $data['days'][$i] ?? $data['days'][(string) $i] ?? null;
            if (! $d) {
                throw ValidationException::withMessages(['days' => 'Jadwal 7 hari harus lengkap.']);
            }
            if ($d['open'] && $d['to'] <= $d['from']) {
                throw ValidationException::withMessages(['days' => PhotoboxStoreSchedule::DAY_NAMES[$i].': jam tutup harus setelah jam buka (tidak boleh melewati tengah malam).']);
            }
            $days[$i] = ['open' => (bool) $d['open'], 'from' => $d['from'], 'to' => $d['to']];
        }

        $cashierId = $data['open_cashier_id'] ?? null;
        if ($data['auto_open_enabled']) {
            if (! $cashierId) {
                throw ValidationException::withMessages(['open_cashier_id' => 'Pilih akun kasir untuk shift yang dibuka otomatis.']);
            }
            $allowed = $this->shifts->allowedStoreIds(User::query()->findOrFail($cashierId));
            if ($allowed !== null && ! in_array($store->id, $allowed, true)) {
                throw ValidationException::withMessages(['open_cashier_id' => 'Akun itu tidak punya akses ke toko '.$store->name.'. Atur dulu di menu Pengguna (Akses Toko Photobox).']);
            }
        }

        $before = PhotoboxStoreSchedule::query()->where('store_id', $store->id)->first()?->only(['auto_open_enabled', 'auto_close_enabled', 'open_cashier_id', 'opening_cash', 'report_source', 'auto_email_enabled', 'report_recipients', 'mail_from_address', 'mail_from_name', 'report_include_voucher', 'report_include_test']);
        $row = PhotoboxStoreSchedule::query()->updateOrCreate(['store_id' => $store->id], [
            'auto_open_enabled' => $data['auto_open_enabled'],
            'auto_close_enabled' => $data['auto_close_enabled'],
            'open_cashier_id' => $cashierId,
            'opening_cash' => (int) ($data['opening_cash'] ?? 0),
            'days' => $days,
            'report_source' => $data['report_source'],
            'auto_email_enabled' => $data['auto_email_enabled'],
            ...$mailCols,
            ...$extraCols,
        ]);

        $this->audit->log(
            event: 'photobox_store_schedule.updated',
            module: 'cashier_shift',
            auditable: $row,
            description: "Jadwal & laporan toko {$store->name} diperbarui.",
            before: $before,
            after: $row->only(['auto_open_enabled', 'auto_close_enabled', 'open_cashier_id', 'opening_cash', 'report_source', 'auto_email_enabled', 'report_recipients', 'mail_from_address', 'mail_from_name', 'report_include_voucher', 'report_include_test']),
        );

        return back()->with('success', "Jadwal & laporan toko {$store->name} disimpan.");
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user() && $this->shifts->canSeeAllPhotobox($request->user()), 403, 'Hanya admin yang boleh mengatur jadwal toko.');
    }
}
