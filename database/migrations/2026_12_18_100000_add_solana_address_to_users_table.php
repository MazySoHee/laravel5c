<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wallet Solana yang boleh dipakai untuk masuk (satu wallet = satu akun)
        Schema::table('users', function (Blueprint $table) {
            $table->string('solana_address', 64)->nullable()->unique()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['solana_address']);
            $table->dropColumn('solana_address');
        });
    }
};
