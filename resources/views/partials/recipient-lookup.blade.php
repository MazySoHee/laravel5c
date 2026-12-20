{{-- Tampilkan nama penerima (disamarkan) begitu nomor HP lengkap: sakuriaRecipientLookup(input, hintEl) --}}
<script>
    window.sakuriaRecipientLookup = function (phone, hint) {
        var original = hint.textContent, last = '';
        function lookup() {
            var v = phone.value.trim();
            if (v === last || !/^08[0-9]{8,11}$/.test(v)) { if (v !== last) hint.textContent = original; last = v; return; }
            last = v;
            fetch('{{ route('user-transfers.lookup') }}?phone=' + encodeURIComponent(v), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (phone.value.trim() === v) hint.textContent = d.name ? 'Penerima: ' + d.name : (d.message || ''); })
                .catch(function () {});
        }
        phone.addEventListener('blur', lookup);
        phone.addEventListener('input', function () { clearTimeout(phone._t); phone._t = setTimeout(lookup, 500); });
        lookup();
    };
</script>
