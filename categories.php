<?php
require __DIR__ . '/config.php';
require_login();

$errors = [];
$flash = $_SESSION['categories_flash'] ?? '';
unset($_SESSION['categories_flash']);

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$form = [
    'name' => '',
    'description' => '',
];

if ($editId > 0) {
    $stmt = db()->prepare('SELECT name, description FROM categories WHERE id = ?');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if ($row) {
        $form = [
            'name' => $row['name'],
            'description' => (string)($row['description'] ?? ''),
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
                $stmt = db()->prepare('DELETE FROM categories WHERE id = ?');
                $stmt->execute([$id]);
                $_SESSION['categories_flash'] = 'Kategori berhasil dihapus.';
            }
            redirect('categories.php');
        }

        if ($action === 'create' || $action === 'update') {
            $form['name'] = trim((string)($_POST['name'] ?? ''));
            $form['description'] = trim((string)($_POST['description'] ?? ''));

            if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
                $errors[] = 'Nama kategori wajib diisi dan maksimal 100 karakter.';
            }
            if (mb_strlen($form['description']) > 255) {
                $errors[] = 'Deskripsi maksimal 255 karakter.';
            }

            if (!$errors) {
                $id = (int)($_POST['id'] ?? 0);
                try {
                    if ($action === 'update' && $id > 0) {
                        $stmt = db()->prepare('UPDATE categories SET name = ?, description = ? WHERE id = ?');
                        $stmt->execute([
                            $form['name'],
                            $form['description'] !== '' ? $form['description'] : null,
                            $id,
                        ]);
                        $_SESSION['categories_flash'] = 'Kategori berhasil diperbarui.';
                    } else {
                        $stmt = db()->prepare('INSERT INTO categories (name, description) VALUES (?, ?)');
                        $stmt->execute([
                            $form['name'],
                            $form['description'] !== '' ? $form['description'] : null,
                        ]);
                        $_SESSION['categories_flash'] = 'Kategori berhasil ditambahkan.';
                    }
                    redirect('categories.php');
                } catch (PDOException $e) {
                    if ($e->getCode() === '23000') {
                        $errors[] = 'Nama kategori sudah digunakan.';
                    } else {
                        throw $e;
                    }
                }
            }
        }
    }
}

$categories = db()->query(
    'SELECT c.id, c.name, c.description, COUNT(p.id) AS product_count
       FROM categories c
       LEFT JOIN products p ON p.category_id = c.id
      GROUP BY c.id, c.name, c.description
      ORDER BY c.name ASC'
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
    <title>POS - Kategori Produk</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; background: #f3f4f6; color: #111827; }
        main { max-width: 1100px; margin: 32px auto; padding: 0 16px; }
        .layout { display: grid; grid-template-columns: 320px 1fr; gap: 20px; }
        .card { background: #fff; border-radius: 12px; padding: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        h1, h2 { margin-top: 0; }
        label { display: block; font-weight: 600; margin: 12px 0 6px; }
        input, textarea { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; }
        .btn { font: inherit; border: 0; border-radius: 7px; padding: 10px 14px; cursor: pointer; text-decoration: none; display: inline-block; }
        .btn-primary { background: #2563eb; color: #fff; width: 100%; margin-top: 16px; }
        .btn-edit { background: #dbeafe; color: #1d4ed8; }
        .btn-delete { background: #fee2e2; color: #b91c1c; }
        .btn-cancel { background: #e5e7eb; color: #374151; }
        .btn-block-cancel { width: 100%; text-align: center; margin-top: 8px; }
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
        .confirm-dialog form { display: flex; justify-content: flex-end; gap: 8px; margin: 0; }
        @media (max-width: 800px) { .layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php require __DIR__ . '/nav.php'; ?>
<main>
    <h1>Kategori Produk</h1>
    <?php if ($flash): ?><div class="alert"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($errors): ?>
        <div class="errors">
            <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="layout">
        <section class="card">
            <h2><?= $editId ? 'Edit Kategori' : 'Tambah Kategori' ?></h2>
            <form method="post" action="categories.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                <?php if ($editId): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>

                <label for="name">Nama Kategori</label>
                <input id="name" name="name" value="<?= e($form['name']) ?>" maxlength="100" required>

                <label for="description">Deskripsi (opsional)</label>
                <textarea id="description" name="description" rows="3" maxlength="255"><?= e($form['description']) ?></textarea>

                <button type="submit" class="btn btn-primary"><?= $editId ? 'Simpan Perubahan' : 'Tambah Kategori' ?></button>
                <?php if ($editId): ?>
                    <a href="categories.php" class="btn btn-cancel btn-block-cancel">Batal Edit</a>
                <?php endif; ?>
            </form>
        </section>

        <section class="card">
            <h2>Daftar Kategori</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nama</th>
                            <th>Deskripsi</th>
                            <th>Jumlah Produk</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!$categories): ?>
                        <tr><td colspan="4">Belum ada kategori.</td></tr>
                    <?php else: ?>
                        <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td><?= e($cat['name']) ?></td>
                            <td><?= e((string)($cat['description'] ?? '-')) ?></td>
                            <td><?= (int)$cat['product_count'] ?></td>
                            <td class="actions">
                                <a class="btn btn-edit" href="categories.php?edit=<?= (int)$cat['id'] ?>">Edit</a>
                                <button
                                    type="button"
                                    class="btn btn-delete"
                                    data-cat-id="<?= (int)$cat['id'] ?>"
                                    data-cat-name="<?= e($cat['name']) ?>"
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
    <h2 id="deleteDialogTitle">Hapus kategori?</h2>
    <p id="deleteDialogMessage">Kategori ini akan dihapus. Produk yang terkait akan menjadi tanpa kategori.</p>
    <div class="dialog-actions">
        <button type="button" class="btn btn-cancel" onclick="closeDeleteDialog()">Batal</button>
        <form method="post" action="categories.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" id="deleteCatId">
            <button type="submit" class="btn btn-delete">Hapus</button>
        </form>
    </div>
</dialog>
<script>
const deleteDialog = document.getElementById('deleteDialog');
const deleteCatId = document.getElementById('deleteCatId');
const deleteDialogMessage = document.getElementById('deleteDialogMessage');

function openDeleteDialog(button) {
    deleteCatId.value = button.dataset.catId;
    deleteDialogMessage.textContent = `Kategori "${button.dataset.catName}" akan dihapus. Produk terkait akan menjadi tanpa kategori.`;
    deleteDialog.showModal();
}

function closeDeleteDialog() {
    deleteDialog.close();
}
</script>
</body>
</html>
