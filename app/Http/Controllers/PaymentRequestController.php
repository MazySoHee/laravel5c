<?php

namespace App\Http\Controllers;

use App\Models\CryptoHolding;
use App\Models\PaymentRequest;
use App\Support\Solana;
use chillerlan\QRCode\QRCode;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Minta bayar: QR Solana Pay ke wallet tertaut; pembayaran dideteksi otomatis di blockchain (non-custodial) */
class PaymentRequestController extends Controller
{
    private function coins(): array
    {
        $ids = ['solana', ...array_keys(Solana::SEND_TOKENS[config('services.solana.send_cluster')] ?? [])];

        return array_combine($ids, array_map(fn ($c) => CryptoHolding::COINS[$c][0], $ids));
    }

    public function index(Request $request)
    {
        return view('payment-requests.index', [
            'wallet'   => $request->user()->solana_address,
            'cluster'  => config('services.solana.send_cluster'),
            'coins'    => $this->coins(),
            'requests' => PaymentRequest::latest()->limit(50)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $coins = $this->coins();
        $data = $request->validate([
            'coin'   => ['required', Rule::in(array_keys($coins))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000', 'decimal:0,9'],
            'note'   => ['nullable', 'string', 'max:100'],
        ], ['amount.gt' => 'Jumlah harus lebih dari 0.', 'amount.decimal' => 'Maksimal 9 angka di belakang koma.']);

        $wallet = $request->user()->solana_address;
        if (! $wallet) {
            throw ValidationException::withMessages(['amount' => 'Tautkan wallet-mu dulu di menu Saya.']);
        }
        $cluster = config('services.solana.send_cluster');
        $decimals = Solana::SEND_TOKENS[$cluster][$data['coin']][1] ?? 9;
        if (preg_match('/\.\d{' . ($decimals + 1) . ',}$/', (string) $data['amount'])) {
            throw ValidationException::withMessages(['amount' => "Maksimal {$decimals} angka di belakang koma untuk {$coins[$data['coin']]}."]);
        }

        $paymentRequest = PaymentRequest::create($data + [
            'recipient' => $wallet,
            'network'   => $cluster,
            'reference' => Solana::base58Encode(random_bytes(32)), // kunci acak: hanya penanda, tidak perlu titik ed25519
        ]);

        return redirect()->route('payment-requests.show', $paymentRequest);
    }

    public function show(PaymentRequest $paymentRequest)
    {
        $url = $paymentRequest->solanaPayUrl();

        return view('payment-requests.show', [
            'pr'  => $paymentRequest,
            'url' => $url,
            'qr'  => $paymentRequest->paid_at ? null : (new QRCode)->render($url), // data URI SVG
        ]);
    }

    /** Dipanggil berkala oleh halaman QR selama belum lunas */
    public function status(PaymentRequest $paymentRequest)
    {
        try {
            $paid = $paymentRequest->checkPayment();
        } catch (\Throwable $e) {
            report($e);
            $paid = false; // RPC sesaat gagal: halaman mencoba lagi
        }

        return response()->json(['paid' => $paid]);
    }

    public function destroy(PaymentRequest $paymentRequest)
    {
        $paymentRequest->delete();

        return redirect()->route('payment-requests.index')->with('success', 'Permintaan bayar dihapus.');
    }
}
