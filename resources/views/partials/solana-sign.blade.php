{{-- Tanda tangan dengan wallet Solana di browser (Phantom, Solflare, atau wallet lain dengan window.solana).
     Pakai: sakuriaSolana(purpose, url, extra) -> Promise<{redirect}>; error berisi pesan siap tampil. --}}
<script>
    window.sakuriaSolana = async function (purpose, url, extra) {
        var provider = (window.phantom && window.phantom.solana) || window.solflare || window.solana;
        if (!provider) {
            throw new Error('Wallet Solana tidak ditemukan. Pasang ekstensi Phantom atau Solflare, atau buka Sakuria dari browser di dalam aplikasi wallet-mu.');
        }

        async function post(to, body) {
            var res = await fetch(to, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify(body)
            });
            var json = await res.json().catch(function () { return {}; });
            if (!res.ok) {
                var errors = json.errors ? Object.values(json.errors).flat() : [];
                throw new Error(errors[0] || json.message || 'Terjadi kesalahan. Coba lagi.');
            }
            return json;
        }

        try {
            await provider.connect();
            var address = provider.publicKey.toString();
            var challenge = await post('{{ route('wallet.challenge') }}', { address: address, purpose: purpose });
            var signed = await provider.signMessage(new TextEncoder().encode(challenge.message), 'utf8');
            var sig = signed.signature || signed; // Phantom: {signature}, sebagian wallet: Uint8Array langsung
            var signature = btoa(String.fromCharCode.apply(null, Array.from(sig)));
            return await post(url, Object.assign({ address: address, signature: signature }, extra || {}));
        } catch (e) {
            if (e && (e.code === 4001 || /reject|cancel/i.test(e.message || ''))) {
                throw new Error('Permintaan dibatalkan di wallet.');
            }
            throw e;
        }
    };
</script>
