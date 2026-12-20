<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Zona waktu aplikasi diganti dari UTC ke Asia/Makassar (WITA, UTC+8, tanpa musim panas).
 * Laravel menyimpan waktu sebagai teks dalam zona waktu aplikasi, jadi waktu lama (teks UTC)
 * digeser +8 jam agar tetap menunjuk momen yang sama. Kolom tanggal (date) dan angka unix
 * (sessions, cache, jobs) tidak terpengaruh dan tidak disentuh.
 */
return new class extends Migration
{
    private const HOURS = 8;

    public function up(): void
    {
        // MariaDB memberi kolom TIMESTAMP NOT NULL pertama "ON UPDATE CURRENT_TIMESTAMP", sehingga waktu blockchain
        // tertimpa jam sekarang setiap baris di-update (termasuk oleh pergeseran di bawah). DATETIME tidak punya perilaku itu.
        Schema::table('wallet_movements', function (Blueprint $table) {
            $table->dateTime('occurred_at')->change();
        });

        $this->shift(self::HOURS);
    }

    // Tipe occurred_at sengaja tidak dikembalikan ke TIMESTAMP agar bug di atas tidak muncul lagi
    public function down(): void
    {
        $this->shift(-self::HOURS);
    }

    private function shift(int $hours): void
    {
        $driver = DB::getDriverName();
        // MySQL: hanya database aplikasi ini, bukan database lain di server yang sama
        $tables = Schema::getTables($driver === 'sqlite' ? null : DB::getDatabaseName());

        foreach ($tables as $table) {
            foreach (Schema::getColumns($table['name']) as $column) {
                if (! in_array($column['type_name'], ['timestamp', 'datetime'])) {
                    continue;
                }
                $col = DB::getQueryGrammar()->wrap($column['name']);
                $expr = $driver === 'sqlite' ? "datetime({$col}, '{$hours} hours')" : "DATE_ADD({$col}, INTERVAL {$hours} HOUR)";
                DB::table($table['name'])->whereNotNull($column['name'])->update([$column['name'] => DB::raw($expr)]);
            }
        }
    }
};
