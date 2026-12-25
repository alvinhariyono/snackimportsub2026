<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function input_json(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}

function sync_purchasing_and_order_totals(PDO $pdo, int $batchId, ?int $orderId = null): void {
    // 1. Hitung ulang kebutuhan purchasing per produk di batch
    $stmt = $pdo->prepare("
        SELECT product_id,
               COALESCE(SUM(CASE WHEN item_status != 'out_of_stock' THEN qty_ordered ELSE 0 END), 0) AS qty_needed
        FROM order_items
        WHERE batch_id = ? AND deleted_at IS NULL
        GROUP BY product_id
    ");
    $stmt->execute([$batchId]);
    $neededMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $neededMap[(int)$row['product_id']] = (int)$row['qty_needed'];
    }

    // Update qty_needed pada purchasing_items yang sudah ada
    $existing = $pdo->prepare('SELECT id, product_id, qty_bought, qty_unavailable FROM purchasing_items WHERE batch_id = ?');
    $existing->execute([$batchId]);
    foreach ($existing->fetchAll() as $pi) {
        $pid = (int)$pi['product_id'];
        $need = $neededMap[$pid] ?? 0;
        $bought = (int)$pi['qty_bought'];
        $unavail = (int)$pi['qty_unavailable'];
        $status = ($bought + $unavail >= $need && $need > 0) ? 'completed' : (($bought > 0 || $unavail > 0) ? 'partial' : 'pending');
        $upd = $pdo->prepare('UPDATE purchasing_items SET qty_needed = ?, status = ? WHERE id = ?');
        $upd->execute([$need, $status, (int)$pi['id']]);
        unset($neededMap[$pid]);
    }

    // Insert produk baru ke purchasing_items
    foreach ($neededMap as $pid => $need) {
        $bp = $pdo->prepare('SELECT buy_price_idr FROM batch_products WHERE batch_id = ? AND product_id = ? AND deleted_at IS NULL');
        $bp->execute([$batchId, $pid]);
        $buyRef = (float)($bp->fetchColumn() ?: 0);

        $ins = $pdo->prepare("
            INSERT INTO purchasing_items (batch_id, product_id, qty_needed, currency, fx_rate, unit_price_fx, unit_price_idr, total_buy_idr, status)
            VALUES (?, ?, ?, 'IDR', 1.0000, ?, ?, 0.00, 'pending')
        ");
        $ins->execute([$batchId, $pid, $need, $buyRef, $buyRef]);
    }

    // 2. Recalc payment_status pada order terkait
    if ($orderId !== null) {
        $ord = $pdo->prepare('SELECT paid_amount_idr FROM orders WHERE id = ?');
        $ord->execute([$orderId]);
        $paid = (float)($ord->fetchColumn() ?: 0);

        $bill = $pdo->prepare("
            SELECT COALESCE(SUM(qty_ordered * sell_price_snapshot_idr), 0)
            FROM order_items
            WHERE order_id = ? AND deleted_at IS NULL AND item_status != 'out_of_stock'
        ");
        $bill->execute([$orderId]);
        $billable = (float)($bill->fetchColumn() ?: 0);

        $payStatus = 'unpaid';
        if ($paid <= 0) $payStatus = 'unpaid';
        elseif ($paid < $billable) $payStatus = 'partial';
        elseif (abs($paid - $billable) < 0.01) $payStatus = 'paid';
        else $payStatus = 'overpaid';

        $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?')->execute([$payStatus, $orderId]);
    }
}

try {
    $pdo = db();

    if ($action === 'login' && $method === 'POST') {
        $d = input_json();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([trim((string)($d['username'] ?? ''))]);
        $user = $stmt->fetch();
        if (!$user || !password_verify((string)($d['password'] ?? ''), $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Username atau password salah']);
            exit;
        }
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        echo json_encode(['ok' => true, 'user' => $user]);
        exit;
    }

    if ($action === 'logout') {
        session_destroy();
        echo json_encode(['ok' => true]);
        exit;
    }

    $user = require_login();

    if ($action === 'bootstrap') {
        $batches = $pdo->query('SELECT * FROM batches WHERE deleted_at IS NULL ORDER BY id DESC')->fetchAll();
        $customers = $pdo->query('SELECT * FROM customers WHERE deleted_at IS NULL ORDER BY (tier="priority") DESC, name ASC')->fetchAll();
        $products = $pdo->query('SELECT * FROM products WHERE deleted_at IS NULL ORDER BY name ASC')->fetchAll();
        echo json_encode(['ok' => true, 'user' => $user, 'batches' => $batches, 'customers' => $customers, 'products' => $products]);
        exit;
    }

    if ($action === 'save_batch' && $method === 'POST') {
        $d = input_json();
        $id = (int)($d['id'] ?? 0);
        if ($id > 0) {
            require_super_admin();
            $stmt = $pdo->prepare('UPDATE batches SET code=?, origin_city=?, start_date=?, end_date=?, status=? WHERE id=?');
            $stmt->execute([$d['code'], $d['origin_city'], $d['start_date'], $d['end_date'], $d['status'] ?? 'open', $id]);
            write_audit((int)$user['id'], 'update', 'batches', $id, $d);
        } else {
            $stmt = $pdo->prepare('INSERT INTO batches (code, origin_city, start_date, end_date, status) VALUES (?,?,?,?,?)');
            $stmt->execute([$d['code'], $d['origin_city'], $d['start_date'], $d['end_date'], $d['status'] ?? 'open']);
            $id = (int)$pdo->lastInsertId();
            write_audit((int)$user['id'], 'create', 'batches', $id, $d);
        }
        echo json_encode(['ok' => true, 'id' => $id]);
        exit;
    }

    if ($action === 'save_customer' && $method === 'POST') {
        $d = input_json();
        $id = (int)($d['id'] ?? 0);
        if ($id > 0) {
            require_super_admin();
            $stmt = $pdo->prepare('UPDATE customers SET name=?, city=?, address=?, tier=?, notes=? WHERE id=?');
            $stmt->execute([$d['name'], $d['city'], $d['address'], $d['tier'] ?? 'regular', $d['notes'] ?? '', $id]);
            write_audit((int)$user['id'], 'update', 'customers', $id, $d);
        } else {
            $stmt = $pdo->prepare('INSERT INTO customers (name, city, address, tier, notes) VALUES (?,?,?,?,?)');
            $stmt->execute([$d['name'], $d['city'], $d['address'], $d['tier'] ?? 'regular', $d['notes'] ?? '']);
            $id = (int)$pdo->lastInsertId();
            write_audit((int)$user['id'], 'create', 'customers', $id, $d);
        }
        echo json_encode(['ok' => true, 'id' => $id]);
        exit;
    }

    if ($action === 'save_batch_product' && $method === 'POST') {
        $d = input_json();
        $batchId = (int)$d['batch_id'];
        $productId = (int)$d['product_id'];
        $buy = (float)$d['buy_price_idr'];
        $sell = (float)$d['sell_price_idr'];
        $weight = (float)($d['weight_kg_ref'] ?? 0);

        $chk = $pdo->prepare('SELECT id FROM batch_products WHERE batch_id=? AND product_id=?');
        $chk->execute([$batchId, $productId]);
        $exists = $chk->fetchColumn();
        if ($exists) {
            require_super_admin();
            $stmt = $pdo->prepare('UPDATE batch_products SET buy_price_idr=?, sell_price_idr=?, weight_kg_ref=?, deleted_at=NULL WHERE id=?');
            $stmt->execute([$buy, $sell, $weight, (int)$exists]);
            write_audit((int)$user['id'], 'update', 'batch_products', (int)$exists, $d);
        } else {
            $stmt = $pdo->prepare('INSERT INTO batch_products (batch_id, product_id, buy_price_idr, sell_price_idr, weight_kg_ref) VALUES (?,?,?,?,?)');
            $stmt->execute([$batchId, $productId, $buy, $sell, $weight]);
            write_audit((int)$user['id'], 'create', 'batch_products', (int)$pdo->lastInsertId(), $d);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'batch_products') {
        $batchId = (int)($_GET['batch_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT bp.*, p.sku, p.name, p.category
            FROM batch_products bp
            JOIN products p ON p.id = bp.product_id
            WHERE bp.batch_id = ? AND bp.deleted_at IS NULL AND p.deleted_at IS NULL
        ");
        $stmt->execute([$batchId]);
        echo json_encode(['ok' => true, 'items' => $stmt->fetchAll()]);
        exit;
    }

    if ($action === 'save_expense' && $method === 'POST') {
        $d = input_json();
        $id = (int)($d['id'] ?? 0);
        if ($id > 0) {
            require_super_admin();
            $stmt = $pdo->prepare('UPDATE batch_expenses SET expense_type=?, amount_idr=?, weight_kg=?, notes=? WHERE id=?');
            $stmt->execute([$d['expense_type'], (float)$d['amount_idr'], $d['weight_kg'] !== '' ? (float)$d['weight_kg'] : null, $d['notes'] ?? '', $id]);
            write_audit((int)$user['id'], 'update', 'batch_expenses', $id, $d);
        } else {
            $stmt = $pdo->prepare('INSERT INTO batch_expenses (batch_id, expense_type, amount_idr, weight_kg, notes) VALUES (?,?,?,?,?)');
            $stmt->execute([(int)$d['batch_id'], $d['expense_type'], (float)$d['amount_idr'], $d['weight_kg'] !== '' ? (float)$d['weight_kg'] : null, $d['notes'] ?? '']);
            write_audit((int)$user['id'], 'create', 'batch_expenses', (int)$pdo->lastInsertId(), $d);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'orders') {
        $batchId = (int)($_GET['batch_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT o.*, c.name AS customer_name, c.city, c.tier,
                   os.courier_brand, os.tracking_no, os.packing_photo_path, os.shipping_status,
                   COALESCE((SELECT SUM(oi.qty_ordered * oi.sell_price_snapshot_idr) FROM order_items oi WHERE oi.order_id = o.id AND oi.deleted_at IS NULL AND oi.item_status != 'out_of_stock'), 0) AS billable_total_idr
            FROM orders o
            JOIN customers c ON c.id = o.customer_id
            LEFT JOIN order_shipments os ON os.order_id = o.id AND os.deleted_at IS NULL
            WHERE o.batch_id = ? AND o.deleted_at IS NULL
            ORDER BY (c.tier='priority') DESC, o.id DESC
        ");
        $stmt->execute([$batchId]);
        $orders = $stmt->fetchAll();
        foreach ($orders as &$ord) {
            $it = $pdo->prepare("
                SELECT oi.*, p.sku, p.name
                FROM order_items oi
                JOIN products p ON p.id = oi.product_id
                WHERE oi.order_id = ? AND oi.deleted_at IS NULL
            ");
            $it->execute([(int)$ord['id']]);
            $ord['items'] = $it->fetchAll();
        }
        echo json_encode(['ok' => true, 'orders' => $orders]);
        exit;
    }

    if ($action === 'upsert_order_item' && $method === 'POST') {
        $d = input_json();
        $batchId = (int)$d['batch_id'];
        $customerId = (int)$d['customer_id'];
        $productId = (int)$d['product_id'];
        $qtyOrdered = max(0, (int)$d['qty_ordered']);
        $itemStatus = $d['item_status'] ?? 'pending';

        $pdo->beginTransaction();
        $ordStmt = $pdo->prepare('SELECT id, invoice_no FROM orders WHERE batch_id=? AND customer_id=? AND deleted_at IS NULL LIMIT 1');
        $ordStmt->execute([$batchId, $customerId]);
        $ord = $ordStmt->fetch();

        if (!$ord) {
            $inv = 'INV-B' . $batchId . '-C' . $customerId . '-' . substr(uniqid(), -4);
            $ins = $pdo->prepare('INSERT INTO orders (invoice_no, batch_id, customer_id, status) VALUES (?,?,?,?)');
            $ins->execute([$inv, $batchId, $customerId, 'active']);
            $orderId = (int)$pdo->lastInsertId();
        } else {
            $orderId = (int)$ord['id'];
        }

        // Ambil harga jual di batch
        $bp = $pdo->prepare('SELECT sell_price_idr FROM batch_products WHERE batch_id=? AND product_id=?');
        $bp->execute([$batchId, $productId]);
        $sellPrice = (float)($bp->fetchColumn() ?: 0);

        $oiStmt = $pdo->prepare('SELECT id FROM order_items WHERE order_id=? AND product_id=? AND deleted_at IS NULL LIMIT 1');
        $oiStmt->execute([$orderId, $productId]);
        $oiId = $oiStmt->fetchColumn();

        if ($qtyOrdered === 0) {
            if ($oiId) {
                require_super_admin();
                $pdo->prepare('UPDATE order_items SET deleted_at = NOW() WHERE id=?')->execute([(int)$oiId]);
            }
        } elseif ($oiId) {
            $pdo->prepare('UPDATE order_items SET qty_ordered=?, item_status=?, sell_price_snapshot_idr=? WHERE id=?')
                ->execute([$qtyOrdered, $itemStatus, $sellPrice, (int)$oiId]);
        } else {
            $pdo->prepare('INSERT INTO order_items (order_id, batch_id, product_id, qty_ordered, item_status, sell_price_snapshot_idr) VALUES (?,?,?,?,?,?)')
                ->execute([$orderId, $batchId, $productId, $qtyOrdered, $itemStatus, $sellPrice]);
        }

        sync_purchasing_and_order_totals($pdo, $batchId, $orderId);
        $pdo->commit();
        echo json_encode(['ok' => true, 'order_id' => $orderId]);
        exit;
    }

    if ($action === 'update_order_payment_status' && $method === 'POST') {
        $d = input_json();
        $orderId = (int)$d['order_id'];
        $paidAmount = max(0, (float)$d['paid_amount_idr']);
        $newStatus = $d['status'] ?? 'active';

        $ord = $pdo->prepare('SELECT batch_id, status FROM orders WHERE id=?');
        $ord->execute([$orderId]);
        $row = $ord->fetch();
        if (!$row) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Order tidak ditemukan']);
            exit;
        }
        if ($row['status'] === 'done' && $newStatus !== 'done' && $user['role'] !== 'admin_super') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Hanya admin_super yang bisa membuka kembali order done']);
            exit;
        }

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE orders SET paid_amount_idr=?, status=? WHERE id=?')->execute([$paidAmount, $newStatus, $orderId]);
        sync_purchasing_and_order_totals($pdo, (int)$row['batch_id'], $orderId);
        write_audit((int)$user['id'], 'payment_status', 'orders', $orderId, ['paid' => $paidAmount, 'status' => $newStatus]);
        $pdo->commit();
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'purchasing') {
        $batchId = (int)($_GET['batch_id'] ?? 0);
        sync_purchasing_and_order_totals($pdo, $batchId, null);
        $stmt = $pdo->prepare("
            SELECT pi.*, p.sku, p.name,
                   GREATEST(pi.qty_needed - pi.qty_bought - pi.qty_unavailable, 0) AS qty_remaining
            FROM purchasing_items pi
            JOIN products p ON p.id = pi.product_id
            WHERE pi.batch_id = ? AND p.deleted_at IS NULL
            ORDER BY qty_remaining DESC, p.name ASC
        ");
        $stmt->execute([$batchId]);
        echo json_encode(['ok' => true, 'items' => $stmt->fetchAll()]);
        exit;
    }

    if ($action === 'save_purchasing' && $method === 'POST') {
        $d = input_json();
        $id = (int)$d['id'];
        $qtyBought = max(0, (int)$d['qty_bought']);
        $qtyUnavail = max(0, (int)$d['qty_unavailable']);
        $currency = strtoupper(trim((string)($d['currency'] ?? 'IDR')));
        $fxRate = max(0.0001, (float)$d['fx_rate']);
        $unitPriceFx = max(0, (float)$d['unit_price_fx']);

        $unitIdr = round($unitPriceFx * $fxRate, 2);
        $totalBuyIdr = round($qtyBought * $unitIdr, 2);

        $row = $pdo->prepare('SELECT qty_needed, batch_id, product_id FROM purchasing_items WHERE id=?');
        $row->execute([$id]);
        $pi = $row->fetch();
        if (!$pi) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Item purchasing tidak ditemukan']);
            exit;
        }

        $need = (int)$pi['qty_needed'];
        $status = ($qtyBought + $qtyUnavail >= $need && $need > 0) ? 'completed' : (($qtyBought > 0 || $qtyUnavail > 0) ? 'partial' : 'pending');

        $pdo->beginTransaction();
        $pdo->prepare("
            UPDATE purchasing_items
            SET qty_bought=?, qty_unavailable=?, currency=?, fx_rate=?, unit_price_fx=?, unit_price_idr=?, total_buy_idr=?, status=?
            WHERE id=?
        ")->execute([$qtyBought, $qtyUnavail, $currency, $fxRate, $unitPriceFx, $unitIdr, $totalBuyIdr, $status, $id]);

        if ($qtyUnavail > 0) {
            $pdo->prepare("UPDATE order_items SET item_status='out_of_stock' WHERE batch_id=? AND product_id=? AND deleted_at IS NULL")
                ->execute([(int)$pi['batch_id'], (int)$pi['product_id']]);
        }

        // Recalc semua order di batch ini bila ada out_of_stock
        $ords = $pdo->prepare('SELECT id FROM orders WHERE batch_id=? AND deleted_at IS NULL');
        $ords->execute([(int)$pi['batch_id']]);
        foreach ($ords->fetchAll() as $o) {
            sync_purchasing_and_order_totals($pdo, (int)$pi['batch_id'], (int)$o['id']);
        }
        write_audit((int)$user['id'], 'save_purchasing', 'purchasing_items', $id, $d);
        $pdo->commit();
        echo json_encode(['ok' => true, 'unit_price_idr' => $unitIdr, 'total_buy_idr' => $totalBuyIdr]);
        exit;
    }

    if ($action === 'save_shipment' && $method === 'POST') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $courier = trim((string)($_POST['courier_brand'] ?? ''));
        $tracking = trim((string)($_POST['tracking_no'] ?? ''));

        if ($orderId <= 0 || $courier === '' || $tracking === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Order, brand logistik, dan nomor resi wajib diisi']);
            exit;
        }

        $chkExisting = $pdo->prepare('SELECT id FROM order_shipments WHERE order_id=? AND deleted_at IS NULL');
        $chkExisting->execute([$orderId]);
        $existingId = $chkExisting->fetchColumn();
        if ($existingId && $user['role'] !== 'admin_super') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Resi sudah tersimpan; edit hanya untuk admin_super']);
            exit;
        }

        if (empty($_FILES['packing_photo']['tmp_name'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Foto hasil packing wajib diupload']);
            exit;
        }

        $ext = strtolower(pathinfo($_FILES['packing_photo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Format foto harus JPG/PNG/WEBP']);
            exit;
        }

        $dir = __DIR__ . '/uploads/packing';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $fileName = 'pack_' . $orderId . '_' . time() . '.' . $ext;
        $dest = $dir . '/' . $fileName;
        if (!move_uploaded_file($_FILES['packing_photo']['tmp_name'], $dest)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan file foto']);
            exit;
        }
        $relPath = 'uploads/packing/' . $fileName;

        $stmt = $pdo->prepare("
            INSERT INTO order_shipments (order_id, courier_brand, tracking_no, packing_photo_path, shipping_status, packed_by, shipped_at)
            VALUES (?,?,?,?, 'shipped', ?, NOW())
            ON DUPLICATE KEY UPDATE courier_brand=VALUES(courier_brand), tracking_no=VALUES(tracking_no),
              packing_photo_path=VALUES(packing_photo_path), shipping_status='shipped', packed_by=VALUES(packed_by), shipped_at=NOW()
        ");
        $stmt->execute([$orderId, $courier, $tracking, $relPath, (int)$user['id']]);
        write_audit((int)$user['id'], 'save_shipment', 'order_shipments', $orderId, ['courier' => $courier, 'tracking' => $tracking]);
        echo json_encode(['ok' => true, 'packing_photo_path' => $relPath]);
        exit;
    }

    if ($action === 'soft_delete' && $method === 'POST') {
        require_super_admin();
        $d = input_json();
        $table = $d['table'] ?? '';
        $id = (int)($d['id'] ?? 0);
        $allowed = ['customers', 'products', 'batches', 'batch_expenses', 'orders'];
        if (!in_array($table, $allowed, true) || $id <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Target soft delete tidak valid']);
            exit;
        }
        $pdo->prepare("UPDATE {$table} SET deleted_at = NOW() WHERE id = ?")->execute([$id]);
        write_audit((int)$user['id'], 'soft_delete', $table, $id, []);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'revenue') {
        $mode = $_GET['mode'] ?? 'batch'; // batch | month | year
        $batchId = (int)($_GET['batch_id'] ?? 0);

        if ($mode === 'batch') {
            $sql = "
                SELECT b.id, b.code AS label, b.origin_city,
                       COALESCE(SUM(ord_sum.billable_total_idr), 0) AS estimated_sales_idr,
                       COALESCE(SUM(ord_sum.paid_amount_idr), 0) AS paid_idr,
                       COALESCE(SUM(GREATEST(ord_sum.billable_total_idr - ord_sum.paid_amount_idr, 0)), 0) AS unpaid_idr,
                       COALESCE((SELECT SUM(pi.total_buy_idr) FROM purchasing_items pi WHERE pi.batch_id = b.id), 0) AS purchasing_idr,
                       COALESCE((SELECT SUM(be.amount_idr) FROM batch_expenses be WHERE be.batch_id = b.id AND be.deleted_at IS NULL), 0) AS expenses_idr
                FROM batches b
                LEFT JOIN (
                    SELECT o.id, o.batch_id, o.paid_amount_idr,
                           COALESCE((SELECT SUM(oi.qty_ordered * oi.sell_price_snapshot_idr) FROM order_items oi WHERE oi.order_id = o.id AND oi.deleted_at IS NULL AND oi.item_status != 'out_of_stock'), 0) AS billable_total_idr
                    FROM orders o
                    WHERE o.deleted_at IS NULL AND o.status != 'cancelled'
                ) ord_sum ON ord_sum.batch_id = b.id
                WHERE b.deleted_at IS NULL
                " . ($batchId > 0 ? " AND b.id = ?" : "") . "
                GROUP BY b.id, b.code, b.origin_city
                ORDER BY b.id DESC
            ";
            $stmt = $pdo->prepare($sql);
            $batchId > 0 ? $stmt->execute([$batchId]) : $stmt->execute();
            $rows = $stmt->fetchAll();
        } else {
            $fmt = $mode === 'year' ? '%Y' : '%Y-%m';
            $sql = "
                SELECT DATE_FORMAT(o.created_at, '{$fmt}') AS label,
                       COALESCE(SUM(ord_sum.billable_total_idr), 0) AS estimated_sales_idr,
                       COALESCE(SUM(o.paid_amount_idr), 0) AS paid_idr,
                       COALESCE(SUM(GREATEST(ord_sum.billable_total_idr - o.paid_amount_idr, 0)), 0) AS unpaid_idr,
                       0 AS purchasing_idr,
                       0 AS expenses_idr
                FROM orders o
                JOIN (
                    SELECT o2.id,
                           COALESCE((SELECT SUM(oi.qty_ordered * oi.sell_price_snapshot_idr) FROM order_items oi WHERE oi.order_id = o2.id AND oi.deleted_at IS NULL AND oi.item_status != 'out_of_stock'), 0) AS billable_total_idr
                    FROM orders o2
                    WHERE o2.deleted_at IS NULL AND o2.status != 'cancelled'
                ) ord_sum ON ord_sum.id = o.id
                WHERE o.deleted_at IS NULL AND o.status != 'cancelled'
                GROUP BY label
                ORDER BY label DESC
            ";
            $rows = $pdo->query($sql)->fetchAll();
        }

        foreach ($rows as &$r) {
            $r['net_profit_idr'] = (float)$r['estimated_sales_idr'] - (float)$r['purchasing_idr'] - (float)$r['expenses_idr'];
        }
        echo json_encode(['ok' => true, 'rows' => $rows]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Action tidak dikenal']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}