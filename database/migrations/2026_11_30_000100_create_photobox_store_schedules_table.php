<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal buka / tutup shift otomatis per toko + pilihan isi laporan email.
 *
 * - Tidak ada baris untuk sebuah toko = tidak ada otomatisasi (perilaku lama).
 * - auto_open_enabled / auto_close_enabled: tombol on/off terpisah.
 * - open_cashier_id + opening_cash: shift otomatis dibuka atas nama akun ini dengan modal awal tetap ini.
 * - days: 7 hari (0 = Minggu ... 6 = Sabtu), tiap hari { open, from, to } (jam "HH:MM", zona waktu aplikasi).
 * - report_source: isi laporan email shift toko ini: all (kasir manual + photobox) | manual (kasir saja) | photobox (booth saja).
 * - auto_email_enabled: kirim laporan email otomatis setelah shift ditutup otomatis oleh jadwal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('photobox_store_schedules')) {
            return;
        }

        Schema::create('photobox_store_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained('photobox_stores')->cascadeOnDelete();
            $table->boolean('auto_open_enabled')->default(false);
            $table->boolean('auto_close_enabled')->default(false);
            $table->foreignId('open_cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('opening_cash')->default(0);
            $table->json('days')->nullable();
            $table->string('report_source', 10)->default('all');
            $table->boolean('auto_email_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photobox_store_schedules');
    }
};
