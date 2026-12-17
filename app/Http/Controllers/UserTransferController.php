<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\CryptoHolding;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kirim Rupiah atau crypto ke pengguna Sakuria lain, langsung masuk setelah dikonfirmasi dengan PIN. */
class UserTransferController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user()->id;
        $transfers = UserTransfer::with(['sender', 'recipient'])
            ->where(fn ($q) => $q->where('sender_id', $me)->orWhere('recipient_id', $me))
            ->orderByDesc('id')
            ->paginate(15);

        return view('user-transfers.index', compact('transfers', 'me'));
    }

    public function create()
    {
        return view('user-transfers.create', [
            'accounts' => Account::orderBy('name')->get(),
            'holdings' => CryptoHolding::orderBy('id')->get(),
        ]);
    }

    /** Nama penerima (disamarkan) untuk dicek pengirim sebelum mengirim */
    public function lookup(Request $request)
    {
        $recipient = User::where('phone', trim((string) $request->query('phone')))->first();

        if (! $recipient) {
            return response()->json(['message' => 'Nomor HP belum terdaftar di Sakuria.'], 404);
        }
        if ($recipient->id === $request->user()->id) {
            return response()->json(['message' => 'Ini nomor HP kamu sendiri.'], 422);
        }

        return response()->json(['name' => UserTransfer::maskName($recipient->name)]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $crypto = $request->input('kind') === 'crypto';

        $data = $request->validate([
            'kind'              => ['required', Rule::in(['rupiah', 'crypto'])],
            'phone'             => ['required', 'string', 'regex:/^08[0-9]{8,11}$/'],
            'from_account_id'   => ['exclude_unless:kind,rupiah', 'required', 'integer', Rule::exists('accounts', 'id')->where('user_id', $user->id)],
            'crypto_holding_id' => ['exclude_unless:kind,crypto', 'required', 'integer', Rule::exists('crypto_holdings', 'id')->where('user_id', $user->id)],
            'amount'            => ['required', 'numeric', 'gt:0', 'max:999999999999999', $crypto ? 'decimal:0,10' : 'decimal:0,2'],
            'note'              => ['nullable', 'string', 'max:100'],
            'pin'               => ['required', 'string'],
        ], [
            'phone.required'             => 'Nomor HP penerima wajib diisi.',
            'phone.regex'                => 'Nomor HP harus diawali 08 dan berisi 10–13 angka.',
            'from_account_id.required'   => 'Pilih akun sumber.',
            'crypto_holding_id.required' => 'Pilih aset crypto yang dikirim.',
            'amount.gt'                  => 'Jumlah harus lebih dari 0.',
            'amount.decimal'             => $crypto ? 'Maksimal 10 angka di belakang koma.' : 'Maksimal 2 angka di belakang koma.',
            'pin.required'               => 'Masukkan PIN untuk konfirmasi.',
        ]);

        if (! Hash::check($data['pin'], $user->password)) {
            throw ValidationException::withMessages(['pin' => 'PIN salah.']);
        }

        $recipient = User::where('phone', $data['phone'])->first();
        if (! $recipient || $recipient->id === $user->id) {
            throw ValidationException::withMessages(['phone' => $recipient ? 'Tidak bisa mengirim ke diri sendiri.' : 'Nomor HP belum terdaftar di Sakuria.']);
        }

        $amount = (string) $data['amount'];
        $to = UserTransfer::maskName($recipient->name);

        DB::transaction(function () use ($data, $user, $recipient, $amount, $crypto) {
            $coin = $crypto ? $this->sendCrypto($data['crypto_holding_id'], $amount, $user, $recipient) : null;
            if (! $crypto) {
                $this->sendRupiah($data['from_account_id'], $amount, $data['note'] ?? null, $user, $recipient);
            }

            UserTransfer::create([
                'sender_id'    => $user->id,
                'recipient_id' => $recipient->id,
                'coin'         => $coin,
                'amount'       => $amount,
                'note'         => $data['note'] ?? null,
            ]);
        });

        return redirect()->route('user-transfers.index')->with('success', "Terkirim ke {$to}.");
    }

    private function sendRupiah(int $fromId, string $amount, ?string $note, User $user, User $recipient): void
    {
        // Uang masuk ke akun pertama (tertua) milik penerima
        $toId = Account::withoutGlobalScope('owner')->where('user_id', $recipient->id)->orderBy('id')->value('id');
        if (! $toId) {
            throw ValidationException::withMessages(['phone' => 'Penerima belum punya akun untuk menerima uang.']);
        }

        // Kunci kedua akun dengan urutan id yang sama (mencegah deadlock), seperti TransferController
        $accounts = Account::withoutGlobalScope('owner')->whereIn('id', [$fromId, $toId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $from = $accounts[$fromId];
        if (bccomp((string) $from->balance, $amount, 2) < 0) {
            throw ValidationException::withMessages([
                'amount' => "Saldo {$from->name} tidak cukup (sisa Rp " . number_format($from->balance, 0, ',', '.') . ').',
            ]);
        }

        $from->decrement('balance', $amount);
        $accounts[$toId]->increment('balance', $amount);

        // Dicatat sebagai transaksi di kedua pihak agar riwayat & ringkasan bulanan tetap akurat
        $suffix = $note ? " · {$note}" : '';
        foreach ([[$user, $fromId, 'expense', 'Kirim ke ' . UserTransfer::maskName($recipient->name)],
                  [$recipient, $toId, 'income', 'Dari ' . UserTransfer::maskName($user->name)]] as [$owner, $accountId, $type, $label]) {
            Transaction::create([
                'user_id'          => $owner->id,
                'account_id'       => $accountId,
                'category_id'      => Category::userTransfer($owner->id, $type)->id,
                'type'             => $type,
                'amount'           => $amount,
                'transaction_date' => today()->toDateString(),
                'description'      => mb_substr($label . $suffix, 0, 255),
            ]);
        }
    }

    /** @return string id koin yang dikirim */
    private function sendCrypto(int $holdingId, string $amount, User $user, User $recipient): string
    {
        $holding = CryptoHolding::lockForUpdate()->findOrFail($holdingId);
        if (bccomp($amount, (string) $holding->quantity, 10) > 0) {
            throw ValidationException::withMessages(['amount' => "Koin tidak cukup (sisa {$holding->quantity} {$holding->symbol()})."]);
        }

        // Modal ikut berpindah sebanding jumlah koin yang dikirim
        $cost = $holding->cost_basis === null ? null : bcdiv(bcmul((string) $holding->cost_basis, $amount, 10), (string) $holding->quantity, 2);
        $left = bcsub((string) $holding->quantity, $amount, 10);

        bccomp($left, '0', 10) === 0
            ? $holding->delete()
            : $holding->update(['quantity' => $left, 'cost_basis' => $cost === null ? null : bcsub((string) $holding->cost_basis, $cost, 2)]);

        // Baris baru untuk penerima: catatan modal miliknya sendiri tidak ikut tercampur
        CryptoHolding::create([
            'user_id'    => $recipient->id,
            'coin'       => $holding->coin,
            'quantity'   => $amount,
            'cost_basis' => $cost,
            'note'       => mb_substr('Dari ' . UserTransfer::maskName($user->name), 0, 100),
        ]);

        return $holding->coin;
    }
}
