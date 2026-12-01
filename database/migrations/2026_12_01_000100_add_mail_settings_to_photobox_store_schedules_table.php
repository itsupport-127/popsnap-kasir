<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penerima & pengirim email laporan tutup kasir per toko.
 * Kosong = pakai bawaan server (CASHIER_SHIFT_REPORT_RECIPIENTS dan MAIL_FROM_*).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('photobox_store_schedules')) {
            return;
        }

        Schema::table('photobox_store_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('photobox_store_schedules', 'report_recipients')) {
                $table->text('report_recipients')->nullable();
            }
            if (! Schema::hasColumn('photobox_store_schedules', 'mail_from_address')) {
                $table->string('mail_from_address', 190)->nullable();
            }
            if (! Schema::hasColumn('photobox_store_schedules', 'mail_from_name')) {
                $table->string('mail_from_name', 80)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('photobox_store_schedules')) {
            return;
        }

        Schema::table('photobox_store_schedules', function (Blueprint $table) {
            $table->dropColumn(['report_recipients', 'mail_from_address', 'mail_from_name']);
        });
    }
};
