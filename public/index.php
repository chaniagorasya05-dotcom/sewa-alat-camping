<?php
declare(strict_types=1);

$script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/public/index.php';
$basePath = rtrim(dirname(dirname($script)), '/.');
if ($basePath === '/') {
    $basePath = '';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#173b32">
    <title>Sewa Alat Camping</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/app.css">
</head>
<body>
    <div class="page-shell">
        <aside class="sidebar" id="sidebar">
            <a class="brand" href="#" aria-label="Sewa Alat Camping">
                <span class="brand-mark" aria-hidden="true">⌁</span>
                <span><strong>Rimba</strong><small>SEWA ALAT CAMPING</small></span>
            </a>
            <div class="staff-card">
                <div class="avatar" aria-hidden="true">P</div>
                <div><span class="eyebrow">RUANG PEGAWAI</span><strong id="staff-name">Memuat...</strong></div>
            </div>
            <nav class="main-nav" aria-label="Navigasi utama">
                <span class="nav-caption">OPERASIONAL</span>
                <button class="nav-link active" type="button" data-view="rentals"><span>▤</span> Penyewaan</button>
                <button class="nav-link" type="button" data-view="returns"><span>↩</span> Pengembalian</button>
                <button class="nav-link" type="button" data-view="equipment"><span>▦</span> Inventaris</button>
                <button class="nav-link" type="button" data-view="history"><span>◷</span> Riwayat penyewa</button>
                <span class="nav-caption nav-caption-spaced">ASISTEN</span>
                <button class="nav-link" type="button" data-view="ai"><span>✦</span> Rekomendasi AI</button>
            </nav>
            <div class="sidebar-bottom">
                <div class="sidebar-note"><span class="note-dot"></span> Stok selalu dicek berdasarkan tanggal sewa</div>
                <button class="logout-button" id="logout-button" type="button">Keluar <span>↗</span></button>
            </div>
        </aside>

        <main class="main-area">
            <header class="topbar">
                <button class="mobile-menu" id="mobile-menu" type="button" aria-label="Buka navigasi">☰</button>
                <div><span class="eyebrow" id="today-label">OPERASIONAL CAMPING</span><h1 id="page-title">Penyewaan</h1></div>
                <div class="topbar-mark"><span class="status-pulse"></span> Sistem aktif</div>
            </header>

            <div class="toast" id="toast" role="status" aria-live="polite"></div>
            <section class="view-panel" id="view-rentals">
                <div class="section-intro">
                    <div><span class="eyebrow">CATAT TRANSAKSI</span><h2>Buat penyewaan</h2><p>Pilih tanggal untuk melihat stok yang benar-benar tersedia selama periode sewa.</p></div>
                    <div class="intro-icon" aria-hidden="true">⌂</div>
                </div>
                <form id="rental-form" class="panel-card">
                    <div class="form-section-title"><span class="step-number">01</span><div><h3>Jadwal penyewaan</h3><p>Tanggal sewa dan tanggal kembali</p></div></div>
                    <div class="form-grid two-col">
                        <label>Tanggal sewa<input type="date" name="start_date" id="rental-start" required></label>
                        <label>Tanggal pengembalian<input type="date" name="due_date" id="rental-due" required></label>
                    </div>
                    <div class="form-section-title section-divide"><span class="step-number">02</span><div><h3>Pilih peralatan</h3><p>Jumlah yang disewakan tidak boleh melebihi stok tersedia</p></div><button class="button button-quiet button-small" type="button" data-open-ai>Butuh saran AI? <span>✦</span></button></div>
                    <div id="availability-list" class="availability-list"><div class="empty-state compact">Pilih tanggal untuk memeriksa ketersediaan.</div></div>
                    <div class="form-section-title section-divide"><span class="step-number">03</span><div><h3>Data penyewa</h3><p>Nomor telepon digunakan untuk mencari riwayat sewa</p></div></div>
                    <div class="form-grid two-col">
                        <label>Nama penyewa<input type="text" name="renter_name" maxlength="120" autocomplete="name" placeholder="Nama lengkap" required></label>
                        <label>Nomor telepon<input type="tel" name="phone" maxlength="24" autocomplete="tel" placeholder="Contoh: 081234567890" required></label>
                    </div>
                    <div class="form-footer"><span class="subtle-copy">Stok akan diperiksa ulang saat penyewaan disimpan.</span><button class="button button-primary" type="submit">Simpan penyewaan <span>→</span></button></div>
                </form>
            </section>

            <section class="view-panel hidden" id="view-equipment">
                <div class="section-intro">
                    <div><span class="eyebrow">PERLENGKAPAN TOKO</span><h2>Inventaris</h2><p>Kelola nama, jenis, jumlah stok, dan kapasitas peralatan.</p></div>
                    <div class="intro-icon" aria-hidden="true">▦</div>
                </div>
                <div class="content-grid inventory-grid">
                    <div class="panel-card">
                        <div class="panel-heading"><div><h3>Daftar peralatan</h3><p id="equipment-count">Inventaris toko</p></div><button class="button button-quiet button-small" id="refresh-equipment" type="button">Muat ulang ↻</button></div>
                        <div class="table-wrap"><table><thead><tr><th>Peralatan</th><th>Jenis</th><th>Kapasitas</th><th>Stok</th><th></th></tr></thead><tbody id="equipment-rows"></tbody></table></div>
                    </div>
                    <form id="equipment-form" class="panel-card equipment-form">
                        <div class="panel-heading"><div><span class="eyebrow">FORM INVENTARIS</span><h3 id="equipment-form-title">Tambah peralatan</h3></div></div>
                        <input type="hidden" name="id">
                        <label>Nama peralatan<input type="text" name="name" maxlength="120" placeholder="Contoh: Tenda dome" required></label>
                        <label>Jenis peralatan<input type="text" name="type" maxlength="80" placeholder="Contoh: Tenda" required></label>
                        <label>Kapasitas <span class="optional">(opsional)</span><input type="text" name="capacity" maxlength="100" placeholder="Contoh: 4 orang"></label>
                        <label>Jumlah stok<input type="number" name="stock" min="0" max="1000000" step="1" value="0" required></label>
                        <div class="form-footer"><button class="button button-quiet" id="equipment-reset" type="button">Batal</button><button class="button button-primary" type="submit">Simpan</button></div>
                    </form>
                </div>
            </section>

            <section class="view-panel hidden" id="view-returns">
                <div class="section-intro">
                    <div><span class="eyebrow">PEMANTAUAN SEWA</span><h2>Pengembalian</h2><p>Pantau barang yang masih disewa. Penyewaan terlambat akan muncul lebih dahulu.</p></div>
                    <div class="intro-icon" aria-hidden="true">↩</div>
                </div>
                <div class="panel-card"><div class="panel-heading"><div><h3>Daftar pengembalian</h3><p>Pesanan dibatalkan dan sudah dikembalikan tidak ditampilkan.</p></div><button class="button button-quiet button-small" id="refresh-returns" type="button">Muat ulang ↻</button></div><div id="return-list" class="return-list"></div></div>
            </section>

            <section class="view-panel hidden" id="view-history">
                <div class="section-intro">
                    <div><span class="eyebrow">DATA PENYEWA</span><h2>Riwayat penyewa</h2><p>Cari semua penyewaan menggunakan nomor telepon penyewa.</p></div>
                    <div class="intro-icon" aria-hidden="true">◷</div>
                </div>
                <form id="history-form" class="search-panel panel-card"><label class="search-field">Nomor telepon penyewa<input type="tel" name="phone" placeholder="Masukkan nomor telepon" required></label><button class="button button-primary" type="submit">Cari riwayat <span>⌕</span></button></form>
                <div id="history-results"></div>
            </section>

            <section class="view-panel hidden" id="view-ai">
                <div class="section-intro">
                    <div><span class="eyebrow">OMNIROUTE · ASISTEN PERLENGKAPAN</span><h2>Rekomendasi peralatan</h2><p>AI memilih dari inventaris yang tersimpan dan tersedia pada tanggal pilihan. Tambahkan stok aktual di Inventaris jika katalog masih kosong.</p></div>
                    <div class="intro-icon ai-icon" aria-hidden="true">✦</div>
                </div>
                <form id="ai-form" class="panel-card ai-form">
                    <label>Cerita atau kebutuhan pelanggan<textarea name="story" minlength="10" maxlength="2000" rows="4" placeholder="Contoh: Camping tiga hari dua malam untuk dua orang. Perkiraan cuaca hujan." required></textarea></label>
                    <div class="form-grid two-col">
                        <label>Tanggal sewa<input type="date" name="start_date" id="ai-start" required></label>
                        <label>Tanggal pengembalian<input type="date" name="due_date" id="ai-due" required></label>
                    </div>
                    <div class="form-footer"><span class="subtle-copy">AI tidak menilai keamanan atau memberi navigasi rute.</span><button class="button button-primary" type="submit" id="ai-submit"><span>✦</span> Buat rekomendasi</button></div>
                </form>
                <div id="ai-results"></div>
                <div class="manual-note"><span>↗</span><div><strong>AI tidak tersedia?</strong><p>Anda tetap dapat memilih peralatan secara manual di halaman Penyewaan.</p></div><button class="text-button" type="button" data-open-rentals>Buka penyewaan</button></div>
            </section>

            <footer class="page-footer"><span>Rimba <span class="footer-divider">·</span> Operasional penyewaan alat camping</span><span>Inventaris · Penyewaan · Pengembalian</span></footer>
        </main>
    </div>

    <section class="login-overlay" id="login-overlay" aria-labelledby="login-title">
        <form class="login-card" id="login-form">
            <a class="brand login-brand" href="#"><span class="brand-mark" aria-hidden="true">⌁</span><span><strong>Rimba</strong><small>SEWA ALAT CAMPING</small></span></a>
            <span class="eyebrow">AKSES PEGAWAI</span>
            <h1 id="login-title">Selamat datang</h1>
            <p>Masuk untuk mengelola inventaris dan penyewaan toko.</p>
            <div class="login-error" id="login-error" role="alert"></div>
            <div class="demo-login-row"><button class="text-button" id="fill-demo-employee" type="button">Isi username pegawai</button><span>Masukkan password lokal Anda</span></div>
            <label>Username<input name="username" autocomplete="username" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button button-primary login-submit" type="submit">Masuk ke aplikasi <span>→</span></button>
            <span class="login-footnote">Akses ini khusus untuk pegawai.</span>
        </form>
    </section>
    <script>window.APP_BASE_PATH = <?= json_encode($basePath, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script src="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/assets/app.js" defer></script>
</body>
</html>
