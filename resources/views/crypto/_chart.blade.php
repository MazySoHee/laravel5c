{{-- Chart harga satu koin. Dipakai di halaman detail koin dan form aset crypto. --}}
@once
<script>
// Chart harga koin (candle/garis, 1D–1Y). root.chart.setCoin() mengganti koin tanpa memuat ulang halaman.
window.sakuriaCoinChart = function (root) {
    var box = root.querySelector('.js-chart'), axis = root.querySelector('.js-axis'), change = root.querySelector('.js-change'), priceEl = root.querySelector('.js-price');
    var tpl = root.dataset.chartUrl, url = tpl.replace('__COIN__', root.dataset.coin), sym = root.dataset.symbol;
    var days = 1, type = 'candle', pts = [], cur = -1, req = 0;
    var LABEL = { 1: '1D', 7: '1W', 30: '1M', 90: '3M', 365: '1Y' };
    var NS = 'http://www.w3.org/2000/svg', TOP = 20, BOTTOM = 20, H = 240;

    function rp(n) { return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: n < 1000 ? 2 : 0 }); }
    function short(n) { // 845930000 -> "845,93jt"
        var u = [[1e12, 'T'], [1e9, 'M'], [1e6, 'jt'], [1e3, 'rb']];
        for (var i = 0; i < u.length; i++) if (n >= u[i][0]) return (n / u[i][0]).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + u[i][1];
        return n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }
    function when(t, long) {
        var d = new Date(t);
        if (days === 1 && !long) return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        return d.toLocaleString('id-ID', long ? { day: 'numeric', month: 'short', year: days === 365 ? 'numeric' : undefined, hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'short' });
    }
    function el(name, attrs, parent) {
        var e = document.createElementNS(NS, name);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        parent.appendChild(e);
        return e;
    }
    var open = function (p) { return p[1]; }, close = function (p) { return type === 'candle' ? p[4] : p[1]; };
    var high = function (p) { return type === 'candle' ? p[2] : p[1]; }, low = function (p) { return type === 'candle' ? p[3] : p[1]; };

    function message(text, retry) {
        box.innerHTML = '<span class="msg list-sub"></span>';
        box.firstChild.textContent = text + ' ';
        if (retry) {
            var b = document.createElement('button');
            b.type = 'button'; b.className = 'btn btn-ghost'; b.textContent = 'Coba lagi'; b.onclick = load;
            box.firstChild.appendChild(b);
        }
        axis.textContent = ''; change.innerHTML = '&nbsp;';
        box.setAttribute('aria-label', text);
    }

    function draw() {
        if (pts.length < 2) return message('Data chart belum tersedia.', true);
        var W = box.clientWidth, n = pts.length;
        var max = Math.max.apply(null, pts.map(high)), min = Math.min.apply(null, pts.map(low)), span = (max - min) || max * 0.01 || 1;
        var y = function (v) { return TOP + (1 - (v - min) / span) * (H - TOP - BOTTOM); };
        var slot = W / n, x = type === 'candle' ? function (i) { return (i + 0.5) * slot; } : function (i) { return i / (n - 1) * W; };

        box.innerHTML = '';
        var svg = el('svg', { width: W, height: H, 'aria-hidden': 'true' }, box);
        // Garis bantu: tertinggi, terendah, harga terakhir
        el('line', { x1: 0, x2: W, y1: y(max), y2: y(max), class: 'ref' }, svg);
        el('line', { x1: 0, x2: W, y1: y(min), y2: y(min), class: 'ref' }, svg);
        el('text', { x: 0, y: y(max) - 6, class: 'ref-label' }, svg).textContent = 'Max ' + short(max);
        el('text', { x: 0, y: y(min) + 14, class: 'ref-label' }, svg).textContent = 'Min ' + short(min);

        if (type === 'candle') {
            var bw = Math.max(1, Math.min(10, slot * 0.6));
            pts.forEach(function (p, i) {
                var cls = p[4] >= p[1] ? 'up' : 'down', top = y(Math.max(p[1], p[4]));
                el('line', { x1: x(i), x2: x(i), y1: y(p[2]), y2: y(p[3]), class: cls, 'stroke-width': 1 }, svg);
                el('rect', { x: x(i) - bw / 2, y: top, width: bw, height: Math.max(1, y(Math.min(p[1], p[4])) - top), class: cls, 'stroke-width': 1, rx: 1 }, svg);
            });
        } else {
            var d = pts.map(function (p, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(p[1]).toFixed(1); }).join('');
            el('path', { d: d + 'L' + W + ' ' + H + 'L0 ' + H + 'Z', class: 'area' }, svg);
            el('path', { d: d, class: 'line' }, svg);
        }
        var last = close(pts[n - 1]);
        el('line', { x1: 0, x2: W, y1: y(last), y2: y(last), class: 'ref ref-now' }, svg);

        var cross = el('line', { y1: 0, y2: H, class: 'cross', visibility: 'hidden' }, svg);
        var dot = el('circle', { r: 5, class: 'x-dot', visibility: 'hidden' }, svg);
        var tip = document.createElement('span');
        tip.className = 'coin-tip'; tip.hidden = true; box.appendChild(tip);

        // Sumbu waktu: 4 label
        axis.innerHTML = '';
        [0, Math.round((n - 1) / 3), Math.round((n - 1) * 2 / 3), n - 1].forEach(function (i) {
            var s = document.createElement('span'); s.textContent = when(pts[i][0]); axis.appendChild(s);
        });

        // Perubahan dalam rentang ini
        var first = open(pts[0]), diff = last - first, pct = diff / first * 100;
        change.textContent = (diff >= 0 ? '▲ +' : '▼ −') + rp(Math.abs(diff)) + ' (' + Math.abs(pct).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%) · ' + LABEL[days];
        change.className = 'list-sub amount ' + (diff >= 0 ? 'is-income' : 'is-expense');
        box.setAttribute('aria-label', 'Chart ' + sym + ' ' + LABEL[days] + ': dari ' + rp(first) + ' ke ' + rp(last) + ', tertinggi ' + rp(max) + ', terendah ' + rp(min) + '. Tombol panah untuk menelusuri.');

        function show(i) {
            cur = Math.max(0, Math.min(n - 1, i));
            var p = pts[cur], px = x(cur);
            cross.setAttribute('x1', px); cross.setAttribute('x2', px); cross.setAttribute('visibility', 'visible');
            if (type === 'line') { dot.setAttribute('cx', px); dot.setAttribute('cy', y(p[1])); dot.setAttribute('visibility', 'visible'); }
            tip.innerHTML = type === 'candle'
                ? '<strong>' + rp(p[4]) + '</strong><br>Buka ' + short(p[1]) + ' · Tinggi ' + short(p[2]) + ' · Rendah ' + short(p[3]) + '<br>' + when(p[0], true)
                : '<strong>' + rp(p[1]) + '</strong><br>' + when(p[0], true);
            tip.hidden = false;
            tip.style.left = px > W / 2 ? '0' : 'auto'; // di sisi berlawanan dari titik
            tip.style.right = px > W / 2 ? 'auto' : '0';
        }
        function hide() { cross.setAttribute('visibility', 'hidden'); dot.setAttribute('visibility', 'hidden'); tip.hidden = true; }
        box.onpointermove = function (e) {
            var r = box.getBoundingClientRect(), fx = e.clientX - r.left;
            show(type === 'candle' ? Math.floor(fx / slot) : Math.round(fx / W * (n - 1)));
        };
        box.onpointerleave = box.onblur = hide;
        box.onkeydown = function (e) {
            if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); show((cur < 0 ? n - 1 : cur) + (e.key === 'ArrowRight' ? 1 : -1)); }
            if (e.key === 'Escape') hide();
        };
    }

    function load() {
        var mine = ++req; // abaikan jawaban lama bila pengguna cepat berganti pilihan
        message('Memuat chart…');
        fetch(url + '?days=' + days + '&type=' + type, { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : { points: [] }; })
            .then(function (d) { if (mine === req) { pts = d.points || []; cur = -1; draw(); } })
            .catch(function () { if (mine === req) message('Chart gagal dimuat. Periksa koneksimu.', true); });
    }

    root.querySelectorAll('[data-days],[data-type]').forEach(function (b) {
        b.addEventListener('click', function () {
            var group = b.dataset.days ? '[data-days]' : '[data-type]';
            root.querySelectorAll(group).forEach(function (o) { o.setAttribute('aria-pressed', o === b); });
            if (b.dataset.days) days = +b.dataset.days; else type = b.dataset.type;
            load();
        });
    });
    var width = box.clientWidth;
    new ResizeObserver(function () { if (box.clientWidth !== width && pts.length) { width = box.clientWidth; draw(); } }).observe(box);
    root.chart = {
        setCoin: function (coin, symbol, price) {
            url = tpl.replace('__COIN__', encodeURIComponent(coin)); sym = symbol;
            priceEl.textContent = price ? rp(price) : 'Harga belum ada';
            load();
        }
    };
    load();
};
</script>
@endonce
<div class="coin-chart-card" data-chart-url="{{ route('crypto.chart', '__COIN__') }}" data-coin="{{ $coin }}" data-symbol="{{ $symbol }}">
<div class="coin-price js-price">{{ $price === null ? 'Harga belum ada' : 'Rp ' . number_format($price, $price < 1000 ? 2 : 0, ',', '.') }}</div>
<div class="list-sub amount js-change" aria-live="polite">&nbsp;</div>

<div class="coin-chart js-chart" role="img" tabindex="0" aria-label="Chart harga {{ $symbol }} sedang dimuat">
    <span class="msg list-sub">Memuat chart…</span>
</div>
<div class="coin-axis js-axis" aria-hidden="true"></div>

<div class="coin-tools">
    <div class="pill-toggle seg-tabs" role="group" aria-label="Rentang waktu">
        @foreach ([1 => '1D', 7 => '1W', 30 => '1M', 90 => '3M', 365 => '1Y'] as $d => $label)
            <button type="button" data-days="{{ $d }}" aria-pressed="{{ $d === 1 ? 'true' : 'false' }}" aria-label="{{ ['1D' => '1 hari', '1W' => '1 minggu', '1M' => '1 bulan', '3M' => '3 bulan', '1Y' => '1 tahun'][$label] }}">{{ $label }}</button>
        @endforeach
    </div>
</div>
<div class="coin-tools" style="margin-top: 8px">
    <div class="pill-toggle seg-tabs" role="group" aria-label="Jenis chart">
        <button type="button" data-type="candle" aria-pressed="true">Candle</button>
        <button type="button" data-type="line" aria-pressed="false">Garis</button>
    </div>
</div>
<p class="hint" style="margin-top: 10px">Harga dari CoinGecko dalam Rupiah. Sentuh chart untuk melihat harga pada waktu tertentu.</p>
    <script>sakuriaCoinChart(document.currentScript.parentElement);</script>
</div>
