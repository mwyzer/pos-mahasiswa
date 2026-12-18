<?php
require __DIR__ . '/config.php';
require_login();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="icons/icon.svg" type="image/svg+xml">
    <title>Dashboard</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; color: #111827; }
        main { max-width: 960px; margin: 40px auto; padding: 0 16px; }
        .welcome { background: #fff; padding: 28px; border-radius: 12px; box-shadow: 0 4px 14px rgba(0,0,0,.06); margin-bottom: 20px; }
        .welcome h2 { margin: 0 0 8px; }
        .welcome p { margin: 0; color: #4b5563; }
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .menu-card { background: #fff; padding: 20px; border-radius: 12px; text-decoration: none; color: inherit; box-shadow: 0 4px 14px rgba(0,0,0,.06); border: 1px solid #e5e7eb; display: block; }
        .menu-card:hover { border-color: #2563eb; }
        .menu-card h3 { margin: 0 0 6px; color: #1e3a8a; }
        .menu-card p { margin: 0; color: #6b7280; font-size: 14px; }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <section class="welcome">
        <h2>Halo, <?= e($_SESSION['user_name']) ?> 👋</h2>
        <p>Anda berhasil login. Pilih modul POS di bawah untuk mulai mengelola toko.</p>
    </section>

    <section class="menu-grid">
        <a class="menu-card" href="categories.php">
            <h3>Kategori Produk</h3>
            <p>Kelompokkan produk agar lebih mudah dicari dan difilter.</p>
        </a>
        <a class="menu-card" href="pos.php">
            <h3>Kelola Produk</h3>
            <p>Tambah, ubah, hapus, dan filter produk berdasarkan kategori.</p>
        </a>
        <a class="menu-card" href="sales.php">
            <h3>Transaksi Kasir</h3>
            <p>Input penjualan multi-item, hitung kembalian, dan cetak struk.</p>
        </a>
        <a class="menu-card" href="stock.php">
            <h3>Riwayat Stok</h3>
            <p>Catat stok masuk, stok keluar, opname, dan pantau mutasi.</p>
        </a>
        <a class="menu-card" href="reports.php">
            <h3>Laporan Penjualan</h3>
            <p>Lihat omzet, rekap harian, metode bayar, dan produk terlaris.</p>
        </a>
    </section>
</main>
</body>
</html>
