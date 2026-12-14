<?php
require __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$errors = [];
$name   = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name'] ?? '');
    $email   = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if (!csrf_check($_POST['csrf'] ?? null)) {
        $errors[] = 'Sesi tidak valid, silakan muat ulang halaman.';
    }

    if ($name === '') {
        $errors[] = 'Nama wajib diisi.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'Nama harus 2-100 karakter.';
    } elseif (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M}\s.'-]*$/u", $name)) {
        $errors[] = 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, dan tanda hubung.';
    }

    if ($email === '') {
        $errors[] = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    } elseif (mb_strlen($email) > 150) {
        $errors[] = 'Email terlalu panjang.';
    }

    $pwError = validate_password($password);
    if ($pwError !== null) {
        $errors[] = $pwError;
    } elseif ($password !== $confirm) {
        $errors[] = 'Konfirmasi password tidak sama.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $errors[] = 'Email sudah terdaftar.';
        } else {
            try {
                $stmt = db()->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
                $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

                $user = ['id' => (int)db()->lastInsertId(), 'name' => $name];
                login_user($user);
                redirect('dashboard.php');
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors[] = 'Email sudah terdaftar.';
                } else {
                    throw $e;
                }
            }
        }
    }
}

function old(string $key): string
{
    return e((string)($_POST[$key] ?? ''));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun</title>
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
            width: 100%; max-width: 400px;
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
        .alert ul { margin: 0; padding-left: 18px; }
        .hint { font-size: 12px; color: #6b7280; margin: -8px 0 16px; }
        .link { text-align: center; font-size: 14px; color: #4b5563; margin-top: 18px; }
        .link a { color: #2563eb; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    <h1>Daftar</h1>
    <p class="sub">Buat akun baru untuk melanjutkan</p>

    <?php if ($errors): ?>
        <div class="alert">
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="register.php" autocomplete="on">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="name">Nama</label>
        <input type="text" id="name" name="name" value="<?= old('name') ?>" required autofocus>

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= old('email') ?>" required>

        <label for="password">Password</label>
        <div class="pw-wrap">
            <input type="password" id="password" name="password" required>
            <button type="button" onclick="togglePw('password', 'pwBtn')" id="pwBtn">Lihat</button>
        </div>
        <p class="hint">Minimal 8 karakter, mengandung huruf dan angka.</p>

        <label for="password_confirm">Ulangi Password</label>
        <div class="pw-wrap">
            <input type="password" id="password_confirm" name="password_confirm" required>
            <button type="button" onclick="togglePw('password_confirm', 'pwBtn2')" id="pwBtn2">Lihat</button>
        </div>

        <button type="submit" class="btn">Daftar</button>
    </form>

    <p class="link">Sudah punya akun? <a href="login.php">Masuk</a></p>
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
