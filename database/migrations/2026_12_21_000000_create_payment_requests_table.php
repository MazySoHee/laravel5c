<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Permintaan bayar Solana Pay: QR berisi alamat wallet, jumlah, dan "reference" unik untuk mendeteksi pembayarannya
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('recipient', 64);  // wallet penerima saat dibuat (tetap walau wallet dilepas)
            $table->string('coin', 50);
            $table->decimal('amount', 28, 10);
            $table->string('note', 100)->nullable();
            $table->string('network', 20);
            $table->string('reference', 64)->unique();
            $table->string('tx_signature', 100)->nullable()->unique();
            $table->string('payer', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
