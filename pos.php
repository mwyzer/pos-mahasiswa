<?php
require __DIR__ . '/config.php';
require_login();

$errors = [];
$flash = $_SESSION['pos_flash'] ?? '';
unset($_SESSION['pos_flash']);

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$filterCategory = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$form = [
    'sku' => '',
    'name' => '',
    'category_id' => '',
    'price' => '',
    'stock' => '0',
];

if ($editId > 0) {
    $stmt = db()->prepare('SELECT sku, name, category_id, price, stock FROM products WHERE id = ?');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if ($row) {
        $form = [
            'sku' => $row['sku'],
            'name' => $row['name'],
            'category_id' => $row['category_id'] !== null ? (string)$row['category_id'] : '',
            'price' => $row['price'],
            'stock' => $row['stock'],
        ];
    } else {
        $editId = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Sesi tidak valid, silakan muat ulang halaman.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = db()->prepare('DELETE FROM products WHERE id = ?');
                $stmt->execute([$id]);
                $_SESSION['pos_flash'] = 'Produk berhasil dihapus.';
            }
            redirect('pos.php');
        }

        if ($action === 'create' || $action === 'update') {
            $form['sku'] = strtoupper(trim((string)($_POST['sku'] ?? '')));
            $form['name'] = trim((string)($_POST['name'] ?? ''));
            $form['category_id'] = trim((string)($_POST['category_id'] ?? ''));
            $form['price'] = str_replace(',', '.', trim((string)($_POST['price'] ?? '')));
            $form['stock'] = trim((string)($_POST['stock'] ?? ''));

            $categoryId = ($form['category_id'] !== '' && ctype_digit($form['category_id']))
                ? (int)$form['category_id']
                : null;

            if (!preg_match('/^[A-Z0-9-]{1,50}$/', $form['sku'])) {
                $errors[] = 'SKU wajib 1-50 karakter dan hanya boleh huruf, angka, atau tanda hubung.';
            }
            if ($form['name'] === '' || mb_strlen($form['name']) > 150) {
                $errors[] = 'Nama produk wajib diisi dan maksimal 150 karakter.';
            }
            if (!is_numeric($form['price']) || (float)$form['price'] < 0) {
                $errors[] = 'Harga harus berupa angka yang tidak negatif.';
            }
            if (!preg_match('/^\d+$/', $form['stock'])) {
                $errors[] = 'Stok harus berupa bilangan bulat tidak negatif.';
            }

            if (!$errors) {
                $id = (int)($_POST['id'] ?? 0);
                try {
                    if ($action === 'update' && $id > 0) {
                        $stmt = db()->prepare(
                            'UPDATE products SET sku = ?, name = ?, category_id = ?, price = ?, stock = ? WHERE id = ?'
                        );
                        $stmt->execute([
                            $form['sku'],
                            $form['name'],
                            $categoryId,
                            (float)$form['price'],
                            (int)$form['stock'],
                            $id,
                        ]);
                        $_SESSION['pos_flash'] = 'Produk berhasil diperbarui.';
                    } else {
                        $stmt = db()->prepare(
                            'INSERT INTO products (sku, name, category_id, price, stock) VALUES (?, ?, ?, ?, ?)'
                        );
                        $stmt->execute([
                            $form['sku'],
                            $form['name'],
                            $categoryId,
                            (float)$form['price'],
                            (int)$form['stock'],
                        ]);
                        $_SESSION['pos_flash'] = 'Produk berhasil ditambahkan.';
                    }
                    redirect('pos.php');
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $errors[] = 'SKU sudah digunakan atau kategori tidak valid.';
                    } else {
                        throw $e;
                    }
                }
            }
        }
    }
}

$categories = db()->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

if ($filterCategory > 0) {
    $stmt = db()->prepare(
        'SELECT p.id, p.sku, p.name, p.price, p.stock, p.updated_at, c.name AS category_name
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
          WHERE p.category_id = ?
          ORDER BY p.name ASC'
    );
    $stmt->execute([$filterCategory]);
    $products = $stmt->fetchAll();
} else {
    $products = db()->query(
        'SELECT p.id, p.sku, p.name, p.price, p.stock, p.updated_at, c.name AS category_name
           FROM products p
           LEFT JOIN categories c ON c.id = p.category_id
          ORDER BY p.name ASC'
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
    <title>POS - Kelola Produk</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        nav { background: #1e3a8a; color: #fff; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; }
        nav a { color: #fff; text-decoration: none; }
        nav form { display: inline; }
        nav button { background: #ef4444; color: #fff; border: 0; padding: 8px 14px; border-radius: 6px; cursor: pointer; }
        main { max-width: 1100px; margin: 32px auto; padding: 0 16px; }
        .layout { display: grid; grid-template-columns: 320px 1fr; gap: 20px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        h1, h2 { margin-top: 0; }
        label { display: block; font-weight: 600; margin: 12px 0 6px; }
        input, select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; background: #fff; }
        .filter-bar { display: flex; gap: 8px; align-items: center; margin-bottom: 14px; flex-wrap: wrap; }
        .filter-bar select { width: auto; min-width: 180px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #eef2ff; color: #3730a3; font-size: 12px; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 14px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; width: 100%; margin-top: 16px; }
        .btn-edit { background: #dbeafe; color: #1d4ed8; }
        .btn-delete { background: #fee2e2; color: #b91c1c; }
        .alert { background: #dcfce7; color: #166534; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors { background: #fee2e2; color: #b91c1c; padding: 10px 12px; border-radius: 7px; margin-bottom: 16px; }
        .errors p { margin: 4px 0; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 12px 10px; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; }
        .actions { white-space: nowrap; }
        .confirm-dialog { border: 0; border-radius: 12px; padding: 24px; width: min(420px, calc(100% - 32px)); box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .confirm-dialog::backdrop { background: rgba(17,24,39,.55); }
        .confirm-dialog h2 { margin-bottom: 8px; }
        .confirm-dialog p { color: #4b5563; margin: 0 0 20px; }
        .dialog-actions { display: flex; justify-content: flex-end; gap: 8px; }
        .btn-cancel { background: #e5e7eb; color: #374151; }
        .confirm-dialog form { display: flex; justify-content: flex-end; gap: 8px; margin: 0; }
        @media (max-width: 800px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <h1>Kelola Produk POS</h1>
    <?php if ($flash): ?><div class="alert"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($errors): ?>
        <div class="errors">
            <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="layout">
        <section class="card">
            <h2><?= $editId ? 'Edit Produk' : 'Tambah Produk' ?></h2>
            <form method="post" action="pos.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>

                <label for="sku">SKU</label>
                <input id="sku" name="sku" value="<?= e((string)$form['sku']) ?>" maxlength="50" required>

                <label for="name">Nama Produk</label>
                <input id="name" name="name" value="<?= e((string)$form['name']) ?>" maxlength="150" required>

                <label for="category_id">Kategori</label>
                <select id="category_id" name="category_id">
                    <option value="">-- Tanpa Kategori --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= ((string)$form['category_id'] === (string)$cat['id']) ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="price">Harga</label>
                <input id="price" name="price" type="number" step="0.01" min="0" value="<?= e((string)$form['price']) ?>" required>

                <label for="stock">Stok</label>
                <input id="stock" name="stock" type="number" min="0" step="1" value="<?= e((string)$form['stock']) ?>" required>

                <button type="submit" class="btn btn-primary"><?= $editId ? 'Simpan Perubahan' : 'Tambah Produk' ?></button>
                <?php if ($editId): ?>
                    <a href="pos.php" class="btn btn-cancel" style="width:100%;text-align:center;margin-top:8px;">Batal Edit</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="card">
            <h2>Daftar Produk</h2>
            <form method="get" action="pos.php" class="filter-bar">
                <label for="filterCategory" style="margin:0;">Filter:</label>
                <select id="filterCategory" name="category" onchange="this.form.submit()">
                    <option value="0">Semua Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $filterCategory === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($filterCategory > 0): ?>
                    <a href="pos.php" class="btn btn-cancel">Reset</a>
                <?php endif; ?>
            </form>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nama</th>
                            <th>Kategori</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$products): ?>
                        <tr><td colspan="6">Belum ada produk.</td></tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= e($product['sku']) ?></td>
                            <td><?= e($product['name']) ?></td>
                            <td><?= $product['category_name'] ? '<span class="badge">' . e($product['category_name']) . '</span>' : '-' ?></td>
                            <td>Rp <?= number_format((float)$product['price'], 0, ',', '.') ?></td>
                            <td><?= (int)$product['stock'] ?></td>
                            <td class="actions">
                                <a class="btn btn-edit" href="pos.php?edit=<?= (int)$product['id'] ?>">Edit</a>
                                <button
                                    type="button"
                                    class="btn btn-delete"
                                    data-product-id="<?= (int)$product['id'] ?>"
                                    data-product-name="<?= e($product['name']) ?>"
                                    onclick="openDeleteDialog(this)"
                                >Hapus</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
<dialog class="confirm-dialog" id="deleteDialog" aria-labelledby="deleteDialogTitle">
    <h2 id="deleteDialogTitle">Hapus produk?</h2>
    <p id="deleteDialogMessage">Produk ini akan dihapus dari daftar.</p>
    <div class="dialog-actions">
        <button type="button" class="btn btn-cancel" onclick="closeDeleteDialog()">Batal</button>
        <form method="post" action="pos.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteProductId">
            <button type="submit" class="btn btn-delete">Hapus</button>
        </form>
    </div>
</dialog>
<script>
const deleteDialog = document.getElementById('deleteDialog');
const deleteProductId = document.getElementById('deleteProductId');
const deleteDialogMessage = document.getElementById('deleteDialogMessage');

function openDeleteDialog(button) {
    deleteProductId.value = button.dataset.productId;
    deleteDialogMessage.textContent = `Produk "${button.dataset.productName}" akan dihapus.`;
    deleteDialog.showModal();
}

function closeDeleteDialog() {
    deleteDialog.close();
}
</script>
</body>
</html>
