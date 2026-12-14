<?php
require __DIR__ . '/config.php';

// Sudah login? langsung ke dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$email = '';

// Batas percobaan login sederhana (per session)
$_SESSION['attempts'] = $_SESSION['attempts'] ?? 0;
$_SESSION['lock_until'] = $_SESSION['lock_until'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $remember = !empty($_POST['remember']);

    if (time() < $_SESSION['lock_until']) {
        $sisa = $_SESSION['lock_until'] - time();
        $error = "Terlalu banyak percobaan. Coba lagi dalam {$sisa} detik.";
    } elseif (!csrf_check($_POST['csrf'] ?? null)) {
        $error = 'Sesi tidak valid, silakan muat ulang halaman.';
    } elseif ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } else {
        $stmt = db()->prepare('SELECT id, name, email, password FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Upgrade hash bila algoritma berubah
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $upd = db()->prepare('UPDATE users SET password = ? WHERE id = ?');
                $upd->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }

            login_user($user, $remember);
            $_SESSION['attempts'] = 0;

            header('Location: dashboard.php');
            exit;
        }

        $_SESSION['attempts']++;
        if ($_SESSION['attempts'] >= 3) {
            $_SESSION['lock_until'] = time() + 30;
            $_SESSION['attempts'] = 0;
        }
        $error = 'Email atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #1e3a8a, #0f766e);
            padding: 16px;
        }
        .card {
            width: 100%; max-width: 380px;
            background: #fff; border-radius: 14px;
            padding: 32px 28px;
            box-shadow: 0 20px 40px rgba(0,0,0,.2);
        }
        h1 { font-size: 24px; color: #111827; margin-bottom: 6px; }
        p.sub { color: #6b7280; font-size: 14px; margin-bottom: 24px; }
        label { display: block; font-size: 14px; font-weight: 600; color: #374151; margin-bottom: 6px; }
        input[type=email], input[type=password], input[type=text] {
            width: 100%; padding: 12px 14px;
            border: 1px solid #d1d5db; border-radius: 8px;
            font-size: 15px; margin-bottom: 16px;
            transition: border-color .2s, box-shadow .2s;
        }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.2); }
        .pw-wrap { position: relative; }
        .pw-wrap button {
            position: absolute; right: 10px; top: 10px;
            background: none; border: none; color: #2563eb;
            font-size: 13px; cursor: pointer;
        }
        .btn {
            width: 100%; padding: 12px;
            background: #2563eb; color: #fff;
            border: none; border-radius: 8px;
            font-size: 16px; font-weight: 600; cursor: pointer;
        }
        .btn:hover { background: #1d4ed8; }
        .alert {
            background: #fee2e2; color: #b91c1c;
            padding: 10px 12px; border-radius: 8px;
            font-size: 14px; margin-bottom: 16px;
        }
        .row {
            display: flex; align-items: center; justify-content: space-between;
            font-size: 14px; margin: 4px 0 20px; gap: 12px;
        }
        .row label { display: flex; align-items: center; gap: 6px; margin: 0; font-weight: 400; color: #4b5563; }
        .row a { color: #2563eb; text-decoration: none; }
        .row a:hover { text-decoration: underline; }
        .link { text-align: center; font-size: 14px; color: #4b5563; margin-top: 18px; }
        .link a { color: #2563eb; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    <h1>Masuk</h1>
    <p class="sub">Silakan login untuk melanjutkan</p>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" autocomplete="on">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus>

        <label for="password">Password</label>
        <div class="pw-wrap">
            <input type="password" id="password" name="password" required>
            <button type="button" onclick="togglePw()" id="pwBtn">Lihat</button>
        </div>

        <div class="row">
            <label><input type="checkbox" name="remember" value="1"> Ingat saya</label>
            <a href="forgot-password.php">Lupa password?</a>
        </div>

        <button type="submit" class="btn">Login</button>
    </form>

    <p class="link">Belum punya akun? <a href="register.php">Daftar</a></p>
</div>

<script>
function togglePw() {
    const i = document.getElementById('password');
    const b = document.getElementById('pwBtn');
    const show = i.type === 'password';
    i.type = show ? 'text' : 'password';
    b.textContent = show ? 'Sembunyi' : 'Lihat';
}
</script>
</body>
</html>
