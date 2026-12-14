<?php
require __DIR__ . '/config.php';

$error   = '';
$notice  = '';
$email   = '';
$devLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!csrf_check($_POST['csrf'] ?? null)) {
        $error = 'Sesi tidak valid, silakan muat ulang halaman.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif (!empty($_SESSION['forgot_at']) && time() - $_SESSION['forgot_at'] < 60) {
        $error = 'Terlalu sering. Tunggu sebentar sebelum mencoba lagi.';
    } else {
        $_SESSION['forgot_at'] = time();

        $stmt = db()->prepare('SELECT id, name, email FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Hanya satu token aktif per user.
            db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);

            $rawToken = bin2hex(random_bytes(32));
            $sql = 'INSERT INTO password_resets (user_id, token_hash, expires_at)
                    VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . (int)RESET_TTL . ' SECOND))';
            db()->prepare($sql)->execute([$user['id'], hash('sha256', $rawToken)]);

            $link = base_url('reset-password.php?token=' . urlencode($rawToken));
            $body = "Halo {$user['name']},\n\n"
                  . "Kami menerima permintaan untuk mengatur ulang password akun Anda.\n"
                  . "Buka tautan berikut untuk membuat password baru (berlaku 1 jam):\n\n"
                  . $link . "\n\n"
                  . "Jika Anda tidak meminta ini, abaikan email ini. Password Anda tidak akan berubah.\n";

            send_mail($user['email'], 'Reset Password - ' . APP_NAME, $body);

            if (APP_ENV === 'local') {
                $devLink = $link;
            }
        }

        // Pesan generik agar tidak membocorkan apakah email terdaftar.
        $notice = 'Jika email terdaftar, kami telah mengirim tautan untuk mengatur ulang password.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password</title>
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
        input[type=email] {
            width: 100%; padding: 12px 14px;
            border: 1px solid #d1d5db; border-radius: 8px;
            font-size: 15px; margin-bottom: 16px;
            transition: border-color .2s, box-shadow .2s;
        }
        input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37,99,235,.2); }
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
        .ok {
            background: #dcfce7; color: #166534;
            padding: 10px 12px; border-radius: 8px;
            font-size: 14px; margin-bottom: 16px;
        }
        .dev {
            background: #fef3c7; color: #92400e;
            padding: 10px 12px; border-radius: 8px;
            font-size: 13px; margin-bottom: 16px; word-break: break-all;
        }
        .dev a { color: #92400e; }
        .link { text-align: center; font-size: 14px; color: #4b5563; margin-top: 18px; }
        .link a { color: #2563eb; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
<div class="card">
    <h1>Lupa Password</h1>
    <p class="sub">Masukkan email untuk menerima tautan reset</p>

    <?php if ($error): ?>
        <div class="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($notice): ?>
        <div class="ok"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if ($devLink): ?>
        <div class="dev">
            Mode lokal: email tidak benar-benar dikirim. Tautan reset:<br>
            <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
        </div>
    <?php endif; ?>

    <form method="post" action="forgot-password.php" autocomplete="on">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus>

        <button type="submit" class="btn">Kirim Tautan Reset</button>
    </form>

    <p class="link"><a href="login.php">Kembali ke halaman masuk</a></p>
</div>
</body>
</html>
