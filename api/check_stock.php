<?php
header('Content-Type: application/json');

// The customer website no longer exposes or depends on live stock.
// Stock is managed exclusively from the website admin panel and the POS.
error_reporting(0);
ini_set('display_errors', 0);

if (!isset($_GET['ids']) || empty($_GET['ids'])) {
    echo json_encode(['success' => false, 'message' => 'No IDs provided']);
    exit;
}

$ids = explode(',', $_GET['ids']);
$ids = array_filter($ids, 'is_numeric');

if (empty($ids)) {
    echo json_encode(['success' => true, 'stocks' => []]);
    exit;
}

$stocks = [];
foreach ($ids as $id) {
    $stocks[(int)$id] = 999;
}

echo json_encode(['success' => true, 'stocks' => $stocks]);
