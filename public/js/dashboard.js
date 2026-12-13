(function () {
    'use strict';

    // ---------- util ----------
    const $ = (id) => document.getElementById(id);
    const pick = (o, keys, d) => {
        for (const k of keys) if (o && o[k] !== undefined && o[k] !== null) return o[k];
        return d;
    };
    const num = (v) => (v === null || v === undefined || v === '' || isNaN(+v)) ? null : +v;
    const fmt = (v, d = 1) => v === null ? '-' : v.toLocaleString('id-ID', { maximumFractionDigits: d });
    const arrOf = (j) => Array.isArray(j) ? j : (j && (j.data || j.rows || j.items || j.points || j.ranking)) || [];
    const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    function level(v) {
        if (v === null) return { name: 'Tidak ada data', color: '#94a3b8' };
        if (v <= 15.5) return { name: 'Baik', color: '#16a34a' };
        if (v <= 55.4) return { name: 'Sedang', color: '#eab308' };
        if (v <= 150.4) return { name: 'Tidak sehat', color: '#f97316' };
        if (v <= 250.4) return { name: 'Sangat tidak sehat', color: '#dc2626' };
        return { name: 'Berbahaya', color: '#7e22ce' };
    }

    function showError(msg) {
        const s = $('status');
        s.textContent = msg;
        s.hidden = false;
    }

    async function api(path) {
        const r = await fetch('/api/' + path, { headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error('/api/' + path + ' gagal (HTTP ' + r.status + ')');
        return r.json();
    }

    function monthLabel(l, i) {
        const n = parseInt(String(l).replace(/\D/g, ''), 10);
        if (/^\D*\d{1,2}$/.test(String(l)) && n >= 1 && n <= 12) return MONTHS[n - 1];
        if (/^\d{4}-\d{2}/.test(String(l))) return MONTHS[parseInt(String(l).slice(5, 7), 10) - 1];
        return String(l || MONTHS[i] || i + 1);
    }

    // ---------- state ----------
    let cities = [];
    let mapData = [];
    let chart = null;
    let map = null;
    let cityLayer = null;
    const state = { city: null, year: $('yearSelect').value };

    // ---------- kartu ----------
    function setLive(cityId) {
        const row = mapData.find((m) => String(pick(m, ['id', 'city_id'])) === String(cityId));
        const v = row ? num(row.pm25_24h) : null;
        const lv = level(v);
        $('kLive').innerHTML = v === null ? '-' : fmt(v) + ' <small>µg/m³</small>';
        $('kLiveBadge').innerHTML = '';
        const b = document.createElement('span');
        b.className = 'badge';
        b.style.background = lv.color;
        b.textContent = (row && row.category) ? row.category : lv.name;
        $('kLiveBadge').appendChild(b);
        const h = row ? num(row.hotspots24h) : null;
        $('kLiveNote').textContent = 'Rata-rata 24 jam terakhir' + (h !== null ? ' · ' + h + ' titik api 24 jam terakhir' : '');
    }

    // ---------- tren ----------
    async function loadTrend() {
        const city = cities.find((c) => String(c.id) === String(state.city));
        const cname = city ? city.name : '';
        $('trendTitle').textContent = 'Tren PM2.5 per minggu: ' + cname + ' (' + state.year + ')';
        try {
            const t = await api('trend/' + state.city + '?year=' + state.year);
            const labels = (t.labels || []).map(monthLabel);
            const pm = (t.pm25 || []).map(num);
            const hot = (t.hotspots || []).map(num);

            const valid = pm.filter((v) => v !== null);
            const avg = valid.length ? valid.reduce((a, b) => a + b, 0) / valid.length : null;
            const max = valid.length ? Math.max.apply(null, valid) : null;
            const maxIdx = max === null ? -1 : pm.indexOf(max);
            const hotTotal = hot.reduce((a, b) => a + (b || 0), 0);

            $('kAvg').innerHTML = avg === null ? '-' : fmt(avg) + ' <small>µg/m³</small>';
            $('kAvgNote').textContent = level(avg).name;
            const pv = num(t.peak_value);
const pmn = num(t.peak_month);
$('kPeak').innerHTML = pv === null ? '-' : fmt(pv) + ' <small>µg/m³</small>';
$('kPeakNote').textContent = (pmn && pv !== null) ? 'Rata-rata bulan ' + MONTHS[pmn - 1] + ' (' + level(pv).name + ')' : '';
            $('kHot').innerHTML = fmt(hotTotal, 0) + ' <small>titik</small>';

            let insight = '';
            if (pv !== null && pmn) {
    insight = 'Bulan dengan udara terburuk di ' + cname + ' tahun ' + state.year + ' adalah ' +
        MONTHS[pmn - 1] + ' (rata-rata ' + fmt(pv) + ' µg/m³, kategori ' + level(pv).name + ').';
}
            const best = t.best;
            if (best && typeof best === 'object') {
                const r = num(pick(best, ['r', 'corr', 'correlation']));
                const lag = num(pick(best, ['lag', 'lag_days', 'days']));
                if (r !== null) {
                    insight += ' Hubungan titik api dengan PM2.5: r = ' + fmt(r, 2) +
                        (lag !== null ? ' (jeda ' + lag + ' hari)' : '') +
                        (Math.abs(r) >= 0.5 ? ', cukup kuat.' : ', lemah.');
                }
            }
            $('trendInsight').textContent = insight;

            drawChart(labels, pm, hot);
        } catch (e) {
            showError('Gagal memuat tren: ' + e.message);
        }
    }

    function drawChart(labels, pm, hot) {
        if (chart) chart.destroy();
        const hasHot = hot.some((v) => v !== null && v > 0);
        const datasets = [{
            type: 'line', label: 'PM2.5 (µg/m³)', data: pm, yAxisID: 'y',
            borderColor: '#2563eb', backgroundColor: '#2563eb', borderWidth: 3,
            tension: 0.3, pointRadius: 4, order: 1
        }];
        if (hasHot) {
            datasets.push({
                type: 'bar', label: 'Titik api', data: hot, yAxisID: 'y1',
                backgroundColor: 'rgba(249,115,22,0.55)', order: 2
            });
        }
        const scales = {
            x: { ticks: { color: '#334155', font: { size: 13 }, autoSkip: false, maxRotation: 0,
    callback: function (val, i, all) {
        const l = this.getLabelForValue(val);
        return (i === 0 || l !== this.getLabelForValue(all[i - 1].value)) ? l : '';
    } } },
            y: {
                beginAtZero: true,
                title: { display: true, text: 'PM2.5 (µg/m³)', color: '#334155', font: { size: 13, weight: 'bold' } },
                ticks: { color: '#334155', font: { size: 13 } }
            }
        };
        if (hasHot) {
            scales.y1 = {
                position: 'right', beginAtZero: true, grid: { drawOnChartArea: false },
                title: { display: true, text: 'Jumlah titik api', color: '#c2410c', font: { size: 13, weight: 'bold' } },
                ticks: { color: '#c2410c', font: { size: 13 } }
            };
        }
        chart = new Chart($('trendChart'), {
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { labels: { color: '#0f172a', font: { size: 14 } } } },
                scales: scales
            }
        });
    }

    // ---------- peta ----------
    function initMap() {
        map = L.map('map').setView([-2.5, 117], 5);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 12, attribution: '© OpenStreetMap'
        }).addTo(map);
        cityLayer = L.layerGroup().addTo(map);
    }

    function drawCities() {
        cityLayer.clearLayers();
        mapData.forEach((m) => {
            const lat = num(pick(m, ['lat', 'latitude']));
            const lon = num(pick(m, ['lon', 'lng', 'longitude']));
            if (lat === null || lon === null) return;
            const v = num(m.pm25_24h);
            const lv = level(v);
            const name = pick(m, ['name', 'nama', 'city'], '');
            const mk = L.circleMarker([lat, lon], {
                radius: 11, color: '#fff', weight: 2, fillColor: lv.color, fillOpacity: 0.95
            }).addTo(cityLayer);
            mk.bindTooltip(name + ': ' + fmt(v) + ' µg/m³ (' + lv.name + ')');
            mk.on('click', () => selectCity(pick(m, ['id', 'city_id'])));
        });
    }

    async function drawHotspots() {
        try {
            const pts = arrOf(await api('hotspots')).slice(0, 1500);
            pts.forEach((p) => {
                const lat = num(pick(p, ['lat', 'latitude']));
                const lon = num(pick(p, ['lon', 'lng', 'longitude']));
                if (lat === null || lon === null) return;
                L.circleMarker([lat, lon], {
                    radius: 3, stroke: false, fillColor: '#dc2626', fillOpacity: 0.7
                }).addTo(map);
            });
        } catch (e) { showError('Gagal memuat titik api: ' + e.message); }
    }

    // ---------- 3 kota paling berasap ----------
    function renderTop3() {
        const ol = $('ranking');
        ol.innerHTML = '';
        const rows = mapData
            .map((m) => ({
                id: pick(m, ['id', 'city_id']),
                name: pick(m, ['name', 'nama', 'city'], '?'),
                v: num(m.pm25_24h)
            }))
            .filter((r) => r.v !== null)
            .sort((a, b) => b.v - a.v)
            .slice(0, 3);

        if (!rows.length) {
            ol.innerHTML = '<li>Belum ada data.</li>';
            return;
        }
        rows.forEach((r, i) => {
            const lv = level(r.v);
            const li = document.createElement('li');
            const no = document.createElement('span'); no.className = 'rank-no'; no.textContent = i + 1;
            const nm = document.createElement('span'); nm.className = 'rank-name'; nm.textContent = r.name;
            const val = document.createElement('span'); val.className = 'rank-val';
            val.style.color = lv.color;
            val.textContent = fmt(r.v) + ' µg/m³ · ' + lv.name;
            li.append(no, nm, val);
            li.addEventListener('click', () => selectCity(r.id));
            ol.appendChild(li);
        });
    }

    // ---------- kontrol ----------
    function selectCity(id) {
        state.city = String(id);
        $('citySelect').value = state.city;
        setLive(state.city);
        loadTrend();
    }

    async function init() {
        initMap();
        try {
            const sum = await api('summary');
            const sub = document.querySelector('.sub');
            if (sum && sum.air_rows) {
                sub.textContent += ' · ' + fmt(num(sum.air_rows), 0) + ' baris data historis';
            }
        } catch (e) { /* ringkasan tidak wajib */ }

        try {
            cities = arrOf(await api('cities')).map((c) => ({
                id: pick(c, ['id', 'city_id']), name: pick(c, ['name', 'nama', 'city'], '?')
            }));
            mapData = arrOf(await api('map'));
        } catch (e) {
            showError('Gagal memuat data kota: ' + e.message);
            return;
        }

        const sel = $('citySelect');
        cities.forEach((c) => {
            const o = document.createElement('option');
            o.value = c.id; o.textContent = c.name;
            sel.appendChild(o);
        });

        drawCities();
        drawHotspots();
        renderTop3();
        if (cities.length) selectCity(cities[0].id);

        sel.addEventListener('change', () => selectCity(sel.value));
        $('yearSelect').addEventListener('change', (e) => {
            state.year = e.target.value;
            loadTrend();
        });
    }

    init();
})();