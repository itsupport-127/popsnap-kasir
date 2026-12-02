<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Opsi isi laporan tutup shift per toko: sertakan transaksi voucher/gratis (Rp 0) dan transaksi uji (TEST). Bawaan: mati. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('photobox_store_schedules')) {
            return;
        }
        Schema::table('photobox_store_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('photobox_store_schedules', 'report_include_voucher')) {
                $table->boolean('report_include_voucher')->default(false);
            }
            if (! Schema::hasColumn('photobox_store_schedules', 'report_include_test')) {
                $table->boolean('report_include_test')->default(false);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('photobox_store_schedules')) {
            return;
        }
        Schema::table('photobox_store_schedules', function (Blueprint $table) {
            $table->dropColumn(['report_include_voucher', 'report_include_test']);
        });
    }
};
