<?php
require_once __DIR__ . '/../../includes/db_connect.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'অনুমতি নেই (Unauthorized)']);
    exit();
}

try {
    $per_page = 25;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $where_sql = "(o.invoice_no LIKE 'OTM-%'
                  OR (o.staff_name IS NOT NULL AND o.staff_name <> '')
                  OR o.staff_id IS NOT NULL)
                 AND (o.invoice_no IS NULL OR o.invoice_no NOT LIKE 'PRE-%')
                 AND (o.notes IS NULL OR o.notes NOT LIKE '%Pre-order%')
                 AND o.id NOT IN (SELECT DISTINCT order_id FROM order_items WHERE preorder_id IS NOT NULL)";

    $count_stmt = $pdo->query("SELECT COUNT(*) FROM orders o WHERE $where_sql");
    $total_count = (int)$count_stmt->fetchColumn();
    $total_pages = max(1, (int)ceil($total_count / $per_page));
    $page = min($page, $total_pages);
    $offset = ($page - 1) * $per_page;

    $orders_stmt = $pdo->query("SELECT o.*,
                                       COALESCE(o.invoice_no, CONCAT('ORD-', o.id)) as order_code,
                                       COALESCE(m.full_name, o.guest_name, 'গ্রাহক') as customer_name,
                                       COALESCE(m.phone, o.guest_phone, '-') as customer_phone,
                                       COALESCE(m.email, o.guest_email, '') as customer_email,
                                       o.shipping_cost as delivery_charge,
                                       m.membership_id
                                FROM orders o
                                LEFT JOIN members m ON o.member_id = m.id
                                    WHERE $where_sql
                                    ORDER BY o.order_date DESC
                                    LIMIT $per_page OFFSET $offset");
    $orders = $orders_stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($orders) {
        $order_ids = array_map('intval', array_column($orders, 'id'));
        $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
        $items_stmt = $pdo->prepare("SELECT oi.*,
                                            COALESCE(oi.unit_price, 0) as price,
                                            COALESCE(b.title, ii.item_name, po.title, 'Item') as title,
                                            COALESCE(b.cover_image, ii.cover_image, po.cover_image) as cover_image,
                                            CASE WHEN oi.item_type = 'Inventory' THEN ii.quantity ELSE b.stock_qty END as current_stock
                                     FROM order_items oi
                                     LEFT JOIN books b ON COALESCE(oi.item_type, 'Book') = 'Book' AND oi.book_id = b.id
                                     LEFT JOIN inventory_items ii ON oi.item_type = 'Inventory' AND oi.book_id = ii.id
                                     LEFT JOIN pre_orders po ON oi.preorder_id = po.id
                                     WHERE oi.order_id IN ($placeholders)");
        $items_stmt->execute($order_ids);

        $items_by_order = [];
        foreach ($items_stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $items_by_order[$item['order_id']][] = $item;
        }
        foreach ($orders as &$order) {
            $order['items'] = $items_by_order[$order['id']] ?? [];
        }
        unset($order);
    }

    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'page' => $page,
        'per_page' => $per_page,
        'total_count' => $total_count,
        'total_pages' => $total_pages,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'POS অর্ডার লোড করা যায়নি।'], JSON_UNESCAPED_UNICODE);
}