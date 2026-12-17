<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Hanya alamat publik: Sakuria membaca saldo, tidak pernah menyimpan kunci
        Schema::create('wallet_addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('network', 20)->default('solana');
            $table->string('address', 64);
            $table->string('label', 50)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'network', 'address']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_addresses');
    }
};
