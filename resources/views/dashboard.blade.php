<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NusaSmokeLive: Pantauan Asap & Kualitas Udara</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">
</head>
<body>
<header class="top">
    <div class="wrap top-inner">
        <div>
            <h1>NusaSmokeLive</h1>
            <p class="sub">Pantauan asap dan kualitas udara (PM2.5) di 20 kota Indonesia</p>
        </div>
        <div class="filters">
            <label>Kota
                <select id="citySelect"></select>
            </label>
            <label>Tahun
                <select id="yearSelect">
                    <option>2026</option>
                    <option>2025</option>
                    <option>2024</option>
                    <option>2023</option>
                </select>
            </label>
        </div>
    </div>
</header>

<main class="wrap">
    <p id="status" class="status" hidden></p>

        <section class="help">
        <span class="help-title">PM2.5 (µg/m³): makin tinggi, makin buruk udaranya.</span>
        <div class="legend">
            <span><i style="background:#16a34a"></i>Baik <b>0–15</b></span>
            <span><i style="background:#eab308"></i>Sedang <b>16–55</b></span>
            <span><i style="background:#f97316"></i>Tidak sehat <b>56–150</b></span>
            <span><i style="background:#dc2626"></i>Sangat tidak sehat <b>151–250</b></span>
            <span><i style="background:#7e22ce"></i>Berbahaya <b>&gt;250</b></span>
        </div>
    </section>
    
        <section class="cards">
        <div class="card">
            <div class="label">Kualitas udara sekarang</div>
            <div class="big" id="kLive">-</div>
            <div id="kLiveBadge"></div>
            <div class="note" id="kLiveNote">Rata-rata 24 jam terakhir</div>
        </div>
        <div class="card">
            <div class="label">Rata-rata PM2.5 setahun</div>
            <div class="big" id="kAvg">-</div>
            <div class="note" id="kAvgNote">&nbsp;</div>
        </div>
        <div class="card">
            <div class="label">Bulan terburuk (rata-rata)</div>
            <div class="big" id="kPeak">-</div>
            <div class="note" id="kPeakNote">&nbsp;</div>
        </div>
        <div class="card">
            <div class="label">Total titik api (tahun ini)</div>
            <div class="big" id="kHot">-</div>
            <div class="note">Sumber: NASA FIRMS</div>
        </div>
    </section>

    <section class="panel">
        <h2 id="trendTitle">Tren PM2.5</h2>
        <p class="desc">Garis = rata-rata PM2.5 per minggu. Batang oranye = jumlah titik api di sekitar kota.</p>
        <div class="chart-box"><canvas id="trendChart"></canvas></div>
        <p class="insight" id="trendInsight"></p>
    </section>
        <section class="grid2">
        <div class="panel">
            <h2>Peta kualitas udara</h2>
            <p class="desc">Lingkaran besar = kota (warna sesuai PM2.5). Titik merah kecil = titik api. Klik kota untuk melihat detailnya.</p>
            <div id="map"></div>
        </div>
        <div class="panel">
            <h2>3 kota paling berasap</h2>
            <p class="desc">Berdasarkan rata-rata PM2.5 24 jam terakhir. Klik kota untuk melihat tren dan detailnya.</p>
            <ol id="ranking" class="ranking"></ol>
        </div>
    </section>

    <footer>Data: Open-Meteo (kualitas udara) dan NASA FIRMS (titik api).</footer>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="{{ asset('js/dashboard.js') }}"></script>
</body>
</html>
