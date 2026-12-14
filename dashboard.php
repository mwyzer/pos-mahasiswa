<?php
require __DIR__ . '/config.php';
require_login();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f3f4f6; margin: 0; }
        nav { background: #1e3a8a; color: #fff; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; }
        nav form button { background: #ef4444; color: #fff; border: none; padding: 8px 14px; border-radius: 6px; cursor: pointer; }
        main { max-width: 800px; margin: 40px auto; background: #fff; padding: 28px; border-radius: 12px; }
    </style>
</head>
<body>
<nav>
    <strong>Dashboard</strong>
    <div>
        <a href="pos.php" style="color:#fff;margin-right:16px;text-decoration:none;">Kelola Produk POS</a>
        <form method="post" action="logout.php" style="display:inline;">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit">Logout</button>
        </form>
    </div>
</nav>
<main>
    <h2>Halo, <?= e($_SESSION['user_name']) ?> 👋</h2>
    <p>Anda berhasil login.</p>
</main>
</body>
</html>
