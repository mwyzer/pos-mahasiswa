<?php
// Jalankan via CLI: php buat_user.php "Nama" email@domain.com passwordnya
// HAPUS file ini dari server produksi.
require __DIR__ . '/config.php';

if (PHP_SAPI !== 'cli') {
    exit('Hanya bisa dijalankan via CLI.');
}

[$_, $name, $email, $pass] = array_pad($argv, 4, null);
if (!$name || !$email || !$pass) {
    exit("Pemakaian: php buat_user.php \"Nama\" email password\n");
}

$stmt = db()->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)');
$stmt->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
echo "User {$email} berhasil dibuat.\n";
