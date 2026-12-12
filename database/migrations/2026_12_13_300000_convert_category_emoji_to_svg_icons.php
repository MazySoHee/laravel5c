<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MAP = [
        '💰' => 'banknote', '💻' => 'laptop', '🎁' => 'gift', '📈' => 'trending-up', '🍔' => 'utensils',
        '🚗' => 'car', '🛒' => 'shopping-cart', '🏠' => 'home', '💡' => 'lightbulb', '📱' => 'smartphone',
        '🎓' => 'graduation-cap', '💊' => 'pill', '🎮' => 'gamepad', '✈️' => 'plane', '👕' => 'shirt', '❤️' => 'heart',
    ];

    public function up(): void
    {
        // Dicocokkan di PHP, bukan di SQL: collation MySQL utf8mb4_unicode_ci menganggap semua emoji sama,
        // sehingga where('icon', '💰') ikut mengenai 🍔, 🚗, dst.
        DB::table('categories')->whereNotNull('icon')->get(['id', 'icon'])->each(function ($row) {
            $icon = self::MAP[$row->icon] ?? (array_key_exists($row->icon, \App\Models\Category::ICONS) ? $row->icon : null);
            DB::table('categories')->where('id', $row->id)->update(['icon' => $icon]);
        });
    }

    public function down(): void
    {
        $back = array_flip(self::MAP);
        DB::table('categories')->whereNotNull('icon')->get(['id', 'icon'])->each(function ($row) use ($back) {
            DB::table('categories')->where('id', $row->id)->update(['icon' => $back[$row->icon] ?? null]);
        });
    }
};
