<?php

namespace Tests\Feature\CashierShifts;

use App\Mail\CashierShiftClosingReportMail;
use App\Models\CashierShift;
use App\Models\PhotoboxStore;
use App\Models\PhotoboxStoreSchedule;
use App\Models\User;
use App\Services\CashierShiftService;
use App\Services\StoreScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Jadwal buka/tutup shift otomatis per toko + pilihan sumber laporan email. Senin 2026-11-30 (hari ke-1). */
class StoreScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // halaman error Inertia (mis. 403) tidak boleh bergantung pada build Vite di sandbox
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time, string $date = '2026-11-30'): Carbon
    {
        return Carbon::parse("$date $time:00");
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function store(string $name = 'POPSNAP'): PhotoboxStore
    {
        return PhotoboxStore::create(['name' => $name]);
    }

    private function schedule(PhotoboxStore $store, array $attrs = []): PhotoboxStoreSchedule
    {
        return PhotoboxStoreSchedule::create(array_merge([
            'store_id' => $store->id,
            'auto_open_enabled' => false,
            'auto_close_enabled' => true,
            'opening_cash' => 0,
            'days' => PhotoboxStoreSchedule::defaultDays(), // 09:00-21:00 semua hari
            'report_source' => 'all',
            'auto_email_enabled' => false,
        ], $attrs));
    }

    private function openShiftAt(User $u, PhotoboxStore $store, string $time, string $date = '2026-11-30'): CashierShift
    {
        Carbon::setTestNow($this->at($time, $date));

        return app(CashierShiftService::class)->openShift($u, $u, 100000, null, [], $store->id);
    }

    private function tick(string $time, string $date = '2026-11-30'): array
    {
        Carbon::setTestNow($this->at($time, $date));

        return app(StoreScheduleService::class)->tick();
    }

    public function test_auto_close_waits_for_closing_time_then_closes_without_inventing_cash_and_is_idempotent(): void
    {
        $store = $this->store();
        $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '10:00');

        $this->assertSame(0, $this->tick('20:59')['closed'], 'sebelum jam tutup: dibiarkan');
        $this->assertTrue($shift->fresh()->isOpen());

        $this->assertSame(1, $this->tick('21:00')['closed'], 'tepat jam tutup: ditutup');
        $s = $shift->fresh();
        $this->assertSame(CashierShift::STATUS_FORCE_CLOSED, $s->status);
        $this->assertNull($s->actual_cash);
        $this->assertNull($s->cash_difference);
        $this->assertNull($s->closed_by);
        $this->assertStringContainsString('sesuai jadwal toko POPSNAP', $s->close_notes);
        $this->assertStringContainsString('21:00', $s->close_notes);

        $this->assertSame(0, $this->tick('21:05')['closed'], 'putaran berikutnya tidak menyentuh lagi');
    }

    public function test_auto_close_off_or_other_store_or_overtime_shift_is_left_alone(): void
    {
        $a = $this->store('A');
        $b = $this->store('B');
        $this->schedule($a, ['auto_close_enabled' => false]);
        $this->schedule($b);
        $sa = $this->openShiftAt($this->user(), $a, '10:00');
        $sb = $this->openShiftAt($this->user(), $b, '10:00');
        $late = $this->store('C');
        $this->schedule($late);
        $sl = $this->openShiftAt($this->user(), $late, '21:30'); // dibuka SETELAH jam tutup: lembur, tidak ditutup jadwal

        $r = $this->tick('22:00');
        $this->assertSame(1, $r['closed']);
        $this->assertTrue($sa->fresh()->isOpen(), 'tombol tutup otomatis mati');
        $this->assertFalse($sb->fresh()->isOpen());
        $this->assertTrue($sl->fresh()->isOpen(), 'shift lembur tidak ditutup jadwal');
    }

    public function test_forgotten_shift_from_yesterday_is_closed_using_the_day_it_was_opened(): void
    {
        $store = $this->store();
        $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '10:00', '2026-11-29'); // Minggu, tidak ditutup
        $this->assertSame(1, $this->tick('08:00')['closed'], 'jam tutup kemarin sudah lewat: ditutup walau hari ini belum buka');
        $this->assertFalse($shift->fresh()->isOpen());
    }

    public function test_holiday_has_no_closing_time(): void
    {
        $store = $this->store();
        $days = PhotoboxStoreSchedule::defaultDays();
        $days[1]['open'] = false; // Senin libur
        $this->schedule($store, ['days' => $days]);
        $shift = $this->openShiftAt($this->user(), $store, '10:00');
        $this->assertSame(0, $this->tick('23:00')['closed']);
        $this->assertTrue($shift->fresh()->isOpen());
    }

    public function test_auto_close_sends_report_email_only_when_enabled_and_never_breaks_when_no_recipient(): void
    {
        Mail::fake();
        config(['cashier_shift_report.recipients' => ['owner@example.com']]);
        $on = $this->store('ON');
        $off = $this->store('OFF');
        $this->schedule($on, ['auto_email_enabled' => true]);
        $this->schedule($off, ['auto_email_enabled' => false]);
        $s1 = $this->openShiftAt($this->user(), $on, '10:00');
        $this->openShiftAt($this->user(), $off, '10:00');

        $r = $this->tick('21:00');
        $this->assertSame(2, $r['closed']);
        $this->assertSame(1, $r['emailed']);
        Mail::assertSent(CashierShiftClosingReportMail::class, 1);
        $s1 = $s1->fresh();
        $this->assertNotNull($s1->report_email_sent_at);
        $this->assertNull($s1->report_email_sent_by, 'dikirim sistem, bukan orang');

        // tanpa penerima: shift tetap tertutup, tidak melempar error
        config(['cashier_shift_report.recipients' => []]);
        $third = $this->store('THIRD');
        $this->schedule($third, ['auto_email_enabled' => true]);
        $s3 = $this->openShiftAt($this->user(), $third, '10:00', '2026-12-01');
        $r = $this->tick('21:00', '2026-12-01');
        $this->assertFalse($s3->fresh()->isOpen());
        $this->assertSame(0, $r['emailed']);
    }

    public function test_auto_open_opens_once_per_day_within_hours_in_the_chosen_cashiers_name(): void
    {
        $store = $this->store();
        $cashier = $this->user();
        $this->schedule($store, ['auto_close_enabled' => false, 'auto_open_enabled' => true, 'open_cashier_id' => $cashier->id, 'opening_cash' => 150000]);

        $this->assertSame(0, $this->tick('08:59')['opened'], 'sebelum jam buka');
        $this->assertSame(1, $this->tick('09:00')['opened'], 'tepat jam buka');
        $shift = CashierShift::query()->where('photobox_store_id', $store->id)->first();
        $this->assertSame($cashier->id, $shift->user_id);
        $this->assertSame(150000, (int) $shift->opening_cash);
        $this->assertStringContainsString('Dibuka otomatis', (string) $shift->notes);

        $this->assertSame(0, $this->tick('09:01')['opened'], 'sudah ada shift toko ini hari ini');

        // kasir menutup sendiri siang hari: jadwal tidak membuka lagi di hari yang sama
        Carbon::setTestNow($this->at('12:00'));
        app(CashierShiftService::class)->closeShift($shift, $cashier, 150000);
        $this->assertSame(0, $this->tick('13:00')['opened']);
        $this->assertSame(1, CashierShift::query()->count());

        // hari berikutnya buka lagi
        $this->assertSame(1, $this->tick('09:00', '2026-12-01')['opened']);
        $this->assertSame(2, CashierShift::query()->count());
    }

    public function test_auto_open_skips_after_closing_time_on_holiday_without_cashier_or_when_disabled(): void
    {
        $store = $this->store();
        $cashier = $this->user();
        $days = PhotoboxStoreSchedule::defaultDays();
        $days[2]['open'] = false; // Selasa libur
        $sch = $this->schedule($store, ['auto_close_enabled' => false, 'auto_open_enabled' => true, 'open_cashier_id' => $cashier->id, 'days' => $days]);

        $this->assertSame(0, $this->tick('21:00')['opened'], 'sudah lewat jam tutup');
        $this->assertSame(0, $this->tick('10:00', '2026-12-01')['opened'], 'hari libur');
        $sch->update(['open_cashier_id' => null]);
        $this->assertSame(0, $this->tick('10:00')['opened'], 'belum ada akun kasir');
        $sch->update(['open_cashier_id' => $cashier->id, 'auto_open_enabled' => false]);
        $this->assertSame(0, $this->tick('10:00')['opened'], 'tombol buka otomatis mati');
        $this->assertSame(0, CashierShift::query()->count());
    }

    public function test_auto_open_failure_does_not_crash_and_retries_later(): void
    {
        Cache::flush();
        $a = $this->store('A');
        $b = $this->store('B');
        $cashier = $this->user();
        $this->openShiftAt($cashier, $b, '08:00'); // akun ini masih memegang shift terbuka di toko lain
        $this->schedule($a, ['auto_close_enabled' => false, 'auto_open_enabled' => true, 'open_cashier_id' => $cashier->id]);

        $this->assertSame(0, $this->tick('09:00')['opened']);
        $this->assertSame(1, CashierShift::query()->count());
        $this->assertSame(0, $this->tick('09:01')['opened'], 'gagal baru saja: tidak diulang tiap menit');
    }

    public function test_report_source_manual_photobox_or_all_changes_the_email_content(): void
    {
        $store = $this->store();
        $sch = $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '10:00');
        $shift->update(['status' => CashierShift::STATUS_CLOSED, 'closed_at' => now(), 'cash_sales_total' => 50000, 'non_cash_sales_total' => 20000, 'expense_total' => 5000, 'expense_notes' => 'galon']);

        $all = (new CashierShiftClosingReportMail($shift->fresh()));
        $this->assertSame('all', $all->summary['source']);
        $this->assertStringContainsString('QRIS Photobox', $all->render());
        $this->assertStringContainsString('Cash', $all->render());
        $this->assertStringEndsWith('(KASIR + PHOTOBOX)', $all->envelope()->subject);

        $sch->update(['report_source' => 'manual']);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $html = $m->render();
        $this->assertSame(70000, $m->summary['total']);
        $this->assertStringContainsString('QRIS Toko', $html);
        $this->assertStringNotContainsString('QRIS Photobox', $html);
        $this->assertStringNotContainsString('Total photobox', $html);
        $this->assertStringContainsString('(KASIR)', $m->envelope()->subject);

        $sch->update(['report_source' => 'photobox']);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $html = $m->render();
        $this->assertSame(0, $m->summary['cash']);
        $this->assertSame(0, $m->summary['qris']);
        $this->assertSame(0, $m->summary['total'], 'kasir manual tidak ikut; photobox kosong di tes ini');
        $this->assertStringContainsString('QRIS Photobox', $html);
        $this->assertStringNotContainsString('QRIS Toko', $html);
        $this->assertStringNotContainsString('Item Terjual · KASIR', $html);
        $this->assertStringNotContainsString('galon', $html);
        $this->assertStringContainsString('(PHOTOBOX)', $m->envelope()->subject);
    }

    public function test_shift_without_schedule_row_or_store_keeps_the_old_report(): void
    {
        $u = $this->user();
        $shift = app(CashierShiftService::class)->openShift($u, $u, 0, null, [], null);
        $this->assertSame('all', app(StoreScheduleService::class)->reportSourceFor($shift));
        $store = $this->store();
        $s2 = $this->openShiftAt($this->user(), $store, '10:00');
        $this->assertSame('all', app(StoreScheduleService::class)->reportSourceFor($s2), 'toko tanpa baris jadwal');
    }

    public function test_only_admin_can_save_a_schedule_and_it_validates_input(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'photobox-manage', 'guard_name' => 'web']);
        $store = $this->store();
        $cashier = $this->user();
        $payload = fn (array $o = []) => array_merge([
            'auto_open_enabled' => false, 'auto_close_enabled' => true, 'open_cashier_id' => null, 'opening_cash' => 0,
            'days' => PhotoboxStoreSchedule::defaultDays(), 'report_source' => 'manual', 'auto_email_enabled' => true,
        ], $o);

        $notAdmin = $this->user();
        $notAdmin->givePermissionTo('photobox-manage');
        $this->actingAs($notAdmin)->put(route('photobox-store-schedules.update', $store), $payload())->assertForbidden();

        $admin = $this->user();
        $admin->assignRole('admin');
        $admin->givePermissionTo('photobox-manage');
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload())->assertSessionHasNoErrors();
        $row = PhotoboxStoreSchedule::where('store_id', $store->id)->first();
        $this->assertSame('manual', $row->report_source);
        $this->assertTrue($row->auto_email_enabled);
        $this->assertCount(7, $row->days);

        $bad = PhotoboxStoreSchedule::defaultDays();
        $bad[3] = ['open' => true, 'from' => '20:00', 'to' => '10:00'];
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['days' => $bad]))->assertSessionHasErrors('days');
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['report_source' => 'semua']))->assertSessionHasErrors('report_source');
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['auto_open_enabled' => true]))->assertSessionHasErrors('open_cashier_id');

        // akun yang dibatasi ke toko lain tidak boleh jadi pembuka toko ini
        $other = $this->store('LAIN');
        DB::table('photobox_store_user')->insert(['user_id' => $cashier->id, 'store_id' => $other->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['auto_open_enabled' => true, 'open_cashier_id' => $cashier->id]))->assertSessionHasErrors('open_cashier_id');
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $other), $payload(['auto_open_enabled' => true, 'open_cashier_id' => $cashier->id, 'opening_cash' => 100000]))->assertSessionHasNoErrors();
        $this->assertSame(100000, (int) PhotoboxStoreSchedule::where('store_id', $other->id)->value('opening_cash'));
    }

    public function test_recipients_and_sender_are_per_store_with_server_default_fallback(): void
    {
        Mail::fake();
        config(['cashier_shift_report.recipients' => ['default@contoh.com'], 'mail.from.address' => 'server@contoh.com', 'mail.from.name' => 'Server']);
        $store = $this->store();
        $sch = $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '10:00');
        $shift->update(['status' => CashierShift::STATUS_CLOSED, 'closed_at' => now()]);
        $svc = app(CashierShiftService::class);

        // kosong = bawaan server
        $this->assertSame(['default@contoh.com'], $svc->reportRecipients($shift->fresh()));
        $this->assertNull((new CashierShiftClosingReportMail($shift->fresh()))->envelope()->from);

        // diisi = milik toko (email rusak dibuang), pengirim ikut
        $sch->update(['report_recipients' => 'a@contoh.com, b@contoh.com; salah', 'mail_from_address' => 'ccm@contoh.com', 'mail_from_name' => 'Laporan CCM']);
        $this->assertSame(['a@contoh.com', 'b@contoh.com'], $svc->reportRecipients($shift->fresh()));
        $from = (new CashierShiftClosingReportMail($shift->fresh()))->envelope()->from;
        $this->assertSame('ccm@contoh.com', $from->address);
        $this->assertSame('Laporan CCM', $from->name);

        $svc->sendClosingReportEmail($shift->fresh(), null);
        Mail::assertSent(CashierShiftClosingReportMail::class, fn ($m) => $m->hasTo('a@contoh.com') && $m->hasTo('b@contoh.com') && ! $m->hasTo('default@contoh.com'));
        $this->assertSame('a@contoh.com, b@contoh.com', $shift->fresh()->report_email_sent_to);

        // toko lain tidak terpengaruh
        $other = $this->store('LAIN');
        $this->schedule($other);
        $s2 = $this->openShiftAt($this->user(), $other, '10:00');
        $this->assertSame(['default@contoh.com'], $svc->reportRecipients($s2->fresh()));
    }

    public function test_admin_saves_recipients_and_sender_and_bad_email_is_rejected(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'photobox-manage', 'guard_name' => 'web']);
        $store = $this->store();
        $admin = $this->user();
        $admin->assignRole('admin');
        $admin->givePermissionTo('photobox-manage');
        $payload = fn (array $o = []) => array_merge([
            'auto_open_enabled' => false, 'auto_close_enabled' => false, 'open_cashier_id' => null, 'opening_cash' => 0,
            'days' => PhotoboxStoreSchedule::defaultDays(), 'report_source' => 'all', 'auto_email_enabled' => false,
        ], $o);

        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload([
            'report_recipients' => "x@contoh.com\ny@contoh.com, x@contoh.com", 'mail_from_address' => 'dari@contoh.com', 'mail_from_name' => 'CCM',
        ]))->assertSessionHasNoErrors();
        $row = PhotoboxStoreSchedule::where('store_id', $store->id)->first();
        $this->assertSame('x@contoh.com, y@contoh.com', $row->report_recipients);
        $this->assertSame('dari@contoh.com', $row->mail_from_address);

        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['report_recipients' => 'bukan-email']))->assertSessionHasErrors('report_recipients');
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['mail_from_address' => 'salah']))->assertSessionHasErrors('mail_from_address');

        // dikosongkan = kembali ke bawaan
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $payload(['report_recipients' => '', 'mail_from_address' => '', 'mail_from_name' => '']))->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertNull($row->report_recipients);
        $this->assertNull($row->mail_from_address);
    }

    public function test_email_title_carries_store_name_and_account_name(): void
    {
        $ccm = $this->store('Toko CCM');
        $this->schedule($ccm);
        $u = User::factory()->create(['name' => 'ccm']);
        $shift = $this->openShiftAt($u, $ccm, '10:00');
        $shift->update(['status' => CashierShift::STATUS_CLOSED, 'closed_at' => now()]);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $this->assertSame('TOKO CCM - CCM', mb_strtoupper($m->titleLabel));
        $this->assertStringContainsString('TUTUP KASIR TOKO CCM - CCM', $m->envelope()->subject);
        $this->assertStringContainsString('TUTUP KASIR TOKO CCM - CCM', $m->render());

        $pop = $this->store('Toko Popsnap');
        $this->schedule($pop);
        $s2 = $this->openShiftAt(User::factory()->create(['name' => 'Kasir Pagi']), $pop, '10:00');
        $s2->update(['status' => CashierShift::STATUS_CLOSED, 'closed_at' => now()]);
        $this->assertStringContainsString('TOKO POPSNAP - KASIR PAGI', (new CashierShiftClosingReportMail($s2->fresh()))->envelope()->subject);

        $s3 = CashierShift::create(['user_id' => $u->id, 'opened_by' => $u->id, 'opened_at' => now(), 'status' => CashierShift::STATUS_CLOSED, 'closed_at' => now(), 'opening_cash' => 0, 'expected_cash' => 0]);
        $this->assertStringContainsString('POPSNAP - CCM', (new CashierShiftClosingReportMail($s3->fresh()))->envelope()->subject);
    }

    public function test_email_title_date_is_the_opening_day_even_if_closed_later(): void
    {
        $store = $this->store('Toko CCM');
        $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '09:00');
        $shift->update(['status' => CashierShift::STATUS_FORCE_CLOSED, 'closed_at' => $shift->opened_at->copy()->addDay()->setTime(9, 38)]);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $open = $shift->opened_at;
        $this->assertStringContainsString("{$open->day} ", $m->dateLabel);
        $this->assertSame($open->year, (int) substr($m->dateLabel, -4));
        $this->assertSame($open->day, (int) explode(' ', $m->dateLabel)[0]);
        $this->assertStringContainsString(mb_strtoupper($m->dateLabel), $m->envelope()->subject);
        $this->assertNotSame($open->day, $shift->fresh()->closed_at->day, 'tes ini baru berarti kalau hari tutup beda dengan hari buka');
    }

    public function test_shift_page_preview_matches_the_email_for_each_source(): void
    {
        $store = $this->store('Toko CCM');
        $sch = $this->schedule($store);
        $u = User::factory()->create(['name' => 'ccm']);
        $u->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'cashier-shifts-access', 'guard_name' => 'web']));
        $shift = $this->openShiftAt($u, $store, '10:00');
        $shift->update(['status' => CashierShift::STATUS_CLOSED, 'closed_at' => now(), 'cash_sales_total' => 50000, 'non_cash_sales_total' => 20000]);

        foreach (['all' => [true, true, '(KASIR + PHOTOBOX)', 70000], 'manual' => [true, false, '(KASIR)', 70000], 'photobox' => [false, true, '(PHOTOBOX)', 0]] as $src => [$st, $pb, $suffix, $total]) {
            $sch->update(['report_source' => $src]);
            $this->actingAs($u)->get(route('cashier-shifts.show', $shift))
                ->assertOk()
                ->assertInertia(fn ($p) => $p->where('reportPreview.source', $src)->where('reportPreview.show_store', $st)->where('reportPreview.show_photobox', $pb)
                    ->where('reportPreview.total', $total)
                    ->where('reportPreview.subject', fn ($sub) => str_contains($sub, 'TOKO CCM - CCM') && str_ends_with($sub, $suffix)));
        }
    }

    public function test_report_can_include_voucher_and_test_transactions_per_store_without_touching_totals(): void
    {
        $store = $this->store('Toko CCM');
        $sch = $this->schedule($store);
        $studio = new \App\Models\PhotoboxStudio(['name' => 'Studio 1990', 'is_active' => true, 'token_hash' => bin2hex(random_bytes(32)), 'store_id' => $store->id]);
        $studio->save();
        $u = User::factory()->create(['name' => 'ccm']);
        $shift = $this->openShiftAt($u, $store, '09:00');
        $mk = function (int $n, int $amount, bool $test, ?string $voucher) use ($studio) {
            (new \App\Models\PhotoboxTransaction([
                'order_no' => "PB-T-0$n", 'studio_id' => $studio->id, 'mode' => 'photo', 'method' => $amount > 0 ? 'qris' : 'voucher', 'amount' => $amount,
                'status' => 'paid', 'is_test' => $test, 'voucher_code' => $voucher, 'booth_created_at' => $this->at('10:00'), 'paid_at' => $this->at('10:01'),
            ]))->save();
        };
        $mk(1, 35000, false, null);           // QRIS asli
        $mk(2, 0, false, 'GRATIS1');          // voucher
        $mk(3, 0, false, 'GRATIS1');
        $mk(4, 0, false, 'STAFF');
        $mk(5, 35000, true, null);            // test
        $mk(6, 0, true, 'TESTV');             // test voucher
        Carbon::setTestNow($this->at('22:15'));
        app(CashierShiftService::class)->closeShift($shift->fresh(), $u, 0, null);
        $shift = $shift->fresh();

        // bawaan: mati, tidak ada rincian tambahan; total hanya QRIS asli
        $m = new CashierShiftClosingReportMail($shift);
        $this->assertSame(['voucher' => null, 'test' => null], $m->summary['photobox_extras']);
        $this->assertSame(35000, $m->summary['photobox']);
        $this->assertStringNotContainsString('Voucher dipakai', $m->render());
        $this->assertSame(0, $m->summary['photobox_recap']['voucher_total']);
        $this->assertSame(0, $m->summary['photobox_recap']['test_total']);

        // voucher on
        $sch->update(['report_include_voucher' => true]);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $this->assertSame(3, $m->summary['photobox_extras']['voucher']['count']);
        $this->assertSame([['code' => 'GRATIS1', 'qty' => 2], ['code' => 'STAFF', 'qty' => 1]], $m->summary['photobox_extras']['voucher']['items']);
        $this->assertNull($m->summary['photobox_extras']['test']);
        $this->assertStringContainsString('Voucher dipakai', $m->render());
        $this->assertSame(['voucher' => true, 'test' => false], $m->summary['photobox_recap']['extras']);
        $this->assertSame(3, $m->summary['photobox_recap']['voucher_total']);
        $this->assertSame(0, $m->summary['photobox_recap']['test_total'], 'test belum dinyalakan');
        $this->assertStringContainsString('GRATIS1', $m->render());
        $this->assertStringNotContainsString('Transaksi uji', $m->render());

        // test on (dan voucher tetap tidak mencampur test)
        $sch->update(['report_include_test' => true]);
        $m = new CashierShiftClosingReportMail($shift->fresh());
        $this->assertSame(2, $m->summary['photobox_recap']['test_total']);
        $this->assertSame(3, $m->summary['photobox_recap']['voucher_total']);
        $row = collect($m->summary['photobox_recap']['items'])->firstWhere('name', 'Studio 1990');
        $this->assertNotNull($row);
        $this->assertStringContainsString('>Test<', $m->render());

        // total penjualan tidak berubah oleh rincian tambahan; sumber "kasir manual saja" menyembunyikannya
        $this->assertSame(35000, $m->summary['photobox']);
        $this->assertSame(35000, $m->summary['total']);
        $sch->update(['report_source' => 'manual']);
        $this->assertSame(['voucher' => null, 'test' => null], (new CashierShiftClosingReportMail($shift->fresh()))->summary['photobox_extras']);
    }

    public function test_shift_page_always_shows_voucher_and_test_columns_even_when_email_options_are_off(): void
    {
        $store = $this->store('Toko CCM');
        $this->schedule($store); // opsi email voucher & test MATI
        $studio = new \App\Models\PhotoboxStudio(['name' => 'Studio CCM Music', 'is_active' => true, 'token_hash' => bin2hex(random_bytes(32)), 'store_id' => $store->id]);
        $studio->save();
        $u = User::factory()->create(['name' => 'ccm']);
        $u->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'cashier-shifts-access', 'guard_name' => 'web']));
        $shift = $this->openShiftAt($u, $store, '09:00');
        foreach ([[1, 35000, false, null], [2, 0, false, 'V1'], [3, 0, true, null]] as [$n, $amt, $test, $v]) {
            (new \App\Models\PhotoboxTransaction(['order_no' => "PB-P-0$n", 'studio_id' => $studio->id, 'mode' => 'photo', 'method' => 'qris', 'amount' => $amt, 'status' => 'paid', 'is_test' => $test, 'voucher_code' => $v, 'paid_at' => $this->at('10:00')]))->save();
        }
        Carbon::setTestNow($this->at('22:15'));
        app(CashierShiftService::class)->closeShift($shift->fresh(), $u, 0, null);

        $this->actingAs($u)->get(route('cashier-shifts.show', $shift))->assertOk()
            ->assertInertia(fn ($p) => $p->where('photoboxRecap.extras.voucher', true)->where('photoboxRecap.extras.test', true)
                ->where('photoboxRecap.voucher_total', 1)->where('photoboxRecap.test_total', 1)->where('photoboxRecap.sessions', 1)
                ->where('photoboxVoucherCodes.items.0.code', 'V1'));
    }

    public function test_admin_saves_voucher_and_test_options(): void
    {
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'photobox-manage', 'guard_name' => 'web']);
        $store = $this->store();
        $admin = $this->user();
        $admin->assignRole('admin');
        $admin->givePermissionTo('photobox-manage');
        $base = ['auto_open_enabled' => false, 'auto_close_enabled' => false, 'open_cashier_id' => null, 'opening_cash' => 0, 'days' => PhotoboxStoreSchedule::defaultDays(), 'report_source' => 'all', 'auto_email_enabled' => false];
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $base + ['report_include_voucher' => true, 'report_include_test' => false])->assertSessionHasNoErrors();
        $row = PhotoboxStoreSchedule::where('store_id', $store->id)->first();
        $this->assertTrue($row->report_include_voucher);
        $this->assertFalse($row->report_include_test);
        $this->actingAs($admin)->put(route('photobox-store-schedules.update', $store), $base + ['report_include_voucher' => false, 'report_include_test' => true])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertFalse($row->report_include_voucher);
        $this->assertTrue($row->report_include_test);
    }

    public function test_detail_lists_every_transaction_in_email_and_shift_page_without_touching_totals(): void
    {
        $store = $this->store('Toko CCM');
        $this->schedule($store); // opsi voucher/test email MATI: rincian tetap tampil
        $studio = new \App\Models\PhotoboxStudio(['name' => 'Studio CCM Music', 'is_active' => true, 'token_hash' => bin2hex(random_bytes(32)), 'store_id' => $store->id]);
        $studio->save();
        $u = User::factory()->create(['name' => 'ccm']);
        $u->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'cashier-shifts-access', 'guard_name' => 'web']));
        $shift = $this->openShiftAt($u, $store, '09:00');
        $mk = fn ($no, $amt, $status, $test, $v, $time, $paid = true) => (new \App\Models\PhotoboxTransaction([
            'order_no' => $no, 'studio_id' => $studio->id, 'mode' => 'photo', 'method' => $v ? 'voucher' : 'qris', 'amount' => $amt, 'status' => $status,
            'is_test' => $test, 'voucher_code' => $v, 'paid_at' => $paid ? $this->at($time) : null, 'booth_created_at' => $this->at($time),
        ]))->save();
        $mk('PB-D-01', 35000, 'paid', false, null, '10:00');
        $mk('PB-D-02', 0, 'paid', false, 'VCH1', '10:30');
        $mk('PB-D-03', 35000, 'paid', true, null, '11:00');
        $mk('PB-D-04', 35000, 'pending', false, null, '11:30', false);
        $mk('PB-D-05', 35000, 'expired', false, null, '12:00', false);
        $mk('PB-D-06', 35000, 'failed', false, null, '12:30', false);
        $mk('PB-D-07', 35000, 'paid', false, null, '05:00', true); // sebelum shift dibuka: tidak ikut
        Carbon::setTestNow($this->at('22:15'));
        app(CashierShiftService::class)->closeShift($shift->fresh(), $u, 0, null);

        $d = app(CashierShiftService::class)->calculatePhotoboxDetail($shift->fresh());
        $this->assertSame(['PB-D-01', 'PB-D-02', 'PB-D-03', 'PB-D-04', 'PB-D-05', 'PB-D-06'], array_column($d['rows'], 'order_no'));
        $this->assertSame(['qris', 'voucher', 'test', 'qris', 'qris', 'qris'], array_column($d['rows'], 'kind'));
        $this->assertSame(['paid', 'paid', 'paid', 'pending', 'expired', 'failed'], array_column($d['rows'], 'status'));
        $this->assertSame(['all' => 6, 'paid' => 1, 'voucher' => 1, 'test' => 1, 'unpaid' => 3], $d['counts']);

        $m = new CashierShiftClosingReportMail($shift->fresh());
        $html = $m->render();
        foreach (['Rincian semua transaksi photobox', 'PB-D-04', 'Menunggu', 'Kedaluwarsa', 'Gagal', 'VCH1', 'TEST'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertSame(35000, $m->summary['total']); // rincian tidak mengubah total

        $this->actingAs($u)->get(route('cashier-shifts.show', $shift))->assertOk()
            ->assertInertia(fn ($p) => $p->where('photoboxDetail.counts.all', 6)->where('photoboxDetail.rows.3.status', 'pending'));
    }

    public function test_gallery_brand_name_follows_link_subdomain(): void
    {
        config(['services.popsnap_gallery.url' => 'https://galeri.contoh.id']);
        $this->assertSame('Popsnap', \App\Services\GalleryStatus::brandName('https://galeri.contoh.id/s/ABCDEFGHJK'));
        $this->assertSame('Papyrus', \App\Services\GalleryStatus::brandName('https://papyrus.galeri.contoh.id/s/ABCDEFGHJK'));
        $this->assertSame('Popsnap', \App\Services\GalleryStatus::brandName(null));
        \App\Models\Setting::set('wa_brands', json_encode(['default' => 'POPSNAP Studio', 'map' => ['papyrus' => 'Papyrus Photobox']]), 'x');
        $this->assertSame('Papyrus Photobox', \App\Services\GalleryStatus::brandName('https://papyrus.galeri.contoh.id/s/ABCDEFGHJK'));
        $this->assertSame('POPSNAP Studio', \App\Services\GalleryStatus::brandName('https://galeri.contoh.id/s/ABCDEFGHJK'));
        $this->assertSame('Lain Brand', \App\Services\GalleryStatus::brandName('https://lain-brand.galeri.contoh.id/s/ABCDEFGHJK'));
        \App\Models\Setting::set('wa_brands', json_encode(['default' => '', 'map' => []]), 'x');
        $this->assertSame('Popsnap', \App\Services\GalleryStatus::brandName('https://lain.example.com/s/x'));
    }

    public function test_wa_templates_default_save_require_link_and_feed_crm(): void
    {
        $defaults = \App\Support\WaTemplates::defaults();
        $this->assertSame($defaults, \App\Support\WaTemplates::all());
        $this->assertSame(['gallery', 'customer', 'history_invoice', 'receivable_share', 'crm_invoice', 'crm_receivable_share', 'crm_receivable_reminder', 'crm_inactive'], array_keys($defaults));
        $u = User::factory()->create();
        $u->givePermissionTo(Permission::firstOrCreate(['name' => 'dashboard-access', 'guard_name' => 'web']));
        $this->actingAs($u)->get(route('settings.wa-greeting'))->assertOk();
        $this->actingAs($u)->post(route('settings.wa-greeting.update'), ['templates' => ['gallery' => 'Halo {nama}, tanpa link']])->assertSessionHasErrors('templates.gallery');
        $this->actingAs($u)->post(route('settings.wa-greeting.update'), ['brand_default' => 'POPSNAP', 'brand_map' => [['slug' => 'Papyrus', 'name' => 'Papyrus Studio'], ['slug' => '', 'name' => 'abaikan']], 'templates' => ['gallery' => 'Halo {nama} dari {brand}: {link}', 'crm_inactive' => 'Kangen {nama}!', 'customer' => '']])->assertSessionHasNoErrors();
        $all = \App\Support\WaTemplates::all();
        $this->assertSame('Halo {nama} dari {brand}: {link}', $all['gallery']);
        $this->assertSame('Kangen {nama}!', $all['crm_inactive']);
        $this->assertSame($defaults['customer'], $all['customer']); // kosong = bawaan
        $this->assertSame(['default' => 'POPSNAP', 'map' => ['papyrus' => 'Papyrus Studio']], \App\Support\WaTemplates::brands());
        $this->assertSame('Kangen Budi!', \App\Support\WaTemplates::fill($all['crm_inactive'], ['nama' => 'Budi']));
        $this->assertSame('Sisa {x} Rp 5', \App\Support\WaTemplates::fill('Sisa {x} {sisa}', ['sisa' => 'Rp 5'])); // variabel tak dikenal dibiarkan
    }

    public function test_command_runs_and_dry_run_changes_nothing(): void
    {
        $store = $this->store();
        $this->schedule($store);
        $shift = $this->openShiftAt($this->user(), $store, '10:00');
        Carbon::setTestNow($this->at('21:30'));
        $this->artisan('cashier-shifts:run-schedule --dry-run')->assertSuccessful();
        $this->assertTrue($shift->fresh()->isOpen());
        $this->artisan('cashier-shifts:run-schedule')->assertSuccessful();
        $this->assertFalse($shift->fresh()->isOpen());
    }
}
