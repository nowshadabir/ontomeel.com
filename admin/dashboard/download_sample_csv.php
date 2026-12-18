<?php
/**
 * Ontomeel Bookshop - CSV Template Download
 * ?type=books (default) or ?type=items (other products).
 * Same templates as the POS (see includes/product_core.php).
 */
require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/product_core.php';

if (!isset($_SESSION['admin_id'])) {
    http_response_code(403);
    die("Unauthorized access.");
}

pc_csv_template_download(($_GET['type'] ?? 'books') === 'items' ? 'items' : 'books');
