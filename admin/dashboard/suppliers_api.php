<?php
/**
 * Supplier list + quick add for the product forms' supplier dropdown.
 *   GET  -> { success, suppliers: [{id, name, contact}] }
 *   POST {name, contact} (JSON) -> { success, supplier: {id, name, contact} }
 * Full supplier management (dues, payments, purchases) stays in the POS.
 */
require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/product_core.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $supplier = pc_supplier_create($pdo, $data['name'] ?? '', $data['contact'] ?? '', 'bn');
        echo json_encode(['success' => true, 'supplier' => $supplier]);
    } else {
        echo json_encode(['success' => true, 'suppliers' => pc_suppliers($pdo)]);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
