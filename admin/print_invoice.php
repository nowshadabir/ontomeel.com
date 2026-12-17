<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    header('Location: /admin/login/');
    exit();
}

require_once __DIR__ . '/dashboard/includes/admin_helpers.php';

$order_id = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT);
if (!$order_id || $order_id < 1) {
    http_response_code(400);
    exit('Invalid order ID.');
}

$order_stmt = $pdo->prepare("SELECT o.*,
                                    COALESCE(NULLIF(m.full_name, ''), NULLIF(o.guest_name, ''), 'গ্রাহক') AS customer_name,
                                    COALESCE(NULLIF(m.phone, ''), NULLIF(o.guest_phone, ''), '-') AS customer_phone,
                                    COALESCE(NULLIF(m.email, ''), NULLIF(o.guest_email, ''), '') AS customer_email
                             FROM orders o
                             LEFT JOIN members m ON o.member_id = m.id
                             WHERE o.id = ?
                             LIMIT 1");
$order_stmt->execute([$order_id]);
$order = $order_stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit('Invoice not found.');
}

$items_stmt = $pdo->prepare("SELECT oi.*,
                                    COALESCE(oi.unit_price, 0) AS unit_price,
                                    COALESCE(oi.total_price, oi.unit_price * oi.quantity, 0) AS line_total,
                                    COALESCE(b.title, ii.item_name, po.title, 'Item') AS item_title
                             FROM order_items oi
                             LEFT JOIN books b ON COALESCE(oi.item_type, 'Book') = 'Book' AND oi.book_id = b.id
                             LEFT JOIN inventory_items ii ON oi.item_type = 'Inventory' AND oi.book_id = ii.id
                             LEFT JOIN pre_orders po ON oi.preorder_id = po.id
                             WHERE oi.order_id = ?
                             ORDER BY oi.id ASC");
$items_stmt->execute([$order_id]);
$items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

$h = static fn($value) => htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
$money = static fn($value) => '৳' . bn_num(number_format((float)$value, 2));
$items_subtotal = array_sum(array_map(static fn($item) => (float)$item['line_total'], $items));
$subtotal = isset($order['subtotal']) ? (float)$order['subtotal'] : $items_subtotal;
$discount = max(0, $items_subtotal - $subtotal);
$invoice_no = $order['invoice_no'] ?: 'ORD-' . $order['id'];
$order_date = format_bn_datetime($order['order_date'] ?? '');
$shipping_address = trim((string)($order['shipping_address'] ?? ''));
$page_title = 'Invoice ' . $invoice_no;
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $h($page_title); ?> | Ontomeel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anek+Bangla:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            color-scheme: light;
            font-family: 'Anek Bangla', 'Noto Sans Bengali', sans-serif;
            color: #25282a;
            background: #e9ecee;
        }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; }
        .toolbar {
            width: min(100%, 210mm);
            margin: 0 auto 14px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .toolbar button {
            border: 0;
            border-radius: 4px;
            padding: 9px 16px;
            background: #3d4143;
            color: #fff;
            font: 600 14px 'Anek Bangla', sans-serif;
            cursor: pointer;
        }
        .toolbar button.secondary { background: #fff; color: #3d4143; border: 1px solid #cbd0d2; }
        .invoice {
            width: min(100%, 210mm);
            min-height: 297mm;
            margin: 0 auto;
            padding: 16mm 17mm;
            background: #fff;
            box-shadow: 0 12px 40px rgb(26 33 37 / 12%);
        }
        .invoice-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 22px; border-bottom: 2px solid #e8492e; }
        .brand { display: flex; align-items: center; gap: 13px; }
        .brand img { width: 58px; height: 58px; object-fit: contain; }
        .brand-name { margin: 0; color: #3d4143; font-size: 24px; font-weight: 700; line-height: 1.1; }
        .invoice-title { text-align: right; }
        .invoice-title h1 { margin: 0; color: #3d4143; font-size: 30px; font-weight: 600; line-height: 1.1; }
        .invoice-title p { margin: 5px 0 0; color: #737b7f; font-size: 13px; }
        .meta-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; padding: 22px 0; border-bottom: 1px solid #e3e6e7; }
        .meta-label { display: block; margin-bottom: 4px; color: #737b7f; font-size: 12px; }
        .meta-value { color: #25282a; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
        .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 34px; padding: 24px 0 28px; }
        .details-grid h2 { margin: 0 0 8px; color: #737b7f; font-size: 12px; font-weight: 600; }
        .details-grid p { margin: 2px 0; font-size: 14px; line-height: 1.55; overflow-wrap: anywhere; }
        .customer-name { font-weight: 700; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        th { padding: 10px 8px; background: #f1f3f4; color: #596165; font-size: 12px; font-weight: 600; text-align: left; }
        td { padding: 12px 8px; border-bottom: 1px solid #e6e9ea; font-size: 13px; vertical-align: top; }
        th:first-child, td:first-child { padding-left: 12px; }
        th:last-child, td:last-child { padding-right: 12px; }
        .number { text-align: right; white-space: nowrap; }
        .item-name { font-weight: 600; }
        .item-type { display: block; margin-top: 2px; color: #737b7f; font-size: 11px; }
        .totals { width: min(100%, 300px); margin: 22px 0 0 auto; }
        .total-row { display: flex; justify-content: space-between; gap: 20px; padding: 5px 0; color: #596165; font-size: 13px; }
        .total-row strong { color: #25282a; font-weight: 600; }
        .grand-total { margin-top: 8px; padding-top: 11px; border-top: 1px solid #cfd4d6; color: #25282a; font-size: 17px; font-weight: 700; }
        .invoice-footer { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; margin-top: 48px; padding-top: 16px; border-top: 1px solid #e3e6e7; }
        .thanks { margin: 0; color: #596165; font-size: 13px; }
        .footer-mark { color: #e8492e; font-size: 12px; font-weight: 600; }
        .empty-items { padding: 28px 8px; color: #737b7f; text-align: center; }
        @media (max-width: 600px) {
            body { padding: 12px; }
            .invoice { min-height: 0; padding: 24px 18px; }
            .invoice-header { gap: 12px; }
            .brand { gap: 8px; }
            .brand img { width: 44px; height: 44px; }
            .brand-name { font-size: 19px; }
            .invoice-title h1 { font-size: 24px; }
            .meta-grid { grid-template-columns: 1fr 1fr; gap: 14px; }
            .details-grid { gap: 18px; }
            th, td { padding: 9px 5px; font-size: 11px; }
            .item-type { font-size: 10px; }
        }
        @page { size: A4; margin: 0; }
        @media print {
            :root { background: #fff; }
            body { padding: 0; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
            .toolbar { display: none !important; }
            .invoice { width: 210mm; min-height: 297mm; margin: 0; padding: 16mm 17mm; box-shadow: none; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar" aria-label="Invoice actions">
        <button class="secondary" type="button" onclick="window.close()">বন্ধ করুন</button>
        <button type="button" onclick="window.print()">প্রিন্ট / PDF সংরক্ষণ</button>
    </div>

    <main class="invoice">
        <header class="invoice-header">
            <div class="brand">
                <img src="/assets/img/logo.webp" alt="Ontomeel">
                <div>
                    <p class="brand-name">অন্ত্যমিল</p>
                </div>
            </div>
            <div class="invoice-title">
                <h1>ইনভয়েস</h1>
                <p>ORDER INVOICE</p>
            </div>
        </header>

        <section class="meta-grid" aria-label="Invoice information">
            <div><span class="meta-label">ইনভয়েস নম্বর</span><span class="meta-value">#<?php echo $h($invoice_no); ?></span></div>
            <div><span class="meta-label">অর্ডারের তারিখ</span><span class="meta-value"><?php echo $h($order_date); ?></span></div>
            <div><span class="meta-label">অর্ডার স্ট্যাটাস</span><span class="meta-value"><?php echo $h($order['order_status'] ?? ''); ?></span></div>
            <div><span class="meta-label">পেমেন্ট মাধ্যম</span><span class="meta-value"><?php echo $h($order['payment_method'] ?? ''); ?></span></div>
            <div><span class="meta-label">পেমেন্ট স্ট্যাটাস</span><span class="meta-value"><?php echo $h($order['payment_status'] ?? ''); ?></span></div>
            <?php if (!empty($order['trx_id'])): ?>
                <div><span class="meta-label">ট্রানজ্যাকশন আইডি</span><span class="meta-value"><?php echo $h($order['trx_id']); ?></span></div>
            <?php endif; ?>
        </section>

        <section class="details-grid">
            <div>
                <h2>বিল করা হয়েছে</h2>
                <p class="customer-name"><?php echo $h($order['customer_name']); ?></p>
                <p><?php echo $h($order['customer_phone']); ?></p>
                <?php if ($order['customer_email'] !== ''): ?><p><?php echo $h($order['customer_email']); ?></p><?php endif; ?>
            </div>
            <div>
                <h2>ডেলিভারির ঠিকানা</h2>
                <p><?php echo $shipping_address !== '' ? nl2br($h($shipping_address)) : 'ঠিকানা দেওয়া হয়নি'; ?></p>
            </div>
        </section>

        <table>
            <thead>
                <tr>
                    <th>পণ্যের বিবরণ</th>
                    <th class="number">একক মূল্য</th>
                    <th class="number">পরিমাণ</th>
                    <th class="number">মোট</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td class="empty-items" colspan="4">এই অর্ডারে কোনো পণ্য নেই।</td></tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><span class="item-name"><?php echo $h($item['item_title']); ?></span><span class="item-type"><?php echo $h($item['item_type'] ?? (!empty($item['preorder_id']) ? 'Pre-order' : 'Book')); ?></span></td>
                            <td class="number"><?php echo $money($item['unit_price']); ?></td>
                            <td class="number"><?php echo bn_num((int)$item['quantity']); ?></td>
                            <td class="number"><?php echo $money($item['line_total']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <section class="totals" aria-label="Invoice total">
            <div class="total-row"><span>পণ্যের মোট</span><strong><?php echo $money($items_subtotal); ?></strong></div>
            <?php if ($discount > 0): ?><div class="total-row"><span>ছাড়</span><strong>− <?php echo $money($discount); ?></strong></div><?php endif; ?>
            <div class="total-row"><span>ডেলিভারি চার্জ</span><strong><?php echo $money($order['shipping_cost'] ?? 0); ?></strong></div>
            <div class="total-row grand-total"><span>সর্বমোট</span><strong><?php echo $money($order['total_amount'] ?? 0); ?></strong></div>
        </section>

        <footer class="invoice-footer">
            <p class="thanks">Ontomeel থেকে কেনাকাটার জন্য ধন্যবাদ।</p>
            <span class="footer-mark">অন্ত্যমিল · Ontomeel</span>
        </footer>
    </main>
    <script>
        window.addEventListener('load', () => window.setTimeout(() => window.print(), 350));
    </script>
</body>
</html>