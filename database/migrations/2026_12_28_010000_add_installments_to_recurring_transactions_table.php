<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cicilan = transaksi berulang dengan jumlah kali bayar; kosong berarti berulang tanpa batas
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_transactions', function (Blueprint $table) {
            $table->unsignedSmallInteger('installments')->nullable()->after('day_of_month');
            $table->unsignedSmallInteger('remaining')->nullable()->after('installments');
        });
    }

    public function down(): void
    {
        Schema::table('recurring_transactions', function (Blueprint $table) {
            $table->dropColumn(['installments', 'remaining']);
        });
    }
};
