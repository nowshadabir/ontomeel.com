<?php
/**
 * Add / edit a non-book product (inventory_items) from the website admin.
 * Rules and supplier link come from includes/product_core.php, shared with the POS.
 */
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/product_core.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$targetDir = __DIR__ . '/../assets/book-images/';
$uploaded = null;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $id = (int)($_POST['id'] ?? 0);
    $old = null;
    if ($id > 0) {
        $st = $pdo->prepare("SELECT cover_image FROM inventory_items WHERE id = ?");
        $st->execute([$id]);
        $old = $st->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            throw new Exception(pc_msg('not_found', 'bn'));
        }
    }

    // Validate before uploading the image
    $item = pc_item_validate($pdo, $_POST, $id, 'bn');

    if (isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] === UPLOAD_ERR_OK) {
        pc_ensure_dir($targetDir, 'bn');
        $uploaded = pc_upload_image('cover_image', $targetDir, 'item');
    }

    $savedId = pc_item_save($pdo, $item, $id, $uploaded);

    if ($old && $uploaded && $old['cover_image'] !== $uploaded) {
        pc_delete_image($targetDir, $old['cover_image']);
    }

    echo json_encode([
        'success' => true,
        'id' => $savedId,
        'message' => pc_msg($id > 0 ? 'item_updated' : 'item_added', 'bn')
    ]);
} catch (Exception $e) {
    if ($uploaded) {
        pc_delete_image($targetDir, $uploaded);
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
