<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Akun demo lengkap dengan data contoh: login dengan 081234567890 / PIN 123456
        $this->call(DemoDataSeeder::class);
    }
}
