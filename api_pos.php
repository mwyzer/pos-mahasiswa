<?php
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user_id']) && !attempt_remember_login()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$products = db()->query(
    'SELECT id, sku, name, price, stock FROM products ORDER BY name ASC'
)->fetchAll();

echo json_encode([
    'csrf'       => csrf_token(),
    'user_name'  => (string)($_SESSION['user_name'] ?? ''),
    'updated_at' => date('c'),
    'products'   => array_map(static function (array $p): array {
        return [
            'id'    => (int)$p['id'],
            'sku'   => $p['sku'],
            'name'  => $p['name'],
            'price' => (float)$p['price'],
            'stock' => (int)$p['stock'],
        ];
    }, $products),
]);
