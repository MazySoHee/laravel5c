<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Category;
use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\SavingsGoal;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh 3 bulan terakhir untuk akun demo (081234567890 / PIN 123456), agar laporan,
 * anggaran, dan utang-piutang terlihat saat presentasi. Tanggal relatif ke hari ini, jadi
 * jalankan ulang sebelum demo: php artisan db:seed --class=DemoDataSeeder
 * Hanya data akun demo yang dihapus dan diisi ulang; pengguna lain tidak tersentuh.
 */
class DemoDataSeeder extends Seeder
{
    public const PHONE = '081234567890';

    public function run(): void
    {
        mt_srand(2026); // angka acak sama setiap kali, hasil demo bisa diulang

        $user = User::where('phone', self::PHONE)->first()
            ?? User::factory()->create(['name' => 'Pengguna Demo', 'phone' => self::PHONE]);

        DB::transaction(function () use ($user) {
            $this->wipe($user->id);
            $this->fill($user->id);
        });
    }

    private function wipe(int $userId): void
    {
        // Urutan penting: kategori dilindungi restrictOnDelete oleh transaksi, berulang, dan langganan
        foreach ([Transaction::class, RecurringTransaction::class, Subscription::class, Transfer::class, Account::class, Category::class, Debt::class, SavingsGoal::class] as $model) {
            $model::withoutGlobalScopes()->where('user_id', $userId)->delete();
        }
    }

    private function fill(int $userId): void
    {
        $cat = collect(Category::DEFAULTS)->concat([
            ['name' => 'Belanja', 'type' => 'expense', 'icon' => 'shopping-cart'],
            ['name' => 'Listrik & Pulsa', 'type' => 'expense', 'icon' => 'lightbulb'],
            ['name' => 'Hiburan', 'type' => 'expense', 'icon' => 'gamepad'],
        ])->mapWithKeys(fn ($c) => [$c['name'] => Category::create($c + [
            'user_id' => $userId,
            'monthly_budget' => ['Makan & Minum' => 1_200_000, 'Transportasi' => 400_000, 'Hiburan' => 250_000][$c['name']] ?? null,
        ])]);

        $start = ['Dompet' => 300_000, 'BCA' => 2_500_000, 'GoPay' => 100_000];
        $acc = collect([['Dompet', 'cash'], ['BCA', 'bank'], ['GoPay', 'e-wallet']])->mapWithKeys(fn ($a) => [$a[0] => Account::create([
            'user_id' => $userId, 'name' => $a[0], 'type' => $a[1], 'balance' => 0, 'color' => Account::DEFAULT_COLORS[$a[1]],
        ])]);

        $rows = [];
        $transfers = [];
        $add = function (Carbon $date, string $category, string $account, int $amount, ?string $note = null) use (&$rows, $cat, $acc, $userId) {
            if ($date->isAfter(today())) {
                return;
            }
            $rows[] = [
                'user_id' => $userId, 'account_id' => $acc[$account]->id, 'category_id' => $cat[$category]->id,
                'type' => $cat[$category]->type, 'amount' => $amount, 'transaction_date' => $date->toDateString(),
                'description' => $note, 'created_at' => now(), 'updated_at' => now(),
            ];
        };

        foreach ([2, 1, 0] as $ago) {
            $month = today()->startOfMonth()->subMonthsNoOverflow($ago);
            $add($month->copy(), 'Gaji', 'BCA', 4_500_000, 'Gaji bulanan');
            // Isi ulang uang tunai dan GoPay dari BCA, agar saldonya tidak minus
            foreach ([['Dompet', 400_000, 'Tarik tunai'], ['GoPay', 750_000, 'Top up GoPay']] as [$to, $amount, $note]) {
                if ($month->copy()->addDay()->isAfter(today())) {
                    continue;
                }
                $transfers[] = [
                    'user_id' => $userId, 'from_account_id' => $acc['BCA']->id, 'to_account_id' => $acc[$to]->id, 'amount' => $amount,
                    'transfer_date' => $month->copy()->addDay()->toDateString(), 'description' => $note, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            $add($month->copy()->addDays(13), 'Freelance', 'BCA', [750_000, 1_200_000, 900_000][$ago], 'Desain poster');
            $add($month->copy()->addDays(4), 'Listrik & Pulsa', 'BCA', 350_000, 'Token listrik');
            $add($month->copy()->addDays(6), 'Listrik & Pulsa', 'GoPay', 100_000, 'Paket data');

            for ($day = 1; $day <= $month->daysInMonth; $day += 2) {
                $add($month->copy()->day($day), 'Makan & Minum', $day % 3 ? 'Dompet' : 'GoPay', mt_rand(15, 45) * 1000, ['Makan siang', 'Kopi', 'Makan malam', null][mt_rand(0, 3)]);
            }
            for ($day = 2; $day <= $month->daysInMonth; $day += 7) {
                $add($month->copy()->day($day), 'Transportasi', 'GoPay', mt_rand(20, 60) * 1000, 'Ojek online');
            }
            $add($month->copy()->addDays(9), 'Belanja', 'BCA', mt_rand(25, 60) * 10_000, 'Belanja bulanan');
            // Bulan ini hiburan sengaja melewati anggaran, agar peringatan "terlampaui" terlihat
            foreach ($ago === 0 ? [3, 8, 12] : [10] as $day) {
                $add($month->copy()->addDays($day - 1), 'Hiburan', 'GoPay', $ago === 0 ? 110_000 : 150_000, 'Nonton bioskop');
            }
        }
        Transaction::insert($rows);
        Transfer::insert($transfers);

        foreach ($acc as $name => $account) {
            $delta = collect($rows)->where('account_id', $account->id)->sum(fn ($r) => Transaction::delta($r['type'], $r['amount']))
                + collect($transfers)->where('to_account_id', $account->id)->sum('amount')
                - collect($transfers)->where('from_account_id', $account->id)->sum('amount');
            $account->update(['balance' => $start[$name] + $delta]);
        }

        RecurringTransaction::create([
            'user_id' => $userId, 'account_id' => $acc['BCA']->id, 'category_id' => $cat['Gaji']->id, 'type' => 'income',
            'amount' => 4_500_000, 'description' => 'Gaji bulanan', 'day_of_month' => 1, 'next_run_on' => today()->startOfMonth()->addMonthNoOverflow(),
        ]);
        $billing = today()->addDays(3); // muncul di "tagihan minggu ini" di Beranda
        Subscription::create([
            'user_id' => $userId, 'account_id' => $acc['GoPay']->id, 'category_id' => $cat['Hiburan']->id, 'name' => 'Spotify',
            'amount' => 54_990, 'cycle' => 'monthly', 'billing_day' => min($billing->day, 28), 'next_billing_on' => $billing,
        ]);
        SavingsGoal::create([
            'user_id' => $userId, 'name' => 'Laptop baru', 'target_amount' => 8_000_000, 'saved_amount' => 2_750_000, 'target_date' => today()->addMonths(6),
        ]);
        Debt::create(['user_id' => $userId, 'type' => 'receivable', 'person' => 'Budi', 'amount' => 150_000, 'due_date' => today()->subDays(5), 'note' => 'Patungan makan']);
        Debt::create(['user_id' => $userId, 'type' => 'payable', 'person' => 'Sari', 'amount' => 300_000, 'due_date' => today()->addDays(10), 'note' => 'Pinjam untuk servis motor']);
    }
}
