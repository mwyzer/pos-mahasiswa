<?php
require __DIR__ . '/config.php';

$token  = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$errors = [];
$done   = false;

function find_reset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $stmt = db()->prepare(
        'SELECT pr.id, pr.user_id, u.name, u.email
           FROM password_resets pr
           JOIN users u ON u.id = pr.user_id
          WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
          LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$reset = find_reset($token);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Sesi tidak valid, silakan muat ulang halaman.';
    }

    if (!$reset) {
        $errors[] = 'Tautan reset tidak valid atau sudah kedaluwarsa.';
    } else {
        $pwError = validate_password($password);
        if ($pwError !== null) {
            $errors[] = $pwError;
        } elseif ($password !== $confirm) {
            $errors[] = 'Konfirmasi password tidak sama.';
        }
    }

    if (!$errors && $reset) {
        db()->beginTransaction();
        try {
            $stmt = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);

            db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([$reset['id']]);
            db()->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')->execute([$reset['user_id'], $reset['id']]);
            db()->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$reset['user_id']]);

            db()->commit();
            $done = true;
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #1e3a8a, #0f766e);
            padding: 16px;
            overflow-y: auto;
        }
        .card {
            width: 100%; max-width: 380px;
            background: #fff; border-radius: 14px;
            padding: 28px 24px;
            margin: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,.2);
        }
        h1 { font-size: 22px; color: #111827; margin-bottom: 4px; }
        p.sub { color: #6b7280; font-size: 13.5px; margin-bottom: 20px; }
        label { display: block; font-size: 13.5px; font-weight: 600; color: #374151; margin-bottom: 6px; }
        input[type=password], input[type=text] {
            width: 100%; padding: 11px 13px;
            padding-right: 82px;
            border: 1px solid #d1d5db; border-radius: 8px;
            font-size: 14.5px; margin-bottom: 14px;
            transition: border-color .2s, box-shadow .2s;
        }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.2); }
        .pw-wrap { position: relative; }
        .pw-wrap button {
            position: absolute; right: 12px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none; color: #2563eb;
            font-size: 12.5px; cursor: pointer;
            padding: 2px 4px;
        }
        .btn {
            width: 100%; padding: 11px;
            background: #2563eb; color: #fff;
            border: none; border-radius: 8px;
            font-size: 15px; font-weight: 600; cursor: pointer;
        }
        .btn:hover { background: #1d4ed8; }
        .alert {
            background: #fee2e2; color: #b91c1c;
            padding: 10px 12px; border-radius: 8px;
            font-size: 14px; margin-bottom: 16px;
        }
        .alert ul { margin: 0; padding-left: 18px; }
        .ok {
            background: #dcfce7; color: #166534;
            padding: 10px 12px; border-radius: 8px;
            font-size: 14px; margin-bottom: 16px;
        }
        .hint { font-size: 12px; color: #6b7280; margin: -6px 0 14px; line-height: 1.45; }
        .link { text-align: center; font-size: 13.5px; color: #4b5563; margin-top: 16px; }
        .link a { color: #2563eb; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    <h1>Reset Password</h1>
    <p class="sub">Buat password baru untuk akun Anda</p>

    <?php if ($done): ?>
        <div class="ok">Password berhasil diperbarui. Silakan masuk dengan password baru.</div>
        <p class="link"><a href="login.php">Masuk sekarang</a></p>
    <?php else: ?>
        <?php if ($errors): ?>
            <div class="alert">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!$reset): ?>
            <div class="alert">Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.</div>
            <p class="link"><a href="forgot-password.php">Minta tautan baru</a></p>
        <?php else: ?>
            <form method="post" action="reset-password.php" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">

                <label for="password">Password Baru</label>
                <div class="pw-wrap">
                    <input type="password" id="password" name="password" required autofocus>
                    <button type="button" onclick="togglePw('password', 'pwBtn')" id="pwBtn">Lihat</button>
                </div>
                <p class="hint">Minimal 8 karakter, mengandung huruf dan angka.</p>

                <label for="password_confirm">Ulangi Password Baru</label>
                <div class="pw-wrap">
                    <input type="password" id="password_confirm" name="password_confirm" required>
                    <button type="button" onclick="togglePw('password_confirm', 'pwBtn2')" id="pwBtn2">Lihat</button>
                </div>

                <button type="submit" class="btn">Simpan Password</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function togglePw(id, btnId) {
    const i = document.getElementById(id);
    const b = document.getElementById(btnId);
    const show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    b.textContent = show ? 'Sembunyi' : 'Lihat';
}
</script>
</body>
</html>
