<?php
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (empty($_SESSION['user_id']) && !attempt_remember_login()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
if (!csrf_check($csrfHeader)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);
if (!is_array($data) || !isset($data['sales']) || !is_array($data['sales'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Payload tidak valid']);
    exit;
}

$allowedMethods = ['tunai', 'qris', 'transfer', 'kartu'];
$userId = (int)$_SESSION['user_id'];
$pdo = db();
$results = [];

foreach ($data['sales'] as $saleInput) {
    $clientTxId = trim((string)($saleInput['client_tx_id'] ?? ''));
    if ($clientTxId === '' || mb_strlen($clientTxId) > 64) {
        $results[] = [
            'client_tx_id' => $clientTxId,
            'status'       => 'error',
            'message'      => 'ID transaksi offline tidak valid.',
        ];
        continue;
    }

    try {
        // Idempotency: jika client_tx_id sudah tersimpan, jangan dobel.
        $dupStmt = $pdo->prepare('SELECT id, invoice_no FROM sales WHERE client_tx_id = ? LIMIT 1');
        $dupStmt->execute([$clientTxId]);
        $existing = $dupStmt->fetch();
        if ($existing) {
            $results[] = [
                'client_tx_id' => $clientTxId,
                'status'       => 'duplicate',
                'invoice_no'   => $existing['invoice_no'],
                'sale_id'      => (int)$existing['id'],
            ];
            continue;
        }

        $paymentMethod = (string)($saleInput['payment_method'] ?? 'tunai');
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            throw new RuntimeException('Metode pembayaran tidak valid.');
        }

        $customerName = trim((string)($saleInput['customer_name'] ?? ''));
        $notes = trim((string)($saleInput['notes'] ?? ''));
        $items = $saleInput['items'] ?? [];
        if (!is_array($items) || !$items) {
            throw new RuntimeException('Daftar item kosong.');
        }

        $cartQty = [];
        foreach ($items as $item) {
            $pid = (int)($item['product_id'] ?? 0);
            $qty = (int)($item['qty'] ?? 0);
            if ($pid <= 0 || $qty <= 0) {
                throw new RuntimeException('Item atau jumlah tidak valid.');
            }
            $cartQty[$pid] = ($cartQty[$pid] ?? 0) + $qty;
        }

        $pdo->beginTransaction();

        $totalAmount = 0.0;
        $itemsToSave = [];
        $lockStmt = $pdo->prepare('SELECT id, sku, name, price, stock FROM products WHERE id = ? FOR UPDATE');

        foreach ($cartQty as $pid => $qty) {
            $lockStmt->execute([$pid]);
            $product = $lockStmt->fetch();
            if (!$product) {
                throw new RuntimeException('Produk ID ' . $pid . ' tidak ditemukan.');
            }
            $stockBefore = (int)$product['stock'];
            if ($stockBefore < $qty) {
                throw new RuntimeException(
                    'Stok "' . $product['name'] . '" tidak cukup (tersedia: ' . $stockBefore . ', diminta: ' . $qty . ').'
                );
            }
            $unitPrice = (float)$product['price'];
            $subtotal = $unitPrice * $qty;
            $totalAmount += $subtotal;

            $itemsToSave[] = [
                'product_id'   => (int)$product['id'],
                'product_sku'  => $product['sku'],
                'product_name' => $product['name'],
                'unit_price'   => $unitPrice,
                'qty'          => $qty,
                'subtotal'     => $subtotal,
                'stock_before' => $stockBefore,
                'stock_after'  => $stockBefore - $qty,
            ];
        }

        $paidAmount = $paymentMethod === 'tunai'
            ? (float)($saleInput['paid_amount'] ?? $totalAmount)
            : $totalAmount;
        if ($paidAmount < $totalAmount) {
            throw new RuntimeException('Uang dibayar kurang dari total transaksi.');
        }
        $changeAmount = max(0.0, $paidAmount - $totalAmount);

        $invoiceNo = 'INV-OFF-' . date('Ymd-His') . '-' . strtoupper(bin2hex(random_bytes(2)));
        $noteText = $notes !== '' ? '[Offline] ' . $notes : '[Offline Sync]';

        $saleStmt = $pdo->prepare(
            'INSERT INTO sales (invoice_no, client_tx_id, user_id, customer_name, payment_method, total_amount, paid_amount, change_amount, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $saleStmt->execute([
            $invoiceNo,
            $clientTxId,
            $userId,
            $customerName !== '' ? mb_substr($customerName, 0, 120) : null,
            $paymentMethod,
            $totalAmount,
            $paidAmount,
            $changeAmount,
            mb_substr($noteText, 0, 255),
        ]);
        $saleId = (int)$pdo->lastInsertId();

        $itemStmt = $pdo->prepare(
            'INSERT INTO sale_items (sale_id, product_id, product_sku, product_name, unit_price, qty, subtotal)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $updateStockStmt = $pdo->prepare('UPDATE products SET stock = ? WHERE id = ?');
        $moveStmt = $pdo->prepare(
            'INSERT INTO stock_movements (product_id, user_id, movement_type, qty_change, stock_before, stock_after, note)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($itemsToSave as $item) {
            $itemStmt->execute([
                $saleId,
                $item['product_id'],
                $item['product_sku'],
                $item['product_name'],
                $item['unit_price'],
                $item['qty'],
                $item['subtotal'],
            ]);
            $updateStockStmt->execute([$item['stock_after'], $item['product_id']]);
            $moveStmt->execute([
                $item['product_id'],
                $userId,
                'sale',
                -$item['qty'],
                $item['stock_before'],
                $item['stock_after'],
                'Penjualan Offline ' . $invoiceNo,
            ]);
        }

        $pdo->commit();
        $results[] = [
            'client_tx_id' => $clientTxId,
            'status'       => 'synced',
            'invoice_no'   => $invoiceNo,
            'sale_id'      => $saleId,
        ];
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $results[] = [
            'client_tx_id' => $clientTxId,
            'status'       => 'error',
            'message'      => $e->getMessage(),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $results[] = [
            'client_tx_id' => $clientTxId,
            'status'       => 'error',
            'message'      => 'Gagal menyimpan transaksi ke database.',
        ];
    }
}

echo json_encode(['results' => $results]);
