<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kiriman SOL sungguhan: dicatat hanya setelah terverifikasi di blockchain
        Schema::table('user_transfers', function (Blueprint $table) {
            $table->string('network', 20)->nullable()->after('note');      // null = catatan; devnet/mainnet = on-chain
            $table->string('to_address', 64)->nullable()->after('network'); // alamat penerima on-chain
            $table->string('tx_signature', 100)->nullable()->unique()->after('to_address'); // satu transaksi = satu catatan
        });

        // Penerima harus setuju alamat wallet-nya dipakai (dan terlihat) oleh pengirim lewat nomor HP
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('solana_receive')->default(false)->after('solana_address');
        });
    }

    public function down(): void
    {
        Schema::table('user_transfers', function (Blueprint $table) {
            $table->dropUnique(['tx_signature']);
            $table->dropColumn(['network', 'to_address', 'tx_signature']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('solana_receive');
        });
    }
};
