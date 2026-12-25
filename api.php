<?php
// =========================================================================
// BACKEND REST API — SNACKIMPORTSUBB ADMIN WEBSITE 2027
// Direct MySQL (PDO) — Hostinger Database: u876476966_snackimportsub
// =========================================================================

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Actor-Role');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// --- KONFIGURASI DATABASE HOSTING ---
$db_host = 'localhost';
$db_port = '3306';
$db_name = 'u876476966_snackimportsub';
$db_user = 'u876476966_snackimportsub';
$db_pass = '#Ines1234567890';

try {
    $dsn = "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Koneksi database MySQL gagal: ' . $e->getMessage()
    ]);
    exit;
}

// --- HELPER ---
function genId($prefix) {
    return $prefix . '-' . strtoupper(substr(md5(uniqid((string)mt_rand(), true)), 0, 12));
}

function logAudit($pdo, $role, $actionText) {
    try {
        $stmt = $pdo->prepare("INSERT INTO audit_logs (id, actor_role, action) VALUES (?, ?, ?)");
        $stmt->execute([genId('LOG'), $role, $actionText]);
    } catch (Exception $e) {
        // Abaikan jika gagal log agar transaksi utama tetap jalan
    }
}

function saveBase64ProductImage($base64String, $productId) {
    if (empty($base64String)) return null;
    if (!preg_match('/^data:image\/(\w+);base64,/', $base64String, $type)) {
        return null;
    }
    $data = substr($base64String, strpos($base64String, ',') + 1);
    $ext = strtolower($type[1]);
    if ($ext === 'jpeg') $ext = 'jpg';
    if (!in_array($ext, ['jpg', 'png', 'webp', 'gif'])) {
        $ext = 'jpg';
    }
    $decoded = base64_decode($data);
    if ($decoded === false) return null;

    $dir = __DIR__ . '/uploads/products';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fileName = $productId . '-' . time() . '.' . $ext;
    $filePath = $dir . '/' . $fileName;
    if (file_put_contents($filePath, $decoded) !== false) {
        return 'uploads/products/' . $fileName;
    }
    return null;
}

$action = $_GET['action'] ?? '';
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true) ?? [];
$actorRole = $_SERVER['HTTP_X_ACTOR_ROLE'] ?? ($input['actor_role'] ?? 'OWNER');

// --- ROUTING ENDPOINT ---
try {
    switch ($action) {
        // 1. AMBIL SEMUA DATA (GET ALL)
        case 'get_all':
            $batches = $pdo->query("SELECT * FROM batches ORDER BY created_at DESC")->fetchAll();
            $customers = $pdo->query("SELECT * FROM customers WHERE is_active = 1 ORDER BY created_at DESC")->fetchAll();
            $products = $pdo->query("
                SELECT p.*,
                  (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.created_at DESC LIMIT 1) AS image_url
                FROM products p
                WHERE p.is_active = 1
                ORDER BY p.created_at DESC
            ")->fetchAll();
            $orders = $pdo->query("
                SELECT o.*, c.name AS customer_name
                FROM orders o
                LEFT JOIN customers c ON o.customer_id = c.id
                ORDER BY o.created_at DESC
            ")->fetchAll();
            $purchases = $pdo->query("SELECT * FROM purchases ORDER BY created_at DESC")->fetchAll();
            $trips = $pdo->query("SELECT * FROM trips ORDER BY created_at DESC")->fetchAll();
            $packings = $pdo->query("SELECT * FROM packings ORDER BY updated_at DESC")->fetchAll();
            $shippings = $pdo->query("SELECT * FROM shippings ORDER BY created_at DESC")->fetchAll();
            $invoices = $pdo->query("SELECT * FROM invoices ORDER BY created_at DESC")->fetchAll();
            $hppHistory = $pdo->query("SELECT * FROM hpp_per_kg_history ORDER BY created_at DESC")->fetchAll();
            $auditLogs = $pdo->query("SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 50")->fetchAll();

            echo json_encode([
                'success' => true,
                'data' => [
                    'batches' => $batches,
                    'customers' => $customers,
                    'products' => $products,
                    'orders' => $orders,
                    'purchases' => $purchases,
                    'trips' => $trips,
                    'packings' => $packings,
                    'shippings' => $shippings,
                    'invoices' => $invoices,
                    'hppHistory' => $hppHistory,
                    'auditLogs' => $auditLogs,
                ]
            ]);
            break;

        // 2. ORDER MANAGEMENT
        case 'save_order':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = genId('ORD');
            $orderNum = 'ORD-' . date('Ymd') . '-' . rand(100, 999);
            $productId = !empty($input['productId']) ? $input['productId'] : null;
            $stmt = $pdo->prepare("
                INSERT INTO orders (id, order_number, customer_id, batch_id, product_id, order_date, product_name, variant, qty, unit_price_idr, note, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Order Aktif')
            ");
            $stmt->execute([
                $id,
                $orderNum,
                $input['customerId'],
                $input['batchId'],
                $productId,
                $input['orderDate'] ?? date('Y-m-d'),
                trim($input['productName']),
                trim($input['variant'] ?? ''),
                intval($input['qty'] ?? 1),
                floatval($input['unitPriceIdr'] ?? 0),
                trim($input['note'] ?? '')
            ]);
            logAudit($pdo, $actorRole, "Membuat order baru $orderNum (" . trim($input['productName']) . ")");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'toggle_order_status':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $newStatus = ($input['status'] === 'Sudah Dikirim') ? 'Sudah Dikirim' : 'Order Aktif';
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $input['id']]);
            logAudit($pdo, $actorRole, "Mengubah status order {$input['id']} menjadi $newStatus");
            echo json_encode(['success' => true]);
            break;

        // 3. CUSTOMER DATABASE
        case 'save_customer':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = genId('CUST');
            $cat = ($input['category'] ?? 'Reguler') === 'Priority' ? 'Priority' : 'Reguler';
            $stmt = $pdo->prepare("
                INSERT INTO customers (id, name, whatsapp, city, category, note, is_active)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $id,
                trim($input['name']),
                trim($input['whatsapp']),
                trim($input['city'] ?? ''),
                $cat,
                trim($input['note'] ?? '')
            ]);
            if (!empty($input['address'])) {
                $stmtAddr = $pdo->prepare("
                    INSERT INTO customer_addresses (id, customer_id, recipient_name, recipient_phone, full_address, is_default)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $stmtAddr->execute([
                    genId('ADDR'),
                    $id,
                    trim($input['name']),
                    trim($input['whatsapp']),
                    trim($input['address'])
                ]);
            }
            logAudit($pdo, $actorRole, "Menambahkan customer: " . trim($input['name']));
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'update_customer':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $cat = ($input['category'] ?? 'Reguler') === 'Priority' ? 'Priority' : 'Reguler';
            $stmt = $pdo->prepare("
                UPDATE customers SET name = ?, whatsapp = ?, city = ?, category = ?, note = ? WHERE id = ?
            ");
            $stmt->execute([
                trim($input['name']),
                trim($input['whatsapp']),
                trim($input['city'] ?? ''),
                $cat,
                trim($input['note'] ?? ''),
                $input['id']
            ]);
            logAudit($pdo, $actorRole, "Memperbarui data customer: " . trim($input['name']));
            echo json_encode(['success' => true]);
            break;

        case 'delete_customer':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $stmt = $pdo->prepare("UPDATE customers SET is_active = 0 WHERE id = ?");
            $stmt->execute([$input['id']]);
            logAudit($pdo, $actorRole, "Soft delete customer ID: {$input['id']}");
            echo json_encode(['success' => true]);
            break;

        // 4. PRODUCT MASTER (TAMBAH, EDIT, UPLOAD FOTO, SOFT DELETE)
        case 'save_product':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = genId('PRD');
            $sku = 'SKU-' . rand(10000, 99999);
            $stmt = $pdo->prepare("
                INSERT INTO products (id, sku, name, category, variant, cost_original, currency, manual_rate, sell_price_idr, weight_gram, is_active)
                VALUES (?, ?, ?, 'Umum', ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $id,
                $sku,
                trim($input['name']),
                trim($input['variant'] ?? 'Standard'),
                floatval($input['costOriginal'] ?? 0),
                trim($input['currency'] ?? 'JPY'),
                floatval($input['manualRate'] ?? 1),
                floatval($input['sellPriceIdr'] ?? 0),
                intval($input['weightGram'] ?? 0)
            ]);

            if (!empty($input['imageBase64'])) {
                $imgPath = saveBase64ProductImage($input['imageBase64'], $id);
                if ($imgPath) {
                    $stmtImg = $pdo->prepare("INSERT INTO product_images (id, product_id, image_url, image_type) VALUES (?, ?, ?, 'PRODUCT')");
                    $stmtImg->execute([genId('IMG'), $id, $imgPath]);
                }
            }
            logAudit($pdo, $actorRole, "Menambahkan produk: " . trim($input['name']) . " ($sku)");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'update_product':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = $input['id'];
            $stmt = $pdo->prepare("
                UPDATE products
                SET name = ?, variant = ?, cost_original = ?, currency = ?, manual_rate = ?, sell_price_idr = ?, weight_gram = ?
                WHERE id = ?
            ");
            $stmt->execute([
                trim($input['name']),
                trim($input['variant'] ?? 'Standard'),
                floatval($input['costOriginal'] ?? 0),
                trim($input['currency'] ?? 'JPY'),
                floatval($input['manualRate'] ?? 1),
                floatval($input['sellPriceIdr'] ?? 0),
                intval($input['weightGram'] ?? 0),
                $id
            ]);

            if (!empty($input['imageBase64'])) {
                $imgPath = saveBase64ProductImage($input['imageBase64'], $id);
                if ($imgPath) {
                    $stmtImg = $pdo->prepare("INSERT INTO product_images (id, product_id, image_url, image_type) VALUES (?, ?, ?, 'PRODUCT')");
                    $stmtImg->execute([genId('IMG'), $id, $imgPath]);
                }
            }
            logAudit($pdo, $actorRole, "Memperbarui produk: " . trim($input['name']) . " ($id)");
            echo json_encode(['success' => true]);
            break;

        case 'delete_product':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $stmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE id = ?");
            $stmt->execute([$input['id']]);
            logAudit($pdo, $actorRole, "Soft delete produk ID: {$input['id']}");
            echo json_encode(['success' => true]);
            break;

        // 6. PURCHASING & SUPPLIER
        case 'save_purchase':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = genId('PUR');
            $stmt = $pdo->prepare("
                INSERT INTO purchases (id, batch_id, supplier_name, transaction_date, product_name, variant, qty, currency, amount_original, actual_rate, payment_method, funding_source)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $id,
                $input['batchId'],
                trim($input['supplier']),
                $input['date'] ?? date('Y-m-d'),
                trim($input['productName']),
                trim($input['variant'] ?? ''),
                intval($input['qty'] ?? 1),
                trim($input['currency'] ?? 'JPY'),
                floatval($input['amount'] ?? 0),
                floatval($input['actualRate'] ?? 1),
                trim($input['paymentMethod'] ?? 'Cash'),
                !empty($input['fundingSource']) ? trim($input['fundingSource']) : null
            ]);
            logAudit($pdo, $actorRole, "Mencatat pembelian: " . trim($input['productName']));
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        // 8. PACKING MANAGEMENT (OWNER & EMPLOYEE)
        case 'save_packing':
            $id = genId('PCK');
            $stmt = $pdo->prepare("
                INSERT INTO packings (id, order_id, qty_ordered, qty_available, qty_packed)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $id,
                $input['orderId'],
                intval($input['ordered'] ?? 0),
                intval($input['available'] ?? 0),
                intval($input['packed'] ?? 0)
            ]);
            logAudit($pdo, $actorRole, "Update packing untuk order {$input['orderId']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        // 11. FINANCE & ACCOUNTING (HPP PER KG)
        case 'save_hpp':
            if ($actorRole !== 'OWNER') throw new Exception('Akses ditolak.');
            $id = genId('HPP');
            $stmt = $pdo->prepare("
                INSERT INTO hpp_per_kg_history (id, batch_id, cost_other, total_weight_kg)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $id,
                $input['batchId'],
                floatval($input['totalCost'] ?? 0),
                floatval($input['totalWeightKg'] ?? 1)
            ]);
            logAudit($pdo, $actorRole, "Menyimpan kalkulasi HPP/KG untuk batch {$input['batchId']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Action API tidak dikenali.']);
            break;
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}