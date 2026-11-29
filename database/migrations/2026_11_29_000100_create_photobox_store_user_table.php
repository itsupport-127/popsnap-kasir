<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Toko photobox yang boleh dipegang sebuah akun (kasir).
 *
 * - Tidak ada baris untuk sebuah akun = tidak dibatasi (perilaku lama; akun yang sudah ada tetap bisa memilih semua toko
 *   sampai admin mengisinya di menu Pengguna).
 * - Ada baris = akun hanya bisa membuka shift, memilih toko/studio, dan memfilter untuk toko-toko itu.
 * - Admin / super admin selalu melihat semua toko, apa pun isi tabel ini.
 * - store_id sengaja TANPA foreign key: kalau sebuah toko dihapus, akun yang tadinya dibatasi tidak boleh diam-diam
 *   berubah jadi "semua toko". Baris yatim tetap menandai akun ini terbatas (admin tinggal menggantinya).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('photobox_store_user')) {
            return;
        }

        Schema::create('photobox_store_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('store_id');
            $table->timestamps();

            $table->unique(['user_id', 'store_id'], 'psu_user_store_unique');
            $table->index('store_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photobox_store_user');
    }
};
