<?php
require __DIR__ . '/config.php';
require_login();

$errors = [];
$flash = $_SESSION['stock_flash'] ?? '';
unset($_SESSION['stock_flash']);

$typeLabels = [
    'in'     => 'Stok Masuk',
    'out'    => 'Stok Keluar',
    'adjust' => 'Opname / Set Stok',
    'sale'   => 'Penjualan',
];

$products = db()->query(
    'SELECT id, sku, name, stock FROM products ORDER BY name ASC'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Sesi tidak valid, silakan muat ulang halaman.';
    } else {
        $productId = (int)($_POST['product_id'] ?? 0);
        $movementType = (string)($_POST['movement_type'] ?? '');
        $qtyRaw = trim((string)($_POST['qty'] ?? ''));
        $note = trim((string)($_POST['note'] ?? ''));

        if ($productId <= 0) {
            $errors[] = 'Pilih produk terlebih dahulu.';
        }
        if (!in_array($movementType, ['in', 'out', 'adjust'], true)) {
            $errors[] = 'Jenis pergerakan stok tidak valid.';
        }
        if (!preg_match('/^\d+$/', $qtyRaw)) {
            $errors[] = 'Jumlah harus berupa bilangan bulat tidak negatif.';
        } elseif ($movementType !== 'adjust' && (int)$qtyRaw <= 0) {
            $errors[] = 'Jumlah stok masuk/keluar minimal 1.';
        }
        if (mb_strlen($note) > 255) {
            $errors[] = 'Catatan maksimal 255 karakter.';
        }

        if (!$errors) {
            $qty = (int)$qtyRaw;
            $pdo = db();
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ? FOR UPDATE');
                $stmt->execute([$productId]);
                $product = $stmt->fetch();
                if (!$product) {
                    throw new RuntimeException('Produk tidak ditemukan.');
                }

                $before = (int)$product['stock'];
                if ($movementType === 'in') {
                    $after = $before + $qty;
                    $delta = $qty;
                } elseif ($movementType === 'out') {
                    if ($before < $qty) {
                        throw new RuntimeException('Stok tidak cukup. Stok saat ini: ' . $before);
                    }
                    $after = $before - $qty;
                    $delta = -$qty;
                } else {
                    $after = $qty;
                    $delta = $after - $before;
                }

                $pdo->prepare('UPDATE products SET stock = ? WHERE id = ?')->execute([$after, $productId]);
                $pdo->prepare(
                    'INSERT INTO stock_movements (product_id, user_id, movement_type, qty_change, stock_before, stock_after, note)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $productId,
                    isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
                    $movementType,
                    $delta,
                    $before,
                    $after,
                    $note !== '' ? $note : null,
                ]);

                $pdo->commit();
                $_SESSION['stock_flash'] = 'Stok "' . $product['name'] . '" berhasil diperbarui (' . $before . ' → ' . $after . ').';
                redirect('stock.php');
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

$filterProduct = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;
if ($filterProduct > 0) {
    $stmt = db()->prepare(
        'SELECT sm.*, p.sku, p.name AS product_name, u.name AS user_name
           FROM stock_movements sm
           JOIN products p ON p.id = sm.product_id
           LEFT JOIN users u ON u.id = sm.user_id
          WHERE sm.product_id = ?
          ORDER BY sm.created_at DESC, sm.id DESC
          LIMIT 100'
    );
    $stmt->execute([$filterProduct]);
    $movements = $stmt->fetchAll();
} else {
    $movements = db()->query(
        'SELECT sm.*, p.sku, p.name AS product_name, u.name AS user_name
           FROM stock_movements sm
           JOIN products p ON p.id = sm.product_id
           LEFT JOIN users u ON u.id = sm.user_id
          ORDER BY sm.created_at DESC, sm.id DESC
          LIMIT 100'
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#1e3a8a">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="icons/icon.svg" type="image/svg+xml">
    <title>POS - Riwayat Stok</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 1180px; margin: 32px auto; padding: 0 16px; }
        .layout { display: grid; grid-template-columns: 320px 1fr; gap: 20px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        h1, h2 { margin-top: 0; }
        label { display: block; font-weight: 600; margin: 12px 0 6px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; background: #fff; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 14px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; width: 100%; margin-top: 16px; }
        .btn-cancel { background: #e5e7eb; color: #374151; }
        .alert { background: #dcfce7; color: #166534; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors { background: #fee2e2; color: #b91c1c; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors p { margin: 4px 0; }
        .filter-bar { display: flex; gap: 8px; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
        .filter-bar select { width: auto; min-width: 220px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid #e5e7eb; font-size: 14px; }
        th { background: #f9fafb; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .badge-in { background: #dcfce7; color: #166534; }
        .badge-out, .badge-sale { background: #fee2e2; color: #991b1b; }
        .badge-adjust { background: #fef3c7; color: #92400e; }
        @media (max-width: 860px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <h1>Riwayat &amp; Mutasi Stok</h1>
    <?php if ($flash): ?><div class="alert"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($errors): ?>
        <div class="errors">
            <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="layout">
        <section class="card">
            <h2>Catat Mutasi Stok</h2>
            <?php if (!$products): ?>
                <p>Belum ada produk. Tambahkan produk di halaman <a href="pos.php">Produk</a> terlebih dahulu.</p>
            <?php else: ?>
            <form method="post" action="stock.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                <label for="product_id">Produk</label>
                <select id="product_id" name="product_id" required>
                    <option value="">-- Pilih Produk --</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int)$p['id'] ?>">
                            <?= e($p['sku'] . ' - ' . $p['name'] . ' (Stok: ' . (int)$p['stock'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="movement_type">Jenis</label>
                <select id="movement_type" name="movement_type" required>
                    <option value="in">Stok Masuk (+)</option>
                    <option value="out">Stok Keluar (-)</option>
                    <option value="adjust">Opname / Set Stok Akhir</option>
                </select>

                <label for="qty" id="qtyLabel">Jumlah</label>
                <input id="qty" name="qty" type="number" min="0" step="1" required>

                <label for="note">Catatan (opsional)</label>
                <input id="note" name="note" maxlength="255" placeholder="Misal: Restock dari supplier">

                <button type="submit" class="btn btn-primary">Simpan Mutasi</button>
            </form>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Riwayat Pergerakan (100 terbaru)</h2>
            <form method="get" action="stock.php" class="filter-bar">
                <label for="filterProduct" style="margin:0;">Filter:</label>
                <select id="filterProduct" name="product_id" onchange="this.form.submit()">
                    <option value="0">Semua Produk</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= $filterProduct === (int)$p['id'] ? 'selected' : '' ?>>
                            <?= e($p['sku'] . ' - ' . $p['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($filterProduct > 0): ?>
                    <a href="stock.php" class="btn btn-cancel">Reset</a>
                <?php endif; ?>
            </form>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Produk</th>
                            <th>Jenis</th>
                            <th>Perubahan</th>
                            <th>Stok</th>
                            <th>Catatan</th>
                            <th>User</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$movements): ?>
                        <tr><td colspan="7">Belum ada riwayat pergerakan stok.</td></tr>
                    <?php else: ?>
                        <?php foreach ($movements as $m): ?>
                        <?php
                            $change = (int)$m['qty_change'];
                            $changeText = ($change > 0 ? '+' : '') . $change;
                            $badgeClass = 'badge-' . $m['movement_type'];
                        ?>
                        <tr>
                            <td><?= e($m['created_at']) ?></td>
                            <td><?= e($m['product_name']) ?><br><small style="color:#6b7280;"><?= e($m['sku']) ?></small></td>
                            <td><span class="badge <?= e($badgeClass) ?>"><?= e($typeLabels[$m['movement_type']] ?? $m['movement_type']) ?></span></td>
                            <td><strong><?= e($changeText) ?></strong></td>
                            <td><?= (int)$m['stock_before'] ?> → <?= (int)$m['stock_after'] ?></td>
                            <td><?= e((string)($m['note'] ?? '-')) ?></td>
                            <td><?= e((string)($m['user_name'] ?? '-')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
<script>
const movementType = document.getElementById('movement_type');
const qtyLabel = document.getElementById('qtyLabel');
if (movementType && qtyLabel) {
    movementType.addEventListener('change', () => {
        qtyLabel.textContent = movementType.value === 'adjust' ? 'Stok Akhir Baru' : 'Jumlah';
    });
}
</script>
</body>
</html>
