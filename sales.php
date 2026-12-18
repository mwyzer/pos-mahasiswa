<?php
require __DIR__ . '/config.php';
require_login();

$errors = [];
$flash = $_SESSION['sales_flash'] ?? '';
unset($_SESSION['sales_flash']);

$allowedMethods = ['tunai', 'qris', 'transfer', 'kartu'];
$methodLabels = [
    'tunai'    => 'Tunai',
    'qris'     => 'QRIS',
    'transfer' => 'Transfer Bank',
    'kartu'    => 'Kartu Debit/Kredit',
];

$products = db()->query(
    'SELECT id, sku, name, price, stock FROM products ORDER BY name ASC'
)->fetchAll();

$productMap = [];
foreach ($products as $p) {
    $productMap[(int)$p['id']] = $p;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Sesi tidak valid, silakan muat ulang halaman.';
    } else {
        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $paymentMethod = (string)($_POST['payment_method'] ?? 'tunai');
        $paidRaw = str_replace(',', '.', trim((string)($_POST['paid_amount'] ?? '')));
        $notes = trim((string)($_POST['notes'] ?? ''));
        $productIds = $_POST['product_id'] ?? [];
        $qtys = $_POST['qty'] ?? [];

        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $errors[] = 'Metode pembayaran tidak valid.';
        }
        if (mb_strlen($customerName) > 120) {
            $errors[] = 'Nama pelanggan maksimal 120 karakter.';
        }
        if (mb_strlen($notes) > 255) {
            $errors[] = 'Catatan maksimal 255 karakter.';
        }
        if (!is_array($productIds) || !is_array($qtys)) {
            $errors[] = 'Data item transaksi tidak valid.';
        }

        // Gabungkan qty jika produk yang sama dipilih lebih dari sekali.
        $cartQty = [];
        if (!$errors) {
            $count = count($productIds);
            for ($i = 0; $i < $count; $i++) {
                $pid = (int)($productIds[$i] ?? 0);
                $qtyRaw = trim((string)($qtys[$i] ?? ''));
                if ($pid <= 0 && ($qtyRaw === '' || $qtyRaw === '0')) {
                    continue;
                }
                if ($pid <= 0 || !preg_match('/^\d+$/', $qtyRaw) || (int)$qtyRaw <= 0) {
                    $errors[] = 'Pastikan setiap baris item memiliki produk dan jumlah minimal 1.';
                    break;
                }
                $cartQty[$pid] = ($cartQty[$pid] ?? 0) + (int)$qtyRaw;
            }
        }

        if (!$errors && !$cartQty) {
            $errors[] = 'Tambahkan minimal 1 produk ke transaksi.';
        }

        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();

                $totalAmount = 0.0;
                $itemsToSave = [];

                $lockStmt = $pdo->prepare(
                    'SELECT id, sku, name, price, stock FROM products WHERE id = ? FOR UPDATE'
                );

                foreach ($cartQty as $pid => $qty) {
                    $lockStmt->execute([$pid]);
                    $product = $lockStmt->fetch();
                    if (!$product) {
                        throw new RuntimeException('Produk dengan ID ' . $pid . ' tidak ditemukan.');
                    }
                    $stockBefore = (int)$product['stock'];
                    if ($stockBefore < $qty) {
                        throw new RuntimeException(
                            'Stok tidak cukup untuk "' . $product['name'] . '" (tersedia: ' . $stockBefore . ', diminta: ' . $qty . ').'
                        );
                    }
                    $unitPrice = (float)$product['price'];
                    $subtotal = $unitPrice * $qty;
                    $totalAmount += $subtotal;

                    $itemsToSave[] = [
                        'product_id'   => (int)$product['id'],
                        'product_sku'  => $product['sku'],
                        'product_name' => $product['name'],
                        'unit_price'   => $unitPrice,
                        'qty'          => $qty,
                        'subtotal'     => $subtotal,
                        'stock_before' => $stockBefore,
                        'stock_after'  => $stockBefore - $qty,
                    ];
                }

                if ($paymentMethod === 'tunai') {
                    if ($paidRaw === '' || !is_numeric($paidRaw)) {
                        throw new RuntimeException('Nominal uang dibayar wajib diisi untuk pembayaran tunai.');
                    }
                    $paidAmount = (float)$paidRaw;
                    if ($paidAmount < $totalAmount) {
                        throw new RuntimeException('Uang dibayar kurang dari total transaksi.');
                    }
                } else {
                    $paidAmount = $totalAmount;
                }
                $changeAmount = max(0.0, $paidAmount - $totalAmount);

                $invoiceNo = 'INV-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
                $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

                $saleStmt = $pdo->prepare(
                    'INSERT INTO sales (invoice_no, user_id, customer_name, payment_method, total_amount, paid_amount, change_amount, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $saleStmt->execute([
                    $invoiceNo,
                    $userId,
                    $customerName !== '' ? $customerName : null,
                    $paymentMethod,
                    $totalAmount,
                    $paidAmount,
                    $changeAmount,
                    $notes !== '' ? $notes : null,
                ]);
                $saleId = (int)$pdo->lastInsertId();

                $itemStmt = $pdo->prepare(
                    'INSERT INTO sale_items (sale_id, product_id, product_sku, product_name, unit_price, qty, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $updateStockStmt = $pdo->prepare('UPDATE products SET stock = ? WHERE id = ?');
                $moveStmt = $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, user_id, movement_type, qty_change, stock_before, stock_after, note)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );

                foreach ($itemsToSave as $item) {
                    $itemStmt->execute([
                        $saleId,
                        $item['product_id'],
                        $item['product_sku'],
                        $item['product_name'],
                        $item['unit_price'],
                        $item['qty'],
                        $item['subtotal'],
                    ]);
                    $updateStockStmt->execute([$item['stock_after'], $item['product_id']]);
                    $moveStmt->execute([
                        $item['product_id'],
                        $userId,
                        'sale',
                        -$item['qty'],
                        $item['stock_before'],
                        $item['stock_after'],
                        'Penjualan ' . $invoiceNo,
                    ]);
                }

                $pdo->commit();
                $_SESSION['sales_flash'] = 'Transaksi ' . $invoiceNo . ' berhasil disimpan.';
                redirect('sale-detail.php?id=' . $saleId);
            } catch (RuntimeException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $e->getMessage();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
    }
}

$recentSales = db()->query(
    'SELECT s.id, s.invoice_no, s.customer_name, s.payment_method, s.total_amount, s.created_at, u.name AS cashier_name
       FROM sales s
       LEFT JOIN users u ON u.id = s.user_id
      ORDER BY s.created_at DESC
      LIMIT 20'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="icons/icon.svg" type="image/svg+xml">
    <title>POS - Transaksi Kasir</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 1180px; margin: 32px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); margin-bottom: 20px; }
        h1, h2 { margin-top: 0; }
        label { display: block; font-weight: 600; margin: 10px 0 6px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; background: #fff; }
        .grid-2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
        .item-row { display: grid; grid-template-columns: 1fr 100px 150px 80px; gap: 10px; align-items: center; margin-bottom: 10px; }
        .summary-box { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px; padding: 16px; margin-top: 16px; }
        .summary-line { display: flex; justify-content: space-between; font-size: 16px; margin: 6px 0; }
        .summary-total { font-size: 22px; font-weight: 700; color: #1e3a8a; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 14px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-secondary { background: #e5e7eb; color: #111827; }
        .btn-delete { background: #fee2e2; color: #b91c1c; }
        .btn-view { background: #dbeafe; color: #1d4ed8; padding: 6px 12px; }
        .alert { background: #dcfce7; color: #166534; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors { background: #fee2e2; color: #b91c1c; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors p { margin: 4px 0; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #eef2ff; color: #3730a3; font-size: 12px; }
        .subtotal { font-weight: 600; text-align: right; }
        @media (max-width: 720px) {
            .grid-2 { grid-template-columns: 1fr; }
            .item-row { grid-template-columns: 1fr 90px; }
        }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <h1>Transaksi Kasir</h1>
    <?php if ($flash): ?><div class="alert"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($errors): ?>
        <div class="errors">
            <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>Transaksi Baru</h2>
        <?php if (!$products): ?>
            <p>Belum ada produk. Silakan tambahkan produk terlebih dahulu di halaman <a href="pos.php">Produk</a>.</p>
        <?php else: ?>
        <form method="post" action="sales.php" id="saleForm">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="grid-2">
                <div>
                    <label for="customer_name">Nama Pelanggan (opsional)</label>
                    <input id="customer_name" name="customer_name" maxlength="120" placeholder="Umum">
                </div>
                <div>
                    <label for="payment_method">Metode Pembayaran</label>
                    <select id="payment_method" name="payment_method">
                        <?php foreach ($methodLabels as $val => $lbl): ?>
                            <option value="<?= e($val) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <label style="margin-top:18px;">Item Belanja</label>
            <div id="itemsContainer">
                <div class="item-row">
                    <select name="product_id[]" class="product-select" required>
                        <option value="">-- Pilih Produk --</option>
                        <?php foreach ($products as $p): ?>
                            <option
                                value="<?= (int)$p['id'] ?>"
                                data-price="<?= e((string)$p['price']) ?>"
                                data-stock="<?= (int)$p['stock'] ?>"
                                <?= (int)$p['stock'] <= 0 ? 'disabled' : '' ?>
                            >
                                <?= e($p['sku'] . ' - ' . $p['name'] . ' (Rp ' . number_format((float)$p['price'], 0, ',', '.') . ' | Stok: ' . (int)$p['stock'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="number" name="qty[]" class="qty-input" min="1" step="1" value="1" required>
                    <div class="subtotal row-subtotal">Rp 0</div>
                    <button type="button" class="btn btn-delete remove-row">Hapus</button>
                </div>
            </div>
            <button type="button" class="btn btn-secondary" id="addRowBtn">+ Tambah Item</button>

            <div class="grid-2" style="margin-top:16px;">
                <div id="paidWrapper">
                    <label for="paid_amount">Uang Dibayar (Rp)</label>
                    <input id="paid_amount" name="paid_amount" type="number" min="0" step="100" value="0">
                </div>
                <div>
                    <label for="notes">Catatan (opsional)</label>
                    <input id="notes" name="notes" maxlength="255" placeholder="Catatan transaksi">
                </div>
            </div>

            <div class="summary-box">
                <div class="summary-line summary-total">
                    <span>Total</span>
                    <span id="totalDisplay">Rp 0</span>
                </div>
                <div class="summary-line" id="changeLine">
                    <span>Kembalian</span>
                    <span id="changeDisplay">Rp 0</span>
                </div>
            </div>

            <div style="margin-top:16px;">
                <button type="submit" class="btn btn-primary" style="width:100%;padding:12px;font-weight:700;">Simpan &amp; Cetak Struk</button>
            </div>
        </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Transaksi Terakhir</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No. Invoice</th>
                        <th>Tanggal</th>
                        <th>Kasir</th>
                        <th>Pelanggan</th>
                        <th>Metode</th>
                        <th>Total</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$recentSales): ?>
                    <tr><td colspan="7">Belum ada transaksi penjualan.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentSales as $sale): ?>
                    <tr>
                        <td><?= e($sale['invoice_no']) ?></td>
                        <td><?= e($sale['created_at']) ?></td>
                        <td><?= e((string)($sale['cashier_name'] ?? '-')) ?></td>
                        <td><?= e((string)($sale['customer_name'] ?? 'Umum')) ?></td>
                        <td><span class="badge"><?= e($methodLabels[$sale['payment_method']] ?? $sale['payment_method']) ?></span></td>
                        <td>Rp <?= number_format((float)$sale['total_amount'], 0, ',', '.') ?></td>
                        <td><a class="btn btn-view" href="sale-detail.php?id=<?= (int)$sale['id'] ?>">Detail</a></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php if ($products): ?>
<script>
const itemsContainer = document.getElementById('itemsContainer');
const addRowBtn = document.getElementById('addRowBtn');
const paymentMethod = document.getElementById('payment_method');
const paidWrapper = document.getElementById('paidWrapper');
const paidInput = document.getElementById('paid_amount');
const totalDisplay = document.getElementById('totalDisplay');
const changeLine = document.getElementById('changeLine');
const changeDisplay = document.getElementById('changeDisplay');

const rowTemplate = itemsContainer.querySelector('.item-row').cloneNode(true);

function formatRp(num) {
    return 'Rp ' + Math.round(num).toLocaleString('id-ID');
}

function recalc() {
    let total = 0;
    itemsContainer.querySelectorAll('.item-row').forEach(row => {
        const select = row.querySelector('.product-select');
        const qtyInput = row.querySelector('.qty-input');
        const opt = select.options[select.selectedIndex];
        const price = opt && opt.dataset.price ? parseFloat(opt.dataset.price) : 0;
        const qty = Math.max(0, parseInt(qtyInput.value || '0', 10));
        const sub = price * qty;
        row.querySelector('.row-subtotal').textContent = formatRp(sub);
        total += sub;
    });

    totalDisplay.textContent = formatRp(total);

    if (paymentMethod.value === 'tunai') {
        paidWrapper.style.display = '';
        changeLine.style.display = '';
        const paid = parseFloat(paidInput.value || '0');
        const change = paid - total;
        changeDisplay.textContent = change >= 0 ? formatRp(change) : 'Kurang ' + formatRp(Math.abs(change));
    } else {
        paidWrapper.style.display = 'none';
        changeLine.style.display = 'none';
    }
}

addRowBtn.addEventListener('click', () => {
    const newRow = rowTemplate.cloneNode(true);
    newRow.querySelector('.product-select').value = '';
    newRow.querySelector('.qty-input').value = '1';
    newRow.querySelector('.row-subtotal').textContent = 'Rp 0';
    itemsContainer.appendChild(newRow);
    recalc();
});

itemsContainer.addEventListener('click', e => {
    if (e.target.classList.contains('remove-row')) {
        const rows = itemsContainer.querySelectorAll('.item-row');
        if (rows.length > 1) {
            e.target.closest('.item-row').remove();
            recalc();
        }
    }
});

itemsContainer.addEventListener('change', recalc);
itemsContainer.addEventListener('input', recalc);
paymentMethod.addEventListener('change', recalc);
paidInput.addEventListener('input', recalc);
recalc();
</script>
<?php endif; ?>
</body>
</html>
