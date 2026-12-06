<?php

namespace App\Http\Controllers\Apps;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseCashierShiftRequest;
use App\Http\Requests\ConfirmPasswordForForceCloseRequest;
use App\Http\Requests\StoreCashierShiftRequest;
use App\Http\Requests\UpdateCashierShiftExpensesRequest;
use App\Models\CashierShift;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CashierShiftService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierShiftController extends Controller
{
    public function __construct(
        private readonly CashierShiftService $cashierShiftService,
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'cashier_id' => $request->input('cashier_id'),
            'status' => $request->input('status'),
            'opened_from' => $request->input('opened_from'),
            'opened_to' => $request->input('opened_to'),
        ];

        $query = CashierShift::query()
            ->with(['user:id,name', 'openedBy:id,name', 'closedBy:id,name', 'reportEmailSentBy:id,name'])
            ->when($filters['cashier_id'], fn (Builder $builder, $cashierId) => $builder->where('user_id', $cashierId))
            ->when($filters['status'], fn (Builder $builder, $status) => $builder->where('status', $status))
            ->when($filters['opened_from'], fn (Builder $builder, $date) => $builder->whereDate('opened_at', '>=', $date))
            ->when($filters['opened_to'], fn (Builder $builder, $date) => $builder->whereDate('opened_at', '<=', $date))
            ->latest('opened_at');

        $query = $this->cashierShiftService->visibleToUser($query, $request->user());

        $shifts = $query->paginate(10)->withQueryString();
        $shifts->through(fn (CashierShift $shift) => $this->transformShift($shift));

        $activeShift = $this->cashierShiftService->getActiveShiftForUser($request->user()->id);
        $cashiers = $request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-force-close')
            ? User::query()->orderBy('name')->get(['id', 'name'])
            : collect([$request->user()->only(['id', 'name'])]);

        return Inertia::render('Dashboard/CashierShifts/Index', [
            'shifts' => $shifts,
            'filters' => $filters,
            'cashiers' => $cashiers,
            'activeShift' => $activeShift ? $this->transformShift($activeShift) : null,
            'photoboxStudios' => $this->cashierShiftService->studioOptions($request->user()),
            'photoboxStores' => $this->cashierShiftService->storeOptions($request->user()),
            'canForceClose' => $request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-force-close'),
            'canSendReportEmail' => $request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-close'),
        ]);
    }

    public function show(Request $request, CashierShift $cashierShift): Response
    {
        $cashierShift = $this->resolveVisibleShift($request, $cashierShift);

        return Inertia::render('Dashboard/CashierShifts/Show', [
            'cashierShift' => $this->transformShift($cashierShift),
            'itemRecap' => $this->cashierShiftService->calculateItemRecap($cashierShift),
            'photoboxRecap' => $this->cashierShiftService->calculatePhotoboxRecap($cashierShift, true, true),
            'photoboxDetail' => $this->cashierShiftService->calculatePhotoboxDetail($cashierShift),
            'photoboxVoucherCodes' => $this->cashierShiftService->calculatePhotoboxExtras($cashierShift, true, false)['voucher'],
            'canForceClose' => $request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-force-close'),
            'canSendReportEmail' => $request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-close'),
            'reportRecipients' => $this->cashierShiftService->reportRecipients($cashierShift),
            'storeLabel' => config('cashier_shift_report.store_label', 'POPSNAP'),
            'reportPreview' => $this->reportPreview($cashierShift),
            'justClosed' => $request->boolean('justClosed'),
        ]);
    }

    public function store(StoreCashierShiftRequest $request): RedirectResponse
    {
        $shift = $this->cashierShiftService->openShift(
            cashier: $request->user(),
            actor: $request->user(),
            openingCash: (int) $request->validated('opening_cash'),
            notes: $request->validated('notes'),
            studioIds: $request->validated('photobox_studio_ids') ?? [],
            storeId: $request->validated('photobox_store_id') ? (int) $request->validated('photobox_store_id') : null,
        );

        $this->auditLogService->log(
            event: 'cashier_shift.opened',
            module: 'cashier_shifts',
            auditable: $shift,
            description: 'Shift kasir dibuka.',
            after: $this->shiftAuditPayload($shift),
            meta: [
                'cashier_id' => $shift->user_id,
                'opened_by' => $shift->opened_by,
            ],
        );

        $target = $request->input('redirect_to') === 'transactions'
            ? route('transactions.index')
            : route('cashier-shifts.show', $shift);

        return redirect($target)->with('success', 'Shift kasir berhasil dibuka.');
    }

    public function close(CloseCashierShiftRequest $request, CashierShift $cashierShift, ConfirmPasswordForForceCloseRequest $confirmPasswordRequest): RedirectResponse
    {
        $cashierShift = $this->resolveVisibleShift($request, $cashierShift);
        $before = $this->shiftAuditPayload($cashierShift);
        $forceClose = $cashierShift->user_id !== $request->user()->id;

        if ($forceClose && ! ($request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-force-close'))) {
            abort(403);
        }

        if ($forceClose && ! $confirmPasswordRequest->recentlyConfirmed()) {
            $request->session()->put('url.intended', $request->headers->get('referer') ?: route('cashier-shifts.show', $cashierShift));
            $request->session()->put('security.step_up_context', [
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'intended' => $request->headers->get('referer') ?: route('cashier-shifts.show', $cashierShift),
                'target' => $cashierShift->id,
            ]);

            $this->auditLogService->log(
                event: 'security.privileged_action_challenged',
                module: 'security',
                auditable: $cashierShift,
                description: 'Force close shift memerlukan konfirmasi password ulang.',
                meta: [
                    'severity' => 'high',
                    'route' => $request->route()?->getName(),
                ],
            );

            return redirect()->route('password.confirm');
        }

        $closedShift = $this->cashierShiftService->closeShift(
            shift: $cashierShift,
            actor: $request->user(),
            actualCash: (int) $request->validated('actual_cash'),
            closeNotes: $request->validated('close_notes'),
            forceClose: $forceClose,
            expenseTotal: (int) ($request->validated('expense_total') ?? 0),
            expenseNotes: $request->validated('expense_notes'),
        );

        $this->auditLogService->log(
            event: $forceClose ? 'cashier_shift.force_closed' : 'cashier_shift.closed',
            module: 'cashier_shifts',
            auditable: $closedShift,
            description: $forceClose ? 'Shift kasir ditutup paksa.' : 'Shift kasir ditutup.',
            before: $before,
            after: $this->shiftAuditPayload($closedShift),
            meta: [
                'cashier_id' => $closedShift->user_id,
                'closed_by' => $closedShift->closed_by,
            ],
        );

        return to_route('cashier-shifts.show', ['cashierShift' => $closedShift->id, 'justClosed' => 1])
            ->with('success', 'Shift kasir berhasil ditutup.');
    }

    public function sendReportEmail(Request $request, CashierShift $cashierShift): RedirectResponse
    {
        $cashierShift = $this->resolveVisibleShift($request, $cashierShift);

        if (! ($request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-close'))) {
            abort(403);
        }

        if ($cashierShift->isOpen()) {
            return back()->with('error', 'Shift harus ditutup terlebih dahulu sebelum mengirim laporan email.');
        }

        try {
            $sentShift = $this->cashierShiftService->sendClosingReportEmail($cashierShift, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e; // pesan validasi (mis. belum ada penerima) ditampilkan seperti biasa
        } catch (\Throwable $e) {
            // Gagal kirim (SMTP salah / tidak terjangkau / timeout, view error, dll.) jangan jadi halaman error 500 yang tidak menjelaskan apa-apa:
            // catat lengkap di log server dan tampilkan penyebab singkatnya ke kasir.
            \Illuminate\Support\Facades\Log::error("[laporan tutup kasir] email shift #{$cashierShift->id} gagal: ".$e::class.': '.$e->getMessage(), ['exception' => $e]);
            $reason = trim(preg_replace('/\s+/', ' ', $e->getMessage()));

            return back()->with('error', 'Email laporan gagal terkirim ('.mb_substr($reason !== '' ? $reason : class_basename($e), 0, 160).'). Laporan shift tetap tersimpan; coba kirim lagi, atau minta admin memeriksa pengaturan email server (MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD).');
        }

        $this->auditLogService->log(
            event: 'cashier_shift.report_email_sent',
            module: 'cashier_shifts',
            auditable: $sentShift,
            description: 'Laporan tutup kasir dikirim via email.',
            meta: [
                'sent_to' => $sentShift->report_email_sent_to,
                'sent_by' => $sentShift->report_email_sent_by,
            ],
        );

        return back()->with('success', 'Email laporan tutup kasir berhasil dikirim.');
    }

    public function updateExpenses(UpdateCashierShiftExpensesRequest $request, CashierShift $cashierShift): RedirectResponse
    {
        $cashierShift = $this->resolveVisibleShift($request, $cashierShift);
        $before = $this->shiftAuditPayload($cashierShift);

        if (! ($request->user()->isSuperAdmin() || $request->user()->can('cashier-shifts-close'))) {
            abort(403);
        }

        $updatedShift = $this->cashierShiftService->updateExpenses(
            shift: $cashierShift,
            actor: $request->user(),
            expenseTotal: (int) ($request->validated('expense_total') ?? 0),
            expenseNotes: $request->validated('expense_notes'),
        );

        $this->auditLogService->log(
            event: 'cashier_shift.expenses_updated',
            module: 'cashier_shifts',
            auditable: $updatedShift,
            description: 'Data pengeluaran shift kasir diperbarui.',
            before: $before,
            after: $this->shiftAuditPayload($updatedShift),
            meta: [
                'cashier_id' => $updatedShift->user_id,
                'updated_by' => $request->user()->id,
            ],
        );

        return back()->with('success', 'Data pengeluaran shift kasir berhasil diperbarui.');
    }

    private function resolveVisibleShift(Request $request, CashierShift $cashierShift): CashierShift
    {
        $query = CashierShift::query()
            ->with(['user:id,name', 'openedBy:id,name', 'closedBy:id,name', 'reportEmailSentBy:id,name'])
            ->whereKey($cashierShift->id);

        $query = $this->cashierShiftService->visibleToUser($query, $request->user());

        return $query->firstOrFail();
    }

    private function transformShift(CashierShift $shift): array
    {
        $summary = $this->cashierShiftService->calculateSummary($shift);
        $photobox = $this->cashierShiftService->photoboxTotalsFor($shift);

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'opened_at' => optional($shift->opened_at)?->toISOString(),
            'closed_at' => optional($shift->closed_at)?->toISOString(),
            'opening_cash' => (int) $shift->opening_cash,
            'expected_cash' => $shift->isOpen() ? $summary['expected_cash'] : (int) $shift->expected_cash,
            'actual_cash' => $shift->actual_cash !== null ? (int) $shift->actual_cash : null,
            'cash_difference' => $shift->isOpen()
                ? null
                : ($shift->cash_difference !== null ? (int) $shift->cash_difference : null),
            'cash_sales_total' => $shift->isOpen() ? $summary['cash_sales_total'] : (int) $shift->cash_sales_total,
            'non_cash_sales_total' => $shift->isOpen() ? $summary['non_cash_sales_total'] : (int) $shift->non_cash_sales_total,
            'photobox_sales_total' => $photobox['photobox_sales_total'],
            'photobox_transactions_count' => $photobox['photobox_transactions_count'],
            // studio yang dipegang shift; kosong = semua studio
            'photobox_studios' => $this->cashierShiftService->studiosOf($shift),
            'photobox_scope_label' => $this->cashierShiftService->scopeLabel($shift),
            'cash_refund_total' => $shift->isOpen() ? $summary['cash_refund_total'] : (int) $shift->cash_refund_total,
            'non_cash_refund_total' => $shift->isOpen() ? $summary['non_cash_refund_total'] : (int) $shift->non_cash_refund_total,
            'transactions_count' => $shift->isOpen() ? $summary['transactions_count'] : (int) $shift->transactions_count,
            'sales_returns_count' => $shift->isOpen() ? $summary['sales_returns_count'] : (int) $shift->sales_returns_count,
            'notes' => $shift->notes,
            'close_notes' => $shift->close_notes,
            'expense_total' => (int) $shift->expense_total,
            'expense_notes' => $shift->expense_notes,
            'sales_grand_total' => ($shift->isOpen() ? $summary['cash_sales_total'] : (int) $shift->cash_sales_total)
                + ($shift->isOpen() ? $summary['non_cash_sales_total'] : (int) $shift->non_cash_sales_total),
            'report_email_sent_at' => optional($shift->report_email_sent_at)?->toISOString(),
            'report_email_sent_to' => $shift->report_email_sent_to,
            'report_email_sent_by' => $shift->reportEmailSentBy ? [
                'id' => $shift->reportEmailSentBy->id,
                'name' => $shift->reportEmailSentBy->name,
            ] : null,
            'user' => $shift->user ? [
                'id' => $shift->user->id,
                'name' => $shift->user->name,
            ] : null,
            'opened_by' => $shift->openedBy ? [
                'id' => $shift->openedBy->id,
                'name' => $shift->openedBy->name,
            ] : null,
            'closed_by' => $shift->closedBy ? [
                'id' => $shift->closedBy->id,
                'name' => $shift->closedBy->name,
            ] : null,
        ];
    }

    private function shiftAuditPayload(CashierShift $shift): array
    {
        return [
            'status' => $shift->status,
            'opening_cash' => (int) $shift->opening_cash,
            'expected_cash' => (int) ($shift->expected_cash ?? $shift->opening_cash),
            'actual_cash' => $shift->actual_cash !== null ? (int) $shift->actual_cash : null,
            'cash_difference' => $shift->cash_difference !== null ? (int) $shift->cash_difference : null,
            'transactions_count' => (int) ($shift->transactions_count ?? 0),
            'sales_returns_count' => (int) ($shift->sales_returns_count ?? 0),
            'photobox_studio_ids' => $shift->studioIds(),
            'photobox_store_id' => $shift->photobox_store_id ? (int) $shift->photobox_store_id : null,
        ];
    }

    /** Judul, sumber isi, dan angka yang sama persis dengan email laporan (supaya Preview di layar = isi email yang terkirim). */
    private function reportPreview(CashierShift $shift): ?array
    {
        if ($shift->isOpen()) {
            return null;
        }
        $mail = new \App\Mail\CashierShiftClosingReportMail($shift);
        $m = $mail->summary;

        return [
            'subject' => $mail->envelope()->subject,
            'title_label' => $mail->titleLabel,
            'source' => $m['source'],
            'show_store' => (bool) $m['show_store'],
            'show_photobox' => (bool) $m['show_photobox'],
            'cash' => (int) $m['cash'],
            'qris' => (int) $m['qris'],
            'photobox' => (int) $m['photobox'],
            'photobox_count' => (int) $m['photobox_count'],
            'store_total' => (int) $m['store_total'],
            'total' => (int) $m['total'],
            'expense' => (int) $m['expense'],
            'note' => $m['note'],
            'extras' => $m['photobox_extras'],
            'photobox_recap' => $m['photobox_recap'],
            'photobox_detail' => $m['photobox_detail'],
        ];
    }
}
