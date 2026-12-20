<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keluar/masuk koin di wallet yang dipantau, dibaca dari blockchain (selisih saldo per transaksi)
        Schema::create('wallet_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_address_id')->constrained()->cascadeOnDelete();
            $table->string('signature', 100);
            $table->string('coin', 50);
            $table->decimal('amount', 28, 10); // positif = masuk, negatif = keluar (termasuk biaya jaringan)
            $table->boolean('failed')->default(false); // transaksi gagal: hanya biaya yang terpotong
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['wallet_address_id', 'signature', 'coin']);
            $table->index(['user_id', 'occurred_at']);
        });

        // Tanda tangan terbaru yang sudah diproses: sinkronisasi berikutnya hanya mengambil yang lebih baru
        Schema::table('wallet_addresses', function (Blueprint $table) {
            $table->string('last_signature', 100)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_movements');
        Schema::table('wallet_addresses', function (Blueprint $table) {
            $table->dropColumn('last_signature');
        });
    }
};
