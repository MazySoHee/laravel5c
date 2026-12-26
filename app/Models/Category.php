<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Category extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'name', 'type', 'icon', 'monthly_budget'];

    protected $casts = ['monthly_budget' => 'decimal:2'];

    /** Mulai "hampir habis" saat pemakaian mencapai persentase ini */
    public const BUDGET_WARN_PCT = 80;

    // Kategori awal yang dibuat untuk setiap user baru
    public const DEFAULTS = [
        ['name' => 'Gaji', 'type' => 'income', 'icon' => 'banknote'],
        ['name' => 'Freelance', 'type' => 'income', 'icon' => 'laptop'],
        ['name' => 'Makan & Minum', 'type' => 'expense', 'icon' => 'utensils'],
        ['name' => 'Transportasi', 'type' => 'expense', 'icon' => 'car'],
    ];

    // Pilihan ikon (SVG di komponen x-icon) => label untuk pembaca layar
    public const ICONS = [
        'banknote' => 'Uang', 'laptop' => 'Laptop', 'gift' => 'Hadiah', 'trending-up' => 'Investasi',
        'utensils' => 'Makan', 'car' => 'Kendaraan', 'shopping-cart' => 'Belanja', 'home' => 'Rumah',
        'lightbulb' => 'Listrik', 'smartphone' => 'Pulsa', 'graduation-cap' => 'Pendidikan', 'pill' => 'Kesehatan',
        'gamepad' => 'Hiburan', 'plane' => 'Liburan', 'shirt' => 'Pakaian', 'heart' => 'Donasi', 'equal' => 'Penyesuaian',
        'arrow-left-right' => 'Transfer',
    ];

    /** Ikon kategori yang dianggap kebutuhan pokok untuk aturan 50/30/20; ikon lain dianggap keinginan */
    public const NEEDS_ICONS = ['utensils', 'car', 'home', 'lightbulb', 'smartphone', 'graduation-cap', 'pill', 'shopping-cart'];

    /**
     * Saran anggaran 50/30/20 dari rata-rata 3 bulan penuh terakhir: 50% pemasukan untuk kebutuhan,
     * 30% keinginan, 20% tabungan. Jatah tiap kelompok dibagi ke kategorinya sebanding dengan pengeluaran rata-ratanya.
     * Null bila belum ada pemasukan.
     */
    public static function plan503020(?Carbon $today = null): ?array
    {
        $today ??= now();
        $start = $today->copy()->startOfMonth()->subMonths(3)->toDateString();
        $end = $today->copy()->startOfMonth()->subDay()->toDateString().' 23:59:59';
        $system = static::whereIn('name', ['Penyesuaian Saldo', 'Transfer Pengguna'])->pluck('id');
        $rows = Transaction::whereBetween('transaction_date', [$start, $end])->whereNotIn('category_id', $system)->get(['type', 'category_id', 'amount', 'transaction_date']);
        $months = max($rows->map(fn ($t) => $t->transaction_date->format('Y-m'))->unique()->count(), 1);
        $income = (float) $rows->where('type', 'income')->sum('amount') / $months;
        if ($income <= 0) {
            return null;
        }

        $spent = $rows->where('type', 'expense')->groupBy('category_id')->map(fn ($g) => (float) $g->sum('amount') / $months);
        $groups = ['needs' => 0.5, 'wants' => 0.3];
        $plan = ['income' => $income, 'savings' => $income * 0.2, 'months' => $months];
        foreach ($groups as $group => $share) {
            $cats = static::where('type', 'expense')->whereNotIn('id', $system)->get()
                ->filter(fn ($c) => in_array($c->icon, self::NEEDS_ICONS, true) === ($group === 'needs'));
            $total = $cats->sum(fn ($c) => $spent[$c->id] ?? 0);
            $plan[$group] = [
                'limit' => $income * $share,
                'spent' => $total,
                // Dibulatkan ke ribuan; kategori tanpa riwayat tidak diberi anggaran
                'categories' => $cats->filter(fn ($c) => ($spent[$c->id] ?? 0) > 0)->map(fn ($c) => [
                    'category' => $c,
                    'budget' => round($income * $share * $spent[$c->id] / $total, -3),
                ])->values(),
            ];
        }

        return $plan;
    }

    /**
     * Status anggaran untuk total pengeluaran tertentu.
     * Mengembalikan null jika kategori tidak punya anggaran.
     */
    public function budgetStatus(float $spent): ?array
    {
        $limit = (float) $this->monthly_budget;
        if ($limit <= 0) {
            return null;
        }

        $pct = $spent / $limit * 100;

        return [
            'spent' => $spent,
            'limit' => $limit,
            'left' => $limit - $spent,
            'pct' => (int) round($pct),
            'state' => $pct > 100 ? 'over' : ($pct >= self::BUDGET_WARN_PCT ? 'warn' : 'ok'),
        ];
    }

    /** Kategori sistem untuk selisih saldo saat saldo akun diubah manual; dibuat saat pertama dibutuhkan */
    public static function adjustment(string $type): self
    {
        return static::firstOrCreate(['name' => 'Penyesuaian Saldo', 'type' => $type], ['icon' => 'equal']);
    }

    /** Kategori sistem untuk kiriman antar pengguna; bisa untuk pengguna lain (penerima) */
    public static function userTransfer(int $userId, string $type): self
    {
        return static::withoutGlobalScope('owner')
            ->firstOrCreate(['user_id' => $userId, 'name' => 'Transfer Pengguna', 'type' => $type], ['icon' => 'arrow-left-right']);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
