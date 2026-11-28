<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../includes/db_connect.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'অনুমতি নেই (Unauthorized)']);
    exit();
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $id = (int)($_POST['id'] ?? 0);
    $type = trim($_POST['type'] ?? 'book'); // 'book' | 'inventory'
    $website = isset($_POST['website']) && (int)$_POST['website'] === 1 ? 1 : 0;

    if ($id <= 0) {
        throw new Exception('অবৈধ প্রোডাক্ট আইডি');
    }

    if ($type === 'inventory') {
        $stmt = $pdo->prepare("UPDATE inventory_items SET website = ? WHERE id = ?");
        $stmt->execute([$website, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE books SET website = ? WHERE id = ?");
        $stmt->execute([$website, $id]);
    }

    echo json_encode([
        'success' => true,
        'website' => $website,
        'message' => $website ? 'প্রোডাক্টটি ওয়েবসাইটে দেখানো হবে।' : 'প্রোডাক্টটি ওয়েবসাইট থেকে লুকানো হয়েছে।'
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
