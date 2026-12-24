{{-- Sidik jari / Face ID lewat WebAuthn. Pakai: sakuriaBiometric.supported(), .register(optUrl, saveUrl, pin), .unlock(optUrl, url)
     Semua mengembalikan Promise<{redirect}>; error berisi pesan siap tampil. --}}
<script>
    window.sakuriaBiometric = (function () {
        function b64u(buf) {
            return btoa(String.fromCharCode.apply(null, new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
        }
        function unb64u(text) {
            var bin = atob(text.replace(/-/g, '+').replace(/_/g, '/'));
            return Uint8Array.from(bin, function (c) { return c.charCodeAt(0); });
        }
        function creds(list) {
            return list.map(function (c) { return { type: c.type, id: unb64u(c.id) }; });
        }
        async function post(url, body) {
            var res = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify(body)
            });
            var json = await res.json().catch(function () { return {}; });
            if (!res.ok) {
                var errors = json.errors ? Object.values(json.errors).flat() : [];
                throw new Error(errors[0] || (res.status === 429 ? 'Terlalu sering mencoba. Tunggu sebentar.' : 'Terjadi kesalahan. Coba lagi.'));
            }
            return json;
        }
        function friendly(e) {
            if (e && e.name === 'NotAllowedError') return new Error('Dibatalkan atau waktu habis. Coba lagi.');
            if (e && e.name === 'InvalidStateError') return new Error('Perangkat ini sudah terdaftar.');
            if (e && e.name === 'SecurityError') return new Error('Biometrik hanya bisa dipakai lewat HTTPS atau localhost.');
            return e;
        }

        return {
            supported: function () {
                return !!(window.isSecureContext && window.PublicKeyCredential && navigator.credentials);
            },
            register: async function (optionsUrl, saveUrl, pin) {
                var o = await post(optionsUrl, { pin: pin });
                try {
                    var cred = await navigator.credentials.create({ publicKey: {
                        challenge: unb64u(o.challenge), rp: o.rp,
                        user: { id: unb64u(o.user.id), name: o.user.name, displayName: o.user.displayName },
                        pubKeyCredParams: o.pubKeyCredParams, excludeCredentials: creds(o.excludeCredentials),
                        authenticatorSelection: o.authenticatorSelection, attestation: o.attestation, timeout: o.timeout
                    } });
                } catch (e) { throw friendly(e); }
                var r = cred.response;
                if (!r.getPublicKey || !r.getPublicKey()) throw new Error('Browser ini belum mendukung. Perbarui browser lalu coba lagi.');
                return post(saveUrl, {
                    id: cred.id, clientDataJSON: b64u(r.clientDataJSON), authenticatorData: b64u(r.getAuthenticatorData()),
                    publicKey: b64u(r.getPublicKey()), publicKeyAlgorithm: r.getPublicKeyAlgorithm()
                });
            },
            unlock: async function (optionsUrl, url) {
                var o = await post(optionsUrl, {});
                try {
                    var cred = await navigator.credentials.get({ publicKey: {
                        challenge: unb64u(o.challenge), rpId: o.rpId, allowCredentials: creds(o.allowCredentials),
                        userVerification: o.userVerification, timeout: o.timeout
                    } });
                } catch (e) { throw friendly(e); }
                var r = cred.response;
                return post(url, {
                    id: cred.id, clientDataJSON: b64u(r.clientDataJSON),
                    authenticatorData: b64u(r.authenticatorData), signature: b64u(r.signature)
                });
            }
        };
    })();
</script>
