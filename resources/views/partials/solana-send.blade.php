{{-- Kirim SOL/token SPL lewat Wallet Standard (Phantom, Solflare, Backpack, dll.) tanpa library eksternal.
     sakuriaWallets(chain) -> daftar wallet yang bisa signAndSendTransaction di jaringan itu.
     sakuriaSendSol(wallet, fields, onStatus) -> Promise<{redirect}>; error berisi pesan siap tampil. --}}
<script>
    (function () {
        var registered = [];
        var api = { register: function () { for (var i = 0; i < arguments.length; i++) registered.push(arguments[i]); return function () {}; } };
        window.addEventListener('wallet-standard:register-wallet', function (e) { try { e.detail(api); } catch (x) {} });
        try { window.dispatchEvent(new CustomEvent('wallet-standard:app-ready', { detail: api })); } catch (x) {}

        window.sakuriaWallets = function (chain) {
            var seen = {};
            return registered.filter(function (w) {
                var ok = w.features && w.features['standard:connect'] && w.features['solana:signAndSendTransaction']
                    && (w.chains || []).indexOf(chain) !== -1 && !seen[w.name];
                if (ok) seen[w.name] = true;
                return ok;
            });
        };

        function b64ToBytes(b64) { return Uint8Array.from(atob(b64), function (c) { return c.charCodeAt(0); }); }
        function bytesToB64(bytes) { return btoa(String.fromCharCode.apply(null, Array.from(bytes))); }
        function base58(bytes) {
            var A = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz', n = 0n, out = '';
            bytes.forEach(function (b) { n = n * 256n + BigInt(b); });
            while (n > 0n) { out = A[Number(n % 58n)] + out; n = n / 58n; }
            for (var i = 0; i < bytes.length && bytes[i] === 0; i++) out = '1' + out;
            return out;
        }

        async function post(url, body) {
            var res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify(body)
            });
            var json = await res.json().catch(function () { return {}; });
            if (res.status >= 400) {
                var errors = json.errors ? Object.values(json.errors).flat() : [];
                var err = new Error(errors[0] || json.message || 'Terjadi kesalahan. Coba lagi.');
                err.fields = json.errors || {};
                throw err;
            }
            return { status: res.status, json: json };
        }

        window.sakuriaSendSol = async function (wallet, fields, onStatus) {
            onStatus('Menyiapkan transaksi…');
            var prep = (await post('{{ route('solana-send.prepare') }}', fields)).json;

            onStatus('Menghubungkan ke ' + wallet.name + '…');
            var account;
            try {
                var connected = await wallet.features['standard:connect'].connect();
                var accounts = (connected && connected.accounts) || wallet.accounts || [];
                account = accounts.find(function (a) { return a.address === prep.from; });
            } catch (e) {
                throw new Error('Permintaan dibatalkan di wallet.');
            }
            if (!account) {
                throw new Error('Wallet yang terhubung bukan wallet yang kamu tautkan (' + prep.from.slice(0, 4) + '…' + prep.from.slice(-4) + '). Pilih akun itu di ' + wallet.name + '.');
            }

            onStatus('Setujui transaksi di ' + wallet.name + '…');
            var out;
            try {
                out = (await wallet.features['solana:signAndSendTransaction'].signAndSendTransaction({
                    account: account, chain: prep.chain, transaction: b64ToBytes(prep.transaction)
                }))[0];
            } catch (e) {
                throw new Error(/reject|cancel|denied/i.test((e && e.message) || '') ? 'Transaksi dibatalkan di wallet. Tidak ada dana yang terkirim.' : 'Wallet gagal mengirim transaksi: ' + ((e && e.message) || 'tidak diketahui'));
            }

            var sig = base58(out.signature);
            var cluster = prep.chain.split(':')[1];
            var explorer = 'https://explorer.solana.com/tx/' + sig + (cluster === 'mainnet' ? '' : '?cluster=' + cluster);
            for (var i = 0; i < 45; i++) {
                onStatus('Transaksi terkirim, menunggu konfirmasi jaringan…', explorer);
                var res = await post('{{ route('solana-send.confirm') }}', { signature: bytesToB64(out.signature) });
                if (res.status === 200) return res.json;
                await new Promise(function (r) { setTimeout(r, 2000); });
            }
            var timeout = new Error('Konfirmasi jaringan terlalu lama. Cek status transaksinya di Explorer sebelum mengirim ulang.');
            timeout.explorer = explorer;
            throw timeout;
        };
    })();
</script>
