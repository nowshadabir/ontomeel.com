<?php
/**
 * Add / edit a book from the website admin.
 * Field rules, duplicate checks, supplier link and images come from includes/product_core.php,
 * the same code the POS uses, so a book saved here or in the POS is stored the same way.
 */
error_reporting(E_ALL);
ini_set('display_errors', 0); // Keep off from final output to avoid breaking JSON
require '../../includes/db_connect.php';
require_once '../../includes/product_core.php';

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$target_dir = __DIR__ . '/../assets/book-images/';
$newly_uploaded_files = [];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Schema change must run before the transaction (DDL commits implicitly)
    pc_ensure_supplier_schema($pdo);

    $book_id = !empty($_POST['book_id']) ? (int)$_POST['book_id'] : 0;
    $in = $_POST;

    $old_book = null;
    if ($book_id > 0) {
        $st = $pdo->prepare("SELECT cover_image, photo_2, photo_3 FROM books WHERE id = ?");
        $st->execute([$book_id]);
        $old_book = $st->fetch(PDO::FETCH_ASSOC);
        if (!$old_book) {
            throw new Exception(pc_msg('not_found', 'bn'));
        }
    }

    $pdo->beginTransaction();

    // "+ new sub-category": created under the Books category so it stays a book category
    if (($in['category_id'] ?? '') === 'new') {
        $new_name = trim($in['new_category_name'] ?? '');
        if ($new_name === '') {
            throw new Exception('নতুন ক্যাটাগরির নাম দিন');
        }
        $existing = pc_find_category($pdo, $new_name);
        if ($existing) {
            $in['category_id'] = $existing['id'];
        } else {
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $new_name), '-'));
            $slug = $slug === '' ? 'category-' . uniqid() : $slug . '-' . substr(uniqid(), -4);
            $pdo->prepare("INSERT INTO categories (name, slug, parent_id) VALUES (?, ?, ?)")
                ->execute([$new_name, $slug, pc_books_category_id($pdo)]);
            $in['category_id'] = (int)$pdo->lastInsertId();
            pc_categories($pdo, true);
        }
    }

    // Validate everything BEFORE any image is uploaded
    $book = pc_book_validate($pdo, $in, $book_id, 'bn');

    $images = [];
    foreach (['cover_image' => 'cover', 'photo_2' => 'photo2', 'photo_3' => 'photo3'] as $key => $prefix) {
        if (isset($_FILES[$key]) && $_FILES[$key]['error'] === UPLOAD_ERR_OK) {
            pc_ensure_dir($target_dir, 'bn');
            $images[$key] = pc_upload_image($key, $target_dir, $prefix);
            if ($images[$key]) {
                $newly_uploaded_files[] = $images[$key];
            }
        }
    }

    pc_book_save($pdo, $book, $book_id, $images);
    $pdo->commit();

    // Remove replaced local images
    if ($old_book) {
        foreach ($images as $key => $name) {
            if ($name && $old_book[$key] !== $name) {
                pc_delete_image($target_dir, $old_book[$key]);
            }
        }
    }

    echo json_encode([
        'success' => true,
        'message' => pc_msg($book_id > 0 ? 'book_updated' : 'book_added', 'bn')
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($newly_uploaded_files as $file) {
        pc_delete_image($target_dir, $file);
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
