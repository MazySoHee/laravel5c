<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserTransfer;
use App\Support\Solana;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Kirim SOL sungguhan dari wallet pengguna (non-custodial).
 * Server menyusun transaksi belum bertanda tangan -> wallet menandatangani & mengirim ->
 * server memverifikasi di blockchain, baru dicatat. Sakuria tidak pernah memegang kunci atau dana.
 */
class SolanaSendController extends Controller
{
    public function create(Request $request)
    {
        $sender = $request->user()->solana_address;

        return view('user-transfers.solana', [
            'sender'  => $sender,
            'cluster' => config('services.solana.send_cluster'),
            'balance' => $sender ? $this->balance($sender) : null,
        ]);
    }

    /** Saldo SOL wallet di jaringan kirim (string SOL), di-cache 30 detik; null bila RPC gagal (tidak di-cache) */
    private function balance(string $address): ?string
    {
        $key = $this->balanceKey($address);
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        try {
            $lamports = (string) Solana::rpc(config('services.solana.send_rpc_url'), 'getBalance', [$address, ['commitment' => 'confirmed']])['value'];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        $sol = bcdiv($lamports, Solana::LAMPORTS_PER_SOL, 9);
        Cache::put($key, $sol, 30);

        return $sol;
    }

    private function balanceKey(string $address): string
    {
        return 'sol-send-balance:' . config('services.solana.send_cluster') . ':' . $address;
    }

    /** Langkah 1: validasi, cek saldo, susun transaksi. Rincian disimpan di sesi untuk diverifikasi nanti. */
    public function prepare(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'mode'    => ['required', 'in:user,address'],
            'phone'   => ['exclude_unless:mode,user', 'required', 'regex:/^08[0-9]{8,11}$/'],
            'address' => ['exclude_unless:mode,address', 'required', 'string', 'max:64'],
            'amount'  => ['required', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,9'],
            'note'    => ['nullable', 'string', 'max:100'],
        ], [
            'phone.required'   => 'Nomor HP penerima wajib diisi.',
            'phone.regex'      => 'Nomor HP harus diawali 08 dan berisi 10–13 angka.',
            'address.required' => 'Tempel alamat Solana penerima.',
            'amount.gt'        => 'Jumlah harus lebih dari 0.',
            'amount.decimal'   => 'Maksimal 9 angka di belakang koma.',
        ]);

        $from = $user->solana_address;
        if (! $from) {
            throw ValidationException::withMessages(['wallet' => 'Tautkan wallet-mu dulu di menu Saya.']);
        }

        [$to, $recipient] = $this->recipient($data, $user);
        if ($to === $from) {
            throw ValidationException::withMessages([$data['mode'] === 'user' ? 'phone' : 'address' => 'Tidak bisa mengirim ke wallet sendiri.']);
        }

        $url = config('services.solana.send_rpc_url');
        $lamports = Solana::toLamports((string) $data['amount']);
        try {
            $balance = (string) Solana::rpc($url, 'getBalance', [$from, ['commitment' => 'confirmed']])['value'];
            $toBalance = (string) Solana::rpc($url, 'getBalance', [$to, ['commitment' => 'confirmed']])['value'];
            $rentMin = (string) Solana::rpc($url, 'getMinimumBalanceForRentExemption', [0]);
            $latest = Solana::rpc($url, 'getLatestBlockhash', [['commitment' => 'confirmed']])['value'];
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['wallet' => 'Jaringan Solana sedang tidak bisa dihubungi. Coba lagi sebentar lagi.']);
        }

        $sol = fn (string $l) => rtrim(rtrim(number_format((float) bcdiv($l, Solana::LAMPORTS_PER_SOL, 9), 9, ',', '.'), '0'), ',');
        if (bccomp(bcadd($lamports, (string) Solana::BASE_FEE_LAMPORTS), $balance) > 0) {
            throw ValidationException::withMessages(['amount' => "Saldo wallet-mu tidak cukup: {$sol($balance)} SOL (perlu jumlah + biaya ±0,000005 SOL)."]);
        }
        // Alamat yang belum pernah menerima SOL harus diisi minimal sebesar batas rent-exempt, kalau tidak transaksi gagal
        if ($toBalance === '0' && bccomp($lamports, $rentMin) < 0) {
            throw ValidationException::withMessages(['amount' => "Alamat penerima masih kosong: kirim minimal {$sol($rentMin)} SOL."]);
        }

        $tx = Solana::transferTransaction($from, $to, $lamports, $latest['blockhash']);
        $request->session()->put('sol_send', [
            'from'         => $from,
            'to'           => $to,
            'lamports'     => $lamports,
            'amount'       => bcdiv($lamports, Solana::LAMPORTS_PER_SOL, 9),
            'note'         => $data['note'] ?? null,
            'recipient_id' => $recipient?->id,
            'last_valid'   => (int) $latest['lastValidBlockHeight'],
        ]);

        return response()->json([
            'transaction' => base64_encode($tx),
            'chain'       => 'solana:' . config('services.solana.send_cluster'),
            'from'        => $from,
        ]);
    }

    /** Langkah 2: cek transaksi di blockchain. 202 = belum terkonfirmasi, browser mencoba lagi. */
    public function confirm(Request $request)
    {
        $request->validate(['signature' => ['required', 'string', 'max:200']]);
        $pending = $request->session()->get('sol_send');
        $sigBytes = base64_decode($request->input('signature'), true);
        if (! $pending || $sigBytes === false || strlen($sigBytes) !== 64) {
            throw ValidationException::withMessages(['wallet' => 'Tidak ada kiriman yang sedang diproses.']);
        }
        $signature = Solana::base58Encode($sigBytes);
        $url = config('services.solana.send_rpc_url');
        $fail = function (string $message) use ($request) {
            $request->session()->forget('sol_send');
            throw ValidationException::withMessages(['wallet' => $message]);
        };

        try {
            $tx = Solana::getTransaction($url, $signature);
            if ($tx === null) {
                // Belum terlihat: tunggu, kecuali blockhash sudah kedaluwarsa (transaksi pasti tidak akan masuk)
                if (Solana::rpc($url, 'getBlockHeight', [['commitment' => 'confirmed']]) > $pending['last_valid']) {
                    $fail('Transaksi kedaluwarsa sebelum masuk ke jaringan. Tidak ada SOL yang terkirim, silakan coba lagi.');
                }

                return response()->json(['pending' => true], 202);
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['pending' => true], 202); // RPC sesaat gagal: coba lagi
        }

        if (($tx['meta']['err'] ?? null) !== null) {
            $fail('Transaksi gagal di jaringan Solana. SOL tidak berpindah (hanya biaya jaringan yang terpakai).');
        }
        if (! $this->containsTransfer($tx, $pending)) {
            $fail('Transaksi di jaringan tidak sesuai dengan kiriman yang disiapkan, jadi tidak dicatat.');
        }

        try {
            UserTransfer::create([
                'sender_id'    => $request->user()->id,
                'recipient_id' => $pending['recipient_id'],
                'coin'         => 'solana',
                'amount'       => $pending['amount'],
                'note'         => $pending['note'],
                'network'      => config('services.solana.send_cluster'),
                'to_address'   => $pending['to'],
                'tx_signature' => $signature,
            ]);
        } catch (UniqueConstraintViolationException) {
            $fail('Transaksi ini sudah tercatat.');
        }

        $request->session()->forget('sol_send');
        Cache::forget($this->balanceKey($pending['from'])); // saldo yang tampil berikutnya sudah terpotong
        session()->flash('success', 'SOL terkirim dan terverifikasi di jaringan Solana.');

        return response()->json(['redirect' => route('user-transfers.index')]);
    }

    /** Penerima memilih apakah wallet tertautnya boleh menerima kiriman lewat nomor HP */
    public function toggleReceive(Request $request)
    {
        $user = $request->user();
        abort_unless($user->solana_address, 422);
        $user->forceFill(['solana_receive' => ! $user->solana_receive])->save();

        return redirect()->route('profile')->with('success', $user->solana_receive
            ? 'Pengguna lain sekarang bisa mengirim SOL ke wallet-mu lewat nomor HP.'
            : 'Kiriman SOL lewat nomor HP dimatikan.');
    }

    /** @return array{0: string, 1: ?User} alamat tujuan & pengguna Sakuria penerimanya (bila ada) */
    private function recipient(array $data, User $user): array
    {
        if ($data['mode'] === 'user') {
            $recipient = User::where('phone', $data['phone'])->first();
            if (! $recipient || $recipient->id === $user->id) {
                throw ValidationException::withMessages(['phone' => $recipient ? 'Tidak bisa mengirim ke diri sendiri.' : 'Nomor HP belum terdaftar di Sakuria.']);
            }
            // Wallet penerima hanya dipakai bila ia sendiri mengizinkannya
            if (! $recipient->solana_address || ! $recipient->solana_receive) {
                throw ValidationException::withMessages(['phone' => 'Penerima belum mengaktifkan terima kiriman SOL. Minta ia menyalakannya di menu Saya, atau kirim ke alamat Solana-nya langsung.']);
            }

            return [$recipient->solana_address, $recipient];
        }

        $to = trim($data['address']);
        if (Solana::publicKey($to) === null) {
            throw ValidationException::withMessages(['address' => 'Alamat Solana tidak valid. Periksa lagi, salah alamat berarti SOL hilang permanen.']);
        }

        return [$to, User::where('solana_address', $to)->whereKeyNot($user->id)->first()];
    }

    /** Transaksi berisi transfer System Program dari pengirim ke penerima dengan jumlah yang persis sama */
    private function containsTransfer(array $tx, array $pending): bool
    {
        $keys = $tx['transaction']['message']['accountKeys'] ?? [];
        $feePayer = $keys[0] ?? [];
        if (($feePayer['pubkey'] ?? null) !== $pending['from'] || ! ($feePayer['signer'] ?? false)) {
            return false;
        }

        foreach ($tx['transaction']['message']['instructions'] ?? [] as $ix) {
            $info = $ix['parsed']['info'] ?? [];
            if (($ix['program'] ?? null) === 'system' && ($ix['parsed']['type'] ?? null) === 'transfer'
                && ($info['source'] ?? null) === $pending['from'] && ($info['destination'] ?? null) === $pending['to']
                && (string) ($info['lamports'] ?? '') === $pending['lamports']) {
                return true;
            }
        }

        return false;
    }
}
