<?php
/**
 * Ontomeel Bookshop - CSV Bulk Import Processor
 * Imports books (import_type=books) or other products (import_type=items) from CSV.
 * All rules live in includes/product_core.php, shared with the POS so both use the same templates.
 */
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/product_core.php';

set_time_limit(600);
ini_set('memory_limit', '256M');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'অননুমোদিত অ্যাক্সেস। অনুগ্রহ করে পুনরায় লগইন করুন।']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['csv_file'])) {
    echo json_encode(['success' => false, 'message' => 'অনুগ্রহ করে একটি বৈধ CSV ফাইল আপলোড করুন।']);
    exit();
}

$file = $_FILES['csv_file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'ফাইল আপলোডে ত্রুটি ঘটেছে (Error Code: ' . $file['error'] . ')']);
    exit();
}

$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($ext !== 'csv' && $ext !== 'txt') {
    echo json_encode(['success' => false, 'message' => 'শুধুমাত্র .csv ফরম্যাটের ফাইল সমর্থিত।']);
    exit();
}

$type = ($_POST['import_type'] ?? 'books') === 'items' ? 'items' : 'books';
$target_dir = __DIR__ . '/../assets/book-images/';

if (!is_dir($target_dir)) {
    @mkdir($target_dir, 0775, true); // image columns are skipped when the folder is not writable
}

try {
    echo json_encode(pc_csv_import($pdo, $file['tmp_name'], $type, $target_dir, 'bn'));
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit();
