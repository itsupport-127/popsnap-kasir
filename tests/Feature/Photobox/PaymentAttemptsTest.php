<?php

namespace Tests\Feature\Photobox;

use App\Models\PhotoboxStudio;
use App\Models\PhotoboxTransaction;
use App\Services\PhotoboxAttempts;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Percobaan bayar QRIS yang tidak jadi dilipat ke baris terakhirnya; yang lunas tidak pernah dilipat. */
class PaymentAttemptsTest extends TestCase
{
    private function boot_(): PhotoboxStudio
    {
        Schema::create('cashier_shifts', fn ($t) => $t->id());
        foreach (['2026_10_22_000100_create_photobox_tables', '2026_10_26_000100_add_soft_delete_and_edit_to_photobox_transactions', '2026_10_27_000100_add_gallery_url_to_photobox_transactions', '2026_11_03_000100_add_sync_report_to_photobox_studios', '2026_11_09_000200_add_is_test_to_photobox_transactions_table', '2026_11_26_000100_create_photobox_stores_table'] as $m) {
            $this->artisan('migrate', ['--path' => "database/migrations/$m.php", '--force' => true]);
        }
        $s = new PhotoboxStudio(['name' => 'A', 'is_active' => true, 'token_hash' => bin2hex(random_bytes(32))]);
        $s->save();

        return $s;
    }

    private function tx(PhotoboxStudio $s, int $n, string $time, string $status, int $amount = 35000, string $mode = 'photo'): PhotoboxTransaction
    {
        $t = new PhotoboxTransaction(['order_no' => "PB-A-261201-000$n", 'studio_id' => $s->id, 'mode' => $mode, 'method' => 'qris', 'amount' => $amount, 'status' => $status, 'is_test' => false, 'booth_created_at' => "2026-12-01 $time:00", 'paid_at' => $status === 'paid' ? "2026-12-01 $time:30" : null]);
        $t->save();

        return $t;
    }

    public function test_failed_attempts_fold_into_the_paid_one_and_paid_rows_are_never_folded(): void
    {
        $s = $this->boot_();
        $a1 = $this->tx($s, 6, '16:22', 'pending');
        $a2 = $this->tx($s, 7, '16:23', 'expired');
        $a3 = $this->tx($s, 8, '16:24', 'pending');
        $a4 = $this->tx($s, 9, '16:25', 'paid');
        $other = $this->tx($s, 10, '16:26', 'paid');           // tamu lain, juga lunas: berdiri sendiri
        $lone = $this->tx($s, 11, '16:50', 'expired');          // jauh dari yang lain: berdiri sendiri
        $diffAmount = $this->tx($s, 12, '16:24', 'pending', 50000); // jumlah beda: bukan percobaan yang sama
        $addPrint = $this->tx($s, 13, '16:24', 'pending', 35000, 'addprint');

        $heads = PhotoboxAttempts::onlyHeads(PhotoboxTransaction::query())->pluck('order_no')->all();
        $this->assertEqualsCanonicalizing(['PB-A-261201-0009', 'PB-A-261201-00010', 'PB-A-261201-00011', 'PB-A-261201-00012', 'PB-A-261201-00013'], $heads);

        $kids = PhotoboxAttempts::childrenFor(collect([$a4, $other, $lone])->map(fn ($t) => ['id' => $t->id, 'studio_id' => $t->studio_id, 'amount' => $t->amount, 'mode' => $t->mode, 'is_test' => false, 'at' => $t->booth_created_at->toIso8601String()]));
        $this->assertSame([$a1->id, $a2->id, $a3->id], array_column($kids[$a4->id], 'id'), 'urut dari yang paling awal');
        $this->assertSame(['pending', 'expired', 'pending'], array_column($kids[$a4->id], 'status'), 'status asli dari booth tidak diubah');
        $this->assertArrayNotHasKey($other->id, $kids, 'yang lunas lain tidak mengambil percobaan tamu sebelumnya');
        $this->assertArrayNotHasKey($lone->id, $kids);
    }

    public function test_unpaid_chain_shows_only_its_last_attempt(): void
    {
        $s = $this->boot_();
        $this->tx($s, 1, '10:00', 'expired');
        $this->tx($s, 2, '10:04', 'expired');
        $last = $this->tx($s, 3, '10:08', 'pending');
        $heads = PhotoboxAttempts::onlyHeads(PhotoboxTransaction::query())->get();
        $this->assertCount(1, $heads);
        $this->assertSame($last->id, $heads->first()->id);
        $kids = PhotoboxAttempts::childrenFor([['id' => $last->id, 'studio_id' => $s->id, 'amount' => 35000, 'mode' => 'photo', 'is_test' => false, 'at' => $last->booth_created_at->toIso8601String()]]);
        $this->assertCount(2, $kids[$last->id]);
    }
}
