<?php
require __DIR__ . '/config.php';
require_login();

$defaultFrom = date('Y-m-01');
$defaultTo = date('Y-m-d');

$from = isset($_GET['from']) ? trim((string)$_GET['from']) : $defaultFrom;
$to = isset($_GET['to']) ? trim((string)$_GET['to']) : $defaultTo;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = $defaultFrom;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = $defaultTo;
}
if ($from > $to) {
    [$from, $to] = [$to, $from];
}

$fromDt = $from . ' 00:00:00';
$toDt = $to . ' 23:59:59';

$summaryStmt = db()->prepare(
    'SELECT COUNT(*) AS total_tx,
            COALESCE(SUM(total_amount), 0) AS total_revenue,
            COALESCE(AVG(total_amount), 0) AS avg_tx
       FROM sales
      WHERE created_at BETWEEN ? AND ?'
);
$summaryStmt->execute([$fromDt, $toDt]);
$summary = $summaryStmt->fetch() ?: ['total_tx' => 0, 'total_revenue' => 0, 'avg_tx' => 0];

$itemsQtyStmt = db()->prepare(
    'SELECT COALESCE(SUM(si.qty), 0) AS total_items
       FROM sale_items si
       JOIN sales s ON s.id = si.sale_id
      WHERE s.created_at BETWEEN ? AND ?'
);
$itemsQtyStmt->execute([$fromDt, $toDt]);
$totalItems = (int)($itemsQtyStmt->fetchColumn() ?: 0);

$dailyStmt = db()->prepare(
    'SELECT DATE(created_at) AS sale_date,
            COUNT(*) AS tx_count,
            SUM(total_amount) AS revenue
       FROM sales
      WHERE created_at BETWEEN ? AND ?
      GROUP BY DATE(created_at)
      ORDER BY sale_date DESC'
);
$dailyStmt->execute([$fromDt, $toDt]);
$dailyRows = $dailyStmt->fetchAll();

$topStmt = db()->prepare(
    'SELECT si.product_sku,
            si.product_name,
            SUM(si.qty) AS total_qty,
            SUM(si.subtotal) AS total_sales
       FROM sale_items si
       JOIN sales s ON s.id = si.sale_id
      WHERE s.created_at BETWEEN ? AND ?
      GROUP BY si.product_sku, si.product_name
      ORDER BY total_qty DESC, total_sales DESC
      LIMIT 10'
);
$topStmt->execute([$fromDt, $toDt]);
$topProducts = $topStmt->fetchAll();

$paymentStmt = db()->prepare(
    'SELECT payment_method,
            COUNT(*) AS tx_count,
            SUM(total_amount) AS revenue
       FROM sales
      WHERE created_at BETWEEN ? AND ?
      GROUP BY payment_method
      ORDER BY revenue DESC'
);
$paymentStmt->execute([$fromDt, $toDt]);
$paymentRows = $paymentStmt->fetchAll();

$methodLabels = [
    'tunai'    => 'Tunai',
    'qris'     => 'QRIS',
    'transfer' => 'Transfer Bank',
    'kartu'    => 'Kartu Debit/Kredit',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="icons/icon.svg" type="image/svg+xml">
    <title>POS - Laporan Penjualan</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 1180px; margin: 32px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); margin-bottom: 20px; }
        h1, h2 { margin-top: 0; }
        .filter-form { display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; }
        .filter-form label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 14px; }
        .filter-form input { padding: 9px 10px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 16px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-secondary { background: #e5e7eb; color: #111827; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stat-card { background: #fff; border-radius: 12px; padding: 18px 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        .stat-label { color: #6b7280; font-size: 13px; margin-bottom: 6px; }
        .stat-value { font-size: 24px; font-weight: 700; color: #1e3a8a; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 11px 10px; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        th { background: #f9fafb; }
        th.num, td.num { text-align: right; }
        @media (max-width: 820px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <h1>Laporan Penjualan</h1>

    <section class="card">
        <form method="get" action="reports.php" class="filter-form">
            <div>
                <label for="from">Dari Tanggal</label>
                <input id="from" name="from" type="date" value="<?= e($from) ?>" required>
            </div>
            <div>
                <label for="to">Sampai Tanggal</label>
                <input id="to" name="to" type="date" value="<?= e($to) ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Tampilkan</button>
            <a href="reports.php" class="btn btn-secondary">Bulan Ini</a>
        </form>
    </section>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-label">Total Transaksi</div>
            <div class="stat-value"><?= (int)$summary['total_tx'] ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Omzet</div>
            <div class="stat-value">Rp <?= number_format((float)$summary['total_revenue'], 0, ',', '.') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Item Terjual</div>
            <div class="stat-value"><?= $totalItems ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Rata-rata per Transaksi</div>
            <div class="stat-value">Rp <?= number_format((float)$summary['avg_tx'], 0, ',', '.') ?></div>
        </div>
    </section>

    <div class="grid-2">
        <section class="card">
            <h2>Rekap Harian</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th class="num">Transaksi</th>
                            <th class="num">Omzet</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$dailyRows): ?>
                        <tr><td colspan="3">Tidak ada transaksi pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($dailyRows as $row): ?>
                        <tr>
                            <td><?= e($row['sale_date']) ?></td>
                            <td class="num"><?= (int)$row['tx_count'] ?></td>
                            <td class="num">Rp <?= number_format((float)$row['revenue'], 0, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card">
            <h2>Metode Pembayaran</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Metode</th>
                            <th class="num">Transaksi</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$paymentRows): ?>
                        <tr><td colspan="3">Tidak ada data pada periode ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($paymentRows as $row): ?>
                        <tr>
                            <td><?= e($methodLabels[$row['payment_method']] ?? $row['payment_method']) ?></td>
                            <td class="num"><?= (int)$row['tx_count'] ?></td>
                            <td class="num">Rp <?= number_format((float)$row['revenue'], 0, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="card">
        <h2>Produk Terlaris (Top 10)</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Produk</th>
                        <th class="num">Qty Terjual</th>
                        <th class="num">Total Penjualan</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$topProducts): ?>
                    <tr><td colspan="4">Tidak ada produk terjual pada periode ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($topProducts as $item): ?>
                    <tr>
                        <td><?= e($item['product_sku']) ?></td>
                        <td><?= e($item['product_name']) ?></td>
                        <td class="num"><?= (int)$item['total_qty'] ?></td>
                        <td class="num">Rp <?= number_format((float)$item['total_sales'], 0, ',', '.') ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
