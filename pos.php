<?php
require __DIR__ . '/config.php';
require_login();

$errors = [];
$flash = $_SESSION['pos_flash'] ?? '';
unset($_SESSION['pos_flash']);

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$form = [
    'sku' => '',
    'name' => '',
    'price' => '',
    'stock' => '0',
];

if ($editId > 0) {
    $stmt = db()->prepare('SELECT sku, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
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
            $form['price'] = str_replace(',', '.', trim((string)($_POST['price'] ?? '')));
            $form['stock'] = trim((string)($_POST['stock'] ?? ''));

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
                            'UPDATE products SET sku = ?, name = ?, price = ?, stock = ? WHERE id = ?'
                        );
                        $stmt->execute([
                            $form['sku'],
                            $form['name'],
                            (float)$form['price'],
                            (int)$form['stock'],
                            $id,
                        ]);
                        $_SESSION['pos_flash'] = 'Produk berhasil diperbarui.';
                    } else {
                        $stmt = db()->prepare(
                            'INSERT INTO products (sku, name, price, stock) VALUES (?, ?, ?, ?)'
                        );
                        $stmt->execute([
                            $form['sku'],
                            $form['name'],
                            (float)$form['price'],
                            (int)$form['stock'],
                        ]);
                        $_SESSION['pos_flash'] = 'Produk berhasil ditambahkan.';
                    }
                    redirect('pos.php');
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $errors[] = 'SKU sudah digunakan.';
                    } else {
                        throw $e;
                    }
                }
            }
        }
    }
}

$products = db()->query(
    'SELECT id, sku, name, price, stock, updated_at FROM products ORDER BY name ASC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
        input { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 7px; }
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
        .actions form { display: inline; }
        @media (max-width: 800px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<nav>
    <a href="dashboard.php"><strong>Dashboard POS</strong></a>
    <form method="post" action="logout.php">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <button type="submit">Logout</button>
    </form>
</nav>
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

                <label for="price">Harga</label>
                <input id="price" name="price" type="number" step="0.01" min="0" value="<?= e((string)$form['price']) ?>" required>

                <label for="stock">Stok</label>
                <input id="stock" name="stock" type="number" min="0" step="1" value="<?= e((string)$form['stock']) ?>" required>

                <button type="submit" class="btn btn-primary"><?= $editId ? 'Simpan Perubahan' : 'Tambah Produk' ?></button>
            </form>
        </section>

        <section class="card">
            <h2>Daftar Produk</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Nama</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$products): ?>
                        <tr><td colspan="5">Belum ada produk.</td></tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= e($product['sku']) ?></td>
                            <td><?= e($product['name']) ?></td>
                            <td>Rp <?= number_format((float)$product['price'], 0, ',', '.') ?></td>
                            <td><?= (int)$product['stock'] ?></td>
                            <td class="actions">
                                <a class="btn btn-edit" href="pos.php?edit=<?= (int)$product['id'] ?>">Edit</a>
                                <form method="post" action="pos.php" onsubmit="return confirm('Hapus produk ini?')">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
                                    <button type="submit" class="btn btn-delete">Hapus</button>
                                </form>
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
</body>
</html>
