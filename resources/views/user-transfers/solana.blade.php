@extends('layouts.app')

@section('title', 'Kirim Crypto')
@section('back', route('user-transfers.index'))

@section('content')
@if ($cluster !== 'mainnet')
    <div class="alert alert-warn" role="note">
        <x-icon name="alert-circle" size="20" />
        <span><strong>Mode uji coba ({{ $cluster }}).</strong> Koin di sini tidak bernilai{{ isset($coins['usd-coin']) ? ' (USDC uji coba bisa diminta di faucet.circle.com)' : '' }}. Di Phantom, nyalakan <em>Testnet Mode</em> dan pilih Solana {{ ucfirst($cluster) }}.</span>
    </div>
@endif

@if (! $sender)
    <section class="panel empty">
        <span class="empty-icon"><x-icon name="wallet" size="26" /></span>
        <strong>Tautkan wallet dulu</strong>
        <span>Crypto dikirim dari wallet yang kamu tautkan di menu Saya. Sakuria tidak pernah memegang dana atau kuncimu.</span>
        <a href="{{ route('profile') }}" class="btn"><x-icon name="user" size="18" /> Buka Menu Saya</a>
    </section>
@else
    <form class="panel form-card" id="sol-form" novalidate>
        <div class="budget-alert" style="margin: 0 0 12px; padding: 0">
            <x-icon name="wallet" size="20" />
            <span class="list-body">
                <span class="list-title">Wallet {{ substr($sender, 0, 4) }}…{{ substr($sender, -4) }}</span>
                <span class="list-sub">Saldo di {{ $cluster }}{{ $cluster !== 'mainnet' ? ' (uji coba, tanpa nilai)' : '' }}</span>
            </span>
            <span class="amount">
                @if ($balances === null)
                    Belum terbaca
                @else
                    @foreach ($coins as $id => $symbol)
                        <span style="display: block">{{ rtrim(rtrim(number_format((float) $balances[$id], 9, ',', '.'), '0'), ',') }} {{ $symbol }}</span>
                    @endforeach
                @endif
            </span>
        </div>
        <p class="hint" style="margin-bottom: 12px">Kamu akan menyetujui transaksinya di wallet; kiriman di blockchain tidak bisa dibatalkan.</p>

        @if (count($coins) > 1)
            <div class="pill-toggle" role="radiogroup" aria-label="Koin" style="margin-bottom: 12px">
                @foreach ($coins as $id => $symbol)
                    <input type="radio" name="coin" id="coin_{{ $id }}" value="{{ $id }}" data-symbol="{{ $symbol }}" @checked($loop->first)>
                    <label for="coin_{{ $id }}">{{ $symbol }}</label>
                @endforeach
            </div>
        @else
            <input type="hidden" name="coin" value="solana">
        @endif

        <div class="pill-toggle" role="radiogroup" aria-label="Kirim ke" style="margin-bottom: 16px">
            <input type="radio" name="mode" id="mode_user" value="user" checked>
            <label for="mode_user"><x-icon name="user" size="16" /> Pengguna Sakuria</label>
            <input type="radio" name="mode" id="mode_address" value="address">
            <label for="mode_address"><x-icon name="wallet" size="16" /> Alamat Solana</label>
        </div>

        <div class="field" data-mode="user">
            <label class="label" for="phone">Nomor HP Penerima</label>
            <input class="input" type="tel" name="phone" id="phone" inputmode="numeric" placeholder="08xxxxxxxxxx" autocomplete="off" aria-describedby="phone-hint phone-error">
            <div class="hint" id="phone-hint" aria-live="polite">Penerima harus sudah mengaktifkan "Terima kiriman crypto" di menu Saya.</div>
            <div class="error-text" id="phone-error"></div>
        </div>

        <div class="field" data-mode="address" hidden>
            <label class="label" for="address">Alamat Solana Penerima</label>
            <input class="input" type="text" name="address" id="address" maxlength="64" autocomplete="off" autocapitalize="off" spellcheck="false"
                   placeholder="Tempel alamat" aria-describedby="address-hint address-error">
            <div class="hint" id="address-hint">Periksa ulang alamatnya. Kiriman ke alamat salah tidak bisa dikembalikan. Untuk USDC/USDT, pakai alamat wallet, bukan alamat akun token.</div>
            <div class="error-text" id="address-error"></div>
        </div>

        <div class="field">
            <label class="label" for="amount">Jumlah <span class="label-opt" id="amount-unit">(SOL)</span></label>
            <input class="input" type="number" name="amount" id="amount" inputmode="decimal" step="0.000000001" min="0" placeholder="0" required aria-describedby="amount-error">
            <div class="error-text" id="amount-error"></div>
        </div>

        <div class="field">
            <label class="label" for="note">Catatan <span class="label-opt">(opsional)</span></label>
            <input class="input" type="text" name="note" id="note" maxlength="100" placeholder="Contoh: bayar patungan" aria-describedby="note-error">
            <div class="error-text" id="note-error"></div>
            <label class="check" style="margin-top: 8px">
                <input type="checkbox" name="onchain" id="onchain" value="1">
                <span>Tulis juga di blockchain (memo). <strong>Publik dan permanen</strong>, siapa pun bisa membacanya di Explorer.</span>
            </label>
        </div>

        <fieldset class="field" style="border: 0; padding: 0; margin: 0 0 16px">
            <legend class="label">Wallet</legend>
            <div id="wallet-list" class="list-sub">Mencari wallet…</div>
        </fieldset>

        <div class="error-text" id="wallet-error" role="alert"></div>
        <p class="hint" id="sol-status" aria-live="polite"></p>
        <button type="submit" class="btn btn-block" id="sol-submit"><x-icon name="arrow-left-right" size="18" /> <span id="sol-submit-text">Kirim SOL</span></button>
    </form>

    @include('partials.solana-send')
    @include('partials.recipient-lookup')
    <script>
        (function () {
            var chain = 'solana:{{ $cluster }}';
            var form = document.getElementById('sol-form'), list = document.getElementById('wallet-list');
            var status = document.getElementById('sol-status'), submit = document.getElementById('sol-submit');

            function showMode() {
                var mode = form.mode.value;
                form.querySelectorAll('[data-mode]').forEach(function (el) { el.hidden = el.dataset.mode !== mode; });
            }
            form.querySelectorAll('input[name="mode"]').forEach(function (el) { el.addEventListener('change', showMode); });

            function showCoin() {
                var picked = form.querySelector('input[name="coin"]:checked'), symbol = picked ? picked.dataset.symbol : 'SOL';
                document.getElementById('amount-unit').textContent = '(' + symbol + ')';
                document.getElementById('sol-submit-text').textContent = 'Kirim ' + symbol;
                form.amount.step = symbol === 'SOL' ? '0.000000001' : '0.000001';
            }
            form.querySelectorAll('input[name="coin"]').forEach(function (el) { el.addEventListener('change', showCoin); });

            // Wallet bisa mendaftar sesaat setelah halaman dimuat, jadi daftar diisi sedikit terlambat
            var wallets = [];
            function renderWallets() {
                wallets = sakuriaWallets(chain);
                if (!wallets.length) {
                    list.textContent = 'Belum ada wallet yang terdeteksi. Pasang ekstensi Phantom atau Solflare, atau buka halaman ini dari browser di aplikasi wallet-mu.';
                    return;
                }
                list.innerHTML = '';
                wallets.forEach(function (w, i) {
                    var label = document.createElement('label');
                    label.className = 'check';
                    var input = document.createElement('input');
                    input.type = 'radio'; input.name = 'wallet'; input.value = i; input.checked = i === 0;
                    label.appendChild(input);
                    label.appendChild(document.createTextNode(' ' + w.name));
                    list.appendChild(label);
                });
            }
            setTimeout(renderWallets, 300);
            window.addEventListener('wallet-standard:register-wallet', function () { setTimeout(renderWallets, 0); });

            sakuriaRecipientLookup(document.getElementById('phone'), document.getElementById('phone-hint'));

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                form.querySelectorAll('.error-text').forEach(function (el) { el.textContent = ''; });
                var picked = form.querySelector('input[name="wallet"]:checked');
                if (!picked) { document.getElementById('wallet-error').textContent = 'Pilih wallet untuk mengirim.'; return; }

                submit.disabled = true;
                try {
                    var result = await sakuriaSendSol(wallets[picked.value], {
                        coin: form.coin.value, mode: form.mode.value, phone: form.phone.value.trim(), address: form.address.value.trim(),
                        amount: form.amount.value, note: form.note.value, onchain: form.onchain.checked
                    }, function (text, explorer) {
                        status.textContent = text + ' ';
                        if (explorer) {
                            var a = document.createElement('a');
                            a.href = explorer; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Lihat di Explorer';
                            status.appendChild(a);
                        }
                    });
                    location.href = result.redirect;
                } catch (err) {
                    var fields = err.fields || {}, shown = false;
                    ['phone', 'address', 'amount', 'note'].forEach(function (f) {
                        if (fields[f]) { document.getElementById(f + '-error').textContent = fields[f][0]; shown = true; }
                    });
                    if (!shown) document.getElementById('wallet-error').textContent = err.message;
                    if (!err.explorer && !status.querySelector('a')) status.textContent = '';
                    submit.disabled = false;
                }
            });
        })();
    </script>
@endif
@endsection
