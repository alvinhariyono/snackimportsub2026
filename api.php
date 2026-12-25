<?php

/**
 * BACKEND API — SNACKIMPORTSUBB ADMIN WEBSITE 2027 (PHP + MySQL PDO)
 * Letakkan file ini satu folder dengan index.html di server PHP (XAMPP/Laragon/Hosting)
 * Pastikan database `schema.sql` sudah diimpor ke MySQL.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Konfigurasi koneksi MySQL
$DB_HOST = 'localhost';
$DB_PORT = '3306';
$DB_NAME = 'u876476966_snackimportsub';
$DB_USER = 'u876476966_snackimportsub';
$DB_PASS = '#Ines1234567890';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi MySQL gagal: ' . $e->getMessage()]);
    exit;
}

$action = $_GET['action'] ?? '';
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$role   = $input['actor_role'] ?? 'EMPLOYEE';

// Fungsi bantu catat Audit Log
function writeAuditLog(PDO $pdo, string $role, string $actionText): void
{
    $stmt = $pdo->prepare("INSERT INTO audit_logs (id, actor_role, action) VALUES (?, ?, ?)");
    $stmt->execute(['LOG-' . uniqid(), $role, $actionText]);
}

// Fungsi bantu proteksi RBAC Server-Side
function requireOwner(string $role): void
{
    if ($role !== 'OWNER') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak. Hanya OWNER yang diizinkan.']);
        exit;
    }
}

try {
    switch ($action) {
            // --- GET ALL ORDERS ---
        case 'get_orders':
            requireOwner($role);
            $stmt = $pdo->query("SELECT o.*, c.name AS customer_name FROM orders o LEFT JOIN customers c ON o.customer_id = c.id ORDER BY o.created_at DESC");
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

            // --- SAVE ORDER (MODUL 2) ---
        case 'save_order':
            requireOwner($role);
            $id = $input['id'] ?? ('ORD-' . uniqid());
            $stmt = $pdo->prepare("INSERT INTO orders (id, order_number, customer_id, batch_id, order_date, product_name, variant, qty, unit_price_idr, shipping_address_snapshot, note, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Order Aktif')");
            $stmt->execute([
                $id, $id,
                $input['customerId'] ?? '',
                $input['batchId'] ?? 'BATCH-001',
                $input['orderDate'] ?? date('Y-m-d'),
                $input['productName'] ?? '',
                $input['variant'] ?? '',
                (int)($input['qty'] ?? 1),
                (float)($input['unitPriceIdr'] ?? 0),
                $input['shippingAddressSnapshot'] ?? '',
                $input['note'] ?? '',
            ]);
            writeAuditLog($pdo, $role, "Menyimpan Order $id");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

            // --- TOGGLE STATUS ORDER (MODUL 2) ---
        case 'toggle_order_status':
            requireOwner($role);
            $status = ($input['status'] ?? 'Order Aktif') === 'Sudah Dikirim' ? 'Sudah Dikirim' : 'Order Aktif';
            $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([$status, $input['id'] ?? '']);
            writeAuditLog($pdo, $role, "Mengubah status Order {$input['id']} menjadi $status");
            echo json_encode(['success' => true]);
            break;

            // --- SAVE CUSTOMER (MODUL 3) ---
        case 'save_customer':
            requireOwner($role);
            $id = $input['id'] ?? ('CUST-' . uniqid());
            $stmt = $pdo->prepare("INSERT INTO customers (id, name, whatsapp, city, note) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $input['name'] ?? '',
                $input['whatsapp'] ?? '',
                $input['city'] ?? '',
                $input['note'] ?? '',
            ]);
            if (!empty($input['address'])) {
                $stmtAddr = $pdo->prepare("INSERT INTO customer_addresses (id, customer_id, recipient_name, recipient_phone, full_address, is_default) VALUES (?, ?, ?, ?, ?, 1)");
                $stmtAddr->execute(['ADDR-' . uniqid(), $id, $input['name'] ?? '', $input['whatsapp'] ?? '', $input['address']]);
            }
            writeAuditLog($pdo, $role, "Menambah Customer {$input['name']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

            // --- SAVE PRODUCT (MODUL 4) ---
        case 'save_product':
            requireOwner($role);
            $id = $input['id'] ?? ('PRD-' . uniqid());
            $stmt = $pdo->prepare("INSERT INTO products (id, sku, name, category, variant, cost_original, currency, manual_rate, sell_price_idr, weight_gram)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $input['sku'] ?? ('SKU-' . rand(10000, 99999)),
                $input['name'] ?? '',
                $input['category'] ?? 'Snack & Makanan',
                $input['variant'] ?? 'Standard',
                (float)($input['costOriginal'] ?? 0),
                $input['currency'] ?? 'JPY',
                (float)($input['manualRate'] ?? 1),
                (float)($input['sellPriceIdr'] ?? 0),
                (int)($input['weightGram'] ?? 0),
            ]);
            writeAuditLog($pdo, $role, "Menambah Produk {$input['name']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

            // --- SAVE PURCHASE (MODUL 6) ---
        case 'save_purchase':
            requireOwner($role);
            $id = $input['id'] ?? ('PUR-' . uniqid());
            $stmt = $pdo->prepare("INSERT INTO purchases (id, batch_id, supplier_name, transaction_date, product_name, variant, qty, currency, amount_original, actual_rate, payment_method, funding_source)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $input['batchId'] ?? 'BATCH-001',
                $input['supplier'] ?? '',
                $input['date'] ?? date('Y-m-d'),
                $input['productName'] ?? '',
                $input['variant'] ?? '',
                (int)($input['qty'] ?? 1),
                $input['currency'] ?? 'JPY',
                (float)($input['amount'] ?? 0),
                (float)($input['actualRate'] ?? 1),
                $input['paymentMethod'] ?? 'Alipay',
                !empty($input['fundingSource']) ? $input['fundingSource'] : null,
            ]);
            writeAuditLog($pdo, $role, "Mencatat pembelian di {$input['supplier']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

            // --- SAVE PACKING (MODUL 8: BISA DIAKSES OWNER & EMPLOYEE) ---
        case 'save_packing':
            $id = $input['id'] ?? ('PCK-' . uniqid());
            $stmt = $pdo->prepare("INSERT INTO packings (id, order_id, qty_ordered, qty_available, qty_packed) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([
                $id,
                $input['orderId'] ?? '',
                (int)($input['ordered'] ?? 0),
                (int)($input['available'] ?? 0),
                (int)($input['packed'] ?? 0),
            ]);
            writeAuditLog($pdo, $role, "Update Packing {$input['productName']}");
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        default:
            echo json_encode([
                'success' => true,
                'message' => 'API SnackImportSubb Admin Website 2027 aktif.',
                'endpoints' => ['get_orders', 'save_order', 'toggle_order_status', 'save_customer', 'save_product', 'save_purchase', 'save_packing']
            ]);
            break;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
