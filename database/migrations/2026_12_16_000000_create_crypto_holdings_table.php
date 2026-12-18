<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crypto_holdings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('coin', 50); // id CoinGecko, dari daftar CryptoHolding::COINS
            $table->decimal('quantity', 28, 10);
            $table->decimal('cost_basis', 15, 2)->nullable(); // total modal dalam Rupiah, untuk hitung untung/rugi
            $table->string('note', 100)->nullable(); // mis. nama exchange: Indodax, Tokocrypto
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crypto_holdings');
    }
};
