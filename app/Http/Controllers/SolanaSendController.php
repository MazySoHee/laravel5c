<?php

namespace App\Http\Controllers;

use App\Models\CryptoHolding;
use App\Models\User;
use App\Models\UserTransfer;
use App\Support\Solana;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Kirim SOL dan token SPL (USDC/USDT) sungguhan dari wallet pengguna (non-custodial).
 * Server menyusun transaksi belum bertanda tangan -> wallet menandatangani & mengirim ->
 * server memverifikasi di blockchain, baru dicatat. Sakuria tidak pernah memegang kunci atau dana.
 */
class SolanaSendController extends Controller
{
    public function create(Request $request)
    {
        $sender = $request->user()->solana_address;
        $coins = ['solana', ...array_keys($this->tokens())];

        return view('user-transfers.solana', [
            'sender'   => $sender,
            'cluster'  => config('services.solana.send_cluster'),
            'coins'    => array_combine($coins, array_map(fn ($c) => CryptoHolding::COINS[$c][0], $coins)), // id => simbol
            'balances' => $sender ? $this->balances($sender) : null,
        ]);
    }

    /** Token SPL yang bisa dikirim di jaringan kirim: id koin => [mint, desimal] */
    private function tokens(): array
    {
        return Solana::SEND_TOKENS[config('services.solana.send_cluster')] ?? [];
    }

    /** Saldo wallet di jaringan kirim [koin => string], di-cache 30 detik; null bila RPC gagal (tidak di-cache) */
    private function balances(string $address): ?array
    {
        $key = $this->balanceKey($address);
        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $url = config('services.solana.send_rpc_url');
        try {
            $out = ['solana' => bcdiv((string) Solana::rpc($url, 'getBalance', [$address, ['commitment' => 'confirmed']])['value'], Solana::LAMPORTS_PER_SOL, 9)];
            if ($tokens = $this->tokens()) {
                $atas = array_map(fn ($t) => Solana::associatedTokenAddress($address, $t[0]), $tokens);
                $infos = Solana::rpc($url, 'getMultipleAccounts', [array_values($atas), ['encoding' => 'jsonParsed', 'commitment' => 'confirmed']])['value'];
                foreach (array_keys($tokens) as $i => $coin) {
                    $out[$coin] = $infos[$i]['data']['parsed']['info']['tokenAmount']['uiAmountString'] ?? '0';
                }
            }
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        Cache::put($key, $out, 30);

        return $out;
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
            'coin'    => ['sometimes', Rule::in(['solana', ...array_keys($this->tokens())])],
            'mode'    => ['required', 'in:user,address'],
            'phone'   => ['exclude_unless:mode,user', 'required', 'regex:/^08[0-9]{8,11}$/'],
            'address' => ['exclude_unless:mode,address', 'required', 'string', 'max:64'],
            'amount'  => ['required', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,9'],
            'note'    => ['nullable', 'string', 'max:100'],
            'onchain' => ['sometimes', 'boolean'],
        ], [
            'phone.required'   => 'Nomor HP penerima wajib diisi.',
            'phone.regex'      => 'Nomor HP harus diawali 08 dan berisi 10–13 angka.',
            'address.required' => 'Tempel alamat Solana penerima.',
            'amount.gt'        => 'Jumlah harus lebih dari 0.',
            'amount.decimal'   => 'Maksimal 9 angka di belakang koma.',
        ]);

        // Memo Program memakan ±18 ribu compute unit per emoji/karakter non-ASCII: 100 emoji membuat transaksi gagal
        if ($this->memo($data) !== null && ! preg_match('/^[\x20-\x7E]+$/', $this->memo($data))) {
            throw ValidationException::withMessages(['note' => 'Catatan di blockchain hanya boleh huruf, angka, dan tanda baca biasa (tanpa emoji atau huruf beraksen).']);
        }

        $from = $user->solana_address;
        if (! $from) {
            throw ValidationException::withMessages(['wallet' => 'Tautkan wallet-mu dulu di menu Saya.']);
        }

        [$to, $recipient] = $this->recipient($data, $user);
        if ($to === $from) {
            throw ValidationException::withMessages([$data['mode'] === 'user' ? 'phone' : 'address' => 'Tidak bisa mengirim ke wallet sendiri.']);
        }

        if (($data['coin'] ?? 'solana') !== 'solana') {
            return $this->prepareToken($request, $data, $from, $to, $recipient);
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

        $tx = Solana::transferTransaction($from, $to, $lamports, $latest['blockhash'], $this->memo($data));
        $request->session()->put('sol_send', [
            'coin'         => 'solana',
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

    /** Langkah 1 untuk token SPL: saldo token + SOL untuk biaya (dan sewa akun token penerima bila belum ada) */
    private function prepareToken(Request $request, array $data, string $from, string $to, ?User $recipient)
    {
        $coin = $data['coin'];
        $symbol = CryptoHolding::COINS[$coin][0];
        [$mint, $decimals] = $this->tokens()[$coin];
        if (preg_match('/\.\d{' . ($decimals + 1) . ',}$/', (string) $data['amount'])) {
            throw ValidationException::withMessages(['amount' => "Maksimal {$decimals} angka di belakang koma untuk {$symbol}."]);
        }
        $amount = bcmul((string) $data['amount'], bcpow('10', (string) $decimals, 0), 0);
        $source = Solana::associatedTokenAddress($from, $mint);
        $dest = Solana::associatedTokenAddress($to, $mint);

        $url = config('services.solana.send_rpc_url');
        try {
            $sol = (string) Solana::rpc($url, 'getBalance', [$from, ['commitment' => 'confirmed']])['value'];
            [$sourceInfo, $destInfo, $toInfo] = Solana::rpc($url, 'getMultipleAccounts', [[$source, $dest, $to], ['encoding' => 'jsonParsed', 'commitment' => 'confirmed']])['value'];
            $rent = $destInfo === null ? (string) Solana::rpc($url, 'getMinimumBalanceForRentExemption', [165]) : '0'; // 165 byte = akun token
            $latest = Solana::rpc($url, 'getLatestBlockhash', [['commitment' => 'confirmed']])['value'];
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['wallet' => 'Jaringan Solana sedang tidak bisa dihubungi. Coba lagi sebentar lagi.']);
        }

        // Alamat akun token (bukan wallet) sebagai penerima: token akan masuk ke akun yang tidak bisa dipakai siapa pun
        if (in_array($toInfo['owner'] ?? null, [Solana::TOKEN_PROGRAM, 'TokenzQdBNbLqP5VEhdkAS6EPFLC1PHnBqCXEpPxuEb'], true)) {
            throw ValidationException::withMessages(['address' => 'Ini alamat akun token, bukan alamat wallet. Minta alamat wallet Solana penerima.']);
        }
        $have = $sourceInfo['data']['parsed']['info']['tokenAmount']['amount'] ?? '0';
        if (bccomp($amount, $have) > 0) {
            throw ValidationException::withMessages(['amount' => "Saldo {$symbol} wallet-mu tidak cukup: " . $this->fmt(bcdiv($have, bcpow('10', (string) $decimals, 0), $decimals)) . " {$symbol}."]);
        }
        $fee = bcadd($rent, (string) Solana::BASE_FEE_LAMPORTS);
        if (bccomp($fee, $sol) > 0) {
            throw ValidationException::withMessages(['amount' => 'SOL untuk biaya jaringan tidak cukup: perlu ±' . $this->fmt(bcdiv($fee, Solana::LAMPORTS_PER_SOL, 9)) . ' SOL'
                . ($rent !== '0' ? " (termasuk membuat akun {$symbol} penerima)." : '.')]);
        }

        $tx = Solana::tokenTransferTransaction($from, $to, $mint, $amount, $decimals, $latest['blockhash'], $this->memo($data));
        $request->session()->put('sol_send', [
            'coin'         => $coin,
            'from'         => $from,
            'to'           => $to,
            'mint'         => $mint,
            'source'       => $source,
            'dest'         => $dest,
            'raw'          => $amount,
            'amount'       => bcdiv($amount, bcpow('10', (string) $decimals, 0), $decimals),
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

    /** Catatan yang ditulis ke blockchain, hanya bila pengguna memintanya (publik & permanen) */
    private function memo(array $data): ?string
    {
        return ! empty($data['onchain']) && filled($data['note'] ?? null) ? trim($data['note']) : null;
    }

    private function fmt(string $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 9, ',', '.'), '0'), ',');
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
                    $fail('Transaksi kedaluwarsa sebelum masuk ke jaringan. Tidak ada dana yang terkirim, silakan coba lagi.');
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
            $fail('Transaksi gagal di jaringan Solana. Dana tidak berpindah (hanya biaya jaringan yang terpakai).');
        }
        if (! $this->containsTransfer($tx, $pending)) {
            $fail('Transaksi di jaringan tidak sesuai dengan kiriman yang disiapkan, jadi tidak dicatat.');
        }

        try {
            UserTransfer::create([
                'sender_id'    => $request->user()->id,
                'recipient_id' => $pending['recipient_id'],
                'coin'         => $pending['coin'],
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
        session()->flash('success', CryptoHolding::COINS[$pending['coin']][0] . ' terkirim dan terverifikasi di jaringan Solana.');

        return response()->json(['redirect' => route('user-transfers.index')]);
    }

    /** Penerima memilih apakah wallet tertautnya boleh menerima kiriman lewat nomor HP */
    public function toggleReceive(Request $request)
    {
        $user = $request->user();
        abort_unless($user->solana_address, 422);
        $user->forceFill(['solana_receive' => ! $user->solana_receive])->save();

        return redirect()->route('profile')->with('success', $user->solana_receive
            ? 'Pengguna lain sekarang bisa mengirim crypto ke wallet-mu lewat nomor HP.'
            : 'Kiriman crypto lewat nomor HP dimatikan.');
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
                throw ValidationException::withMessages(['phone' => 'Penerima belum mengaktifkan terima kiriman crypto. Minta ia menyalakannya di menu Saya, atau kirim ke alamat Solana-nya langsung.']);
            }

            return [$recipient->solana_address, $recipient];
        }

        $to = trim($data['address']);
        if (Solana::publicKey($to) === null) {
            throw ValidationException::withMessages(['address' => 'Alamat Solana tidak valid. Periksa lagi, salah alamat berarti dana hilang permanen.']);
        }

        return [$to, User::where('solana_address', $to)->whereKeyNot($user->id)->first()];
    }

    /** Transaksi berisi transfer (System Program untuk SOL, TransferChecked untuk token) dari pengirim ke penerima dengan jumlah yang persis sama */
    private function containsTransfer(array $tx, array $pending): bool
    {
        $keys = $tx['transaction']['message']['accountKeys'] ?? [];
        $feePayer = $keys[0] ?? [];
        if (($feePayer['pubkey'] ?? null) !== $pending['from'] || ! ($feePayer['signer'] ?? false)) {
            return false;
        }

        foreach ($tx['transaction']['message']['instructions'] ?? [] as $ix) {
            $info = $ix['parsed']['info'] ?? [];
            if ($pending['coin'] !== 'solana') {
                if (($ix['program'] ?? null) === 'spl-token' && ($ix['parsed']['type'] ?? null) === 'transferChecked'
                    && ($info['source'] ?? null) === $pending['source'] && ($info['destination'] ?? null) === $pending['dest']
                    && ($info['mint'] ?? null) === $pending['mint'] && ($info['authority'] ?? null) === $pending['from']
                    && (string) ($info['tokenAmount']['amount'] ?? '') === $pending['raw']) {
                    return true;
                }
                continue;
            }
            if (($ix['program'] ?? null) === 'system' && ($ix['parsed']['type'] ?? null) === 'transfer'
                && ($info['source'] ?? null) === $pending['from'] && ($info['destination'] ?? null) === $pending['to']
                && (string) ($info['lamports'] ?? '') === $pending['lamports']) {
                return true;
            }
        }

        return false;
    }
}
