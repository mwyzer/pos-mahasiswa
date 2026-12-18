<?php
require __DIR__ . '/config.php';
require_login();

$saleId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($saleId <= 0) {
    redirect('sales.php');
}

$stmt = db()->prepare(
    'SELECT s.*, u.name AS cashier_name
       FROM sales s
       LEFT JOIN users u ON u.id = s.user_id
      WHERE s.id = ?
      LIMIT 1'
);
$stmt->execute([$saleId]);
$sale = $stmt->fetch();

if (!$sale) {
    redirect('sales.php');
}

$itemStmt = db()->prepare(
    'SELECT product_sku, product_name, unit_price, qty, subtotal
       FROM sale_items
      WHERE sale_id = ?
      ORDER BY id ASC'
);
$itemStmt->execute([$saleId]);
$items = $itemStmt->fetchAll();

$flash = $_SESSION['sales_flash'] ?? '';
unset($_SESSION['sales_flash']);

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
    <title>Struk <?= e($sale['invoice_no']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 680px; margin: 32px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; padding: 24px; box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        .alert { background: #dcfce7; color: #166534; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .receipt-header { text-align: center; border-bottom: 1px dashed #9ca3af; padding-bottom: 16px; margin-bottom: 16px; }
        .receipt-header h1 { margin: 0 0 6px; font-size: 22px; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; font-size: 14px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin: 12px 0; }
        th, td { text-align: left; padding: 10px 6px; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        th.num, td.num { text-align: right; }
        .totals { margin-top: 14px; border-top: 1px dashed #9ca3af; padding-top: 12px; }
        .totals-row { display: flex; justify-content: space-between; margin: 6px 0; }
        .totals-row.grand { font-weight: 700; font-size: 18px; color: #1e3a8a; }
        .actions { display: flex; gap: 10px; margin-top: 20px; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 16px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-secondary { background: #e5e7eb; color: #111827; }
        @media print {
            nav, .no-print { display: none !important; }
            body { background: #fff; }
            main { margin: 0; max-width: 100%; padding: 0; }
            .card { box-shadow: none; padding: 12px; }
        }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <?php if ($flash): ?><div class="alert no-print"><?= e($flash) ?></div><?php endif; ?>

    <section class="card">
        <div class="receipt-header">
            <h1><?= e(APP_NAME) ?></h1>
            <div>Struk Penjualan</div>
        </div>

        <div class="meta">
            <div><strong>Invoice:</strong> <?= e($sale['invoice_no']) ?></div>
            <div><strong>Tanggal:</strong> <?= e($sale['created_at']) ?></div>
            <div><strong>Kasir:</strong> <?= e((string)($sale['cashier_name'] ?? '-')) ?></div>
            <div><strong>Pelanggan:</strong> <?= e((string)($sale['customer_name'] ?? 'Umum')) ?></div>
            <div><strong>Pembayaran:</strong> <?= e($methodLabels[$sale['payment_method']] ?? $sale['payment_method']) ?></div>
            <?php if (!empty($sale['notes'])): ?>
                <div><strong>Catatan:</strong> <?= e($sale['notes']) ?></div>
            <?php endif; ?>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Produk</th>
                    <th class="num">Harga</th>
                    <th class="num">Qty</th>
                    <th class="num">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr>
                    <td><?= e($item['product_name']) ?><br><small style="color:#6b7280;"><?= e($item['product_sku']) ?></small></td>
                    <td class="num">Rp <?= number_format((float)$item['unit_price'], 0, ',', '.') ?></td>
                    <td class="num"><?= (int)$item['qty'] ?></td>
                    <td class="num">Rp <?= number_format((float)$item['subtotal'], 0, ',', '.') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="totals">
            <div class="totals-row grand">
                <span>Total</span>
                <span>Rp <?= number_format((float)$sale['total_amount'], 0, ',', '.') ?></span>
            </div>
            <div class="totals-row">
                <span>Dibayar</span>
                <span>Rp <?= number_format((float)$sale['paid_amount'], 0, ',', '.') ?></span>
            </div>
            <div class="totals-row">
                <span>Kembalian</span>
                <span>Rp <?= number_format((float)$sale['change_amount'], 0, ',', '.') ?></span>
            </div>
        </div>

        <div class="actions no-print">
            <button type="button" class="btn btn-primary" onclick="window.print()">Cetak Struk</button>
            <a href="sales.php" class="btn btn-secondary">Kembali ke Kasir</a>
        </div>
    </section>
</main>
</body>
</html>
