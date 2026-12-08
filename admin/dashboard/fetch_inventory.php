<?php
require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/category_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'অনুমতি নেই (Unauthorized)']);
    exit();
}

$tab = isset($_GET['tab']) && $_GET['tab'] === 'items' ? 'items' : 'books';
$page = isset($_GET['page']) && (int)$_GET['page'] >= 1 ? (int)$_GET['page'] : 1;
$limit = isset($_GET['limit']) && (int)$_GET['limit'] >= 1 && (int)$_GET['limit'] <= 500 ? (int)$_GET['limit'] : 100;
$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$category = isset($_GET['category']) ? trim((string)$_GET['category']) : 'all';

// Sorting (whitelisted): newest | name | category | price | stock, direction asc | desc
$sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'newest';
if (!in_array($sort, ['newest', 'name', 'category', 'price', 'stock'], true)) {
    $sort = 'newest';
}
$dir = (isset($_GET['dir']) && strtolower((string)$_GET['dir']) === 'asc') ? 'ASC' : 'DESC';

if (!function_exists('bn_num')) {
    function bn_num($num) {
        if ($num === null || $num === '') return '০';
        $bn_digits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return str_replace(range(0, 9), $bn_digits, (string)$num);
    }
}

$catIdsFilter = [];
if ($category !== 'all' && $category !== '' && $category !== '%') {
    if (is_numeric($category)) {
        $catIdsFilter = getDescendantCategoryIds($pdo, (int)$category, false);
    } else {
        $resolved = resolveCategoryByParam($pdo, $category);
        if ($resolved) {
            $catIdsFilter = getDescendantCategoryIds($pdo, (int)$resolved['id'], false);
        }
    }
}

$html = '';

if ($tab === 'items') {
    $where_clauses = ["i.is_active = 1"];
    $params = [];

    if (!empty($catIdsFilter)) {
        $placeholders = implode(',', array_fill(0, count($catIdsFilter), '?'));
        $where_clauses[] = "i.item_type IN ($placeholders)";
        $params = array_merge($params, $catIdsFilter);
    }

    if (!empty($search)) {
        $clean_search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $search_param = '%' . $clean_search . '%';
        $where_clauses[] = "(i.item_name LIKE ? OR i.barcode LIKE ? OR i.supplier_name LIKE ?)";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
    }

    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM inventory_items i LEFT JOIN categories c ON i.item_type = c.id $where_sql");
    $count_stmt->execute($params);
    $total_records = (int)$count_stmt->fetchColumn();
    $total_pages = max(1, (int)ceil($total_records / $limit));
    if ($page > $total_pages && $total_records > 0) $page = $total_pages;
    $offset = ($page - 1) * $limit;

    $item_sort_cols = [
        'newest'   => 'i.id',
        'name'     => 'i.item_name',
        'category' => 'c.name',
        'price'    => 'i.sell_price',
        'stock'    => 'i.quantity',
    ];
    $order_sql = "ORDER BY {$item_sort_cols[$sort]} $dir, i.id $dir";

    $stmt = $pdo->prepare("SELECT i.*, c.name as category_name 
                           FROM inventory_items i 
                           LEFT JOIN categories c ON i.item_type = c.id 
                           $where_sql 
                           $order_sql 
                           LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        $html = '<tr><td colspan="6" class="py-16 text-center text-stone-500 font-mono text-xs">কোনো প্রোডাক্ট পাওয়া যায়নি।</td></tr>';
    } else {
        foreach ($items as $item) {
            $item_id = (int)$item['id'];
            $stock_qty = (int)($item['quantity'] ?? 0);
            $stock_percent = min(100, max(0, ($stock_qty / 20) * 100));
            $img_src = !empty($item['cover_image']) ? '/admin/assets/book-images/' . htmlspecialchars($item['cover_image'], ENT_QUOTES, 'UTF-8') : '';
            $item_json = htmlspecialchars(json_encode($item, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
            $cat_name = !empty($item['category_name']) ? htmlspecialchars($item['category_name'], ENT_QUOTES, 'UTF-8') : 'General';
            $title = htmlspecialchars((string)($item['item_name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $is_web = (int)($item['website'] ?? 0) === 1;
            $item_url = '/book-details.php?type=inventory&id=' . $item_id;

            $html .= '
            <tr class="hover:bg-[#faf8f5] transition-colors">
                <td class="py-4 px-5">
                    <div class="flex items-center gap-3.5">
                        <a href="'.$item_url.'" target="_blank" class="w-10 h-14 rounded bg-[#f4f1ea] border border-[#d8d3c7] overflow-hidden flex-shrink-0 flex items-center justify-center shadow-xs">
                            '.($img_src ? '<img src="'.$img_src.'" class="w-full h-full object-cover" onerror="this.style.display=\'none\';">' : '<span class="text-[10px] text-stone-400 font-mono">ITEM</span>').'
                        </a>
                        <div>
                            <a href="'.$item_url.'" target="_blank" class="font-bold text-stone-900 hover:text-stone-700 transition-colors text-sm flex items-center gap-1.5">
                                <span>'.$title.'</span>
                            </a>
                            '.(!empty($item['barcode']) ? '<p class="text-[10px] text-stone-500 font-mono mt-0.5">Barcode: '.htmlspecialchars((string)$item['barcode'], ENT_QUOTES, 'UTF-8').'</p>' : '').'
                        </div>
                    </div>
                </td>
                <td class="py-4 px-5">
                    <span class="inline-block px-2.5 py-1 bg-[#f4f1ea] text-stone-800 rounded text-xs border border-[#ded8cc]">'.$cat_name.'</span>
                </td>
                <td class="py-4 px-5 font-mono text-stone-900 font-bold">৳'.bn_num((float)$item['sell_price']).'</td>
                <td class="py-4 px-5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-20 bg-[#f0ece3] h-2 rounded-full overflow-hidden">
                            <div class="bg-stone-800 h-full rounded-full" style="width: '.$stock_percent.'%"></div>
                        </div>
                        <span class="text-xs font-mono font-bold '.($stock_qty <= 0 ? 'text-rose-600' : 'text-stone-900').'">'.$stock_qty.'টি</span>
                    </div>
                    <p class="text-[10px] font-mono mt-1 '.($stock_qty <= 0 ? 'text-rose-600 font-bold' : ($stock_qty <= 5 ? 'text-amber-700' : 'text-stone-500')).'">
                        '.($stock_qty <= 0 ? 'স্টক আউট' : ($stock_qty <= 5 ? 'স্টক সীমিত' : 'ইন স্টক')).'
                    </p>
                </td>
                <td class="py-4 px-5">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <div class="relative inline-flex items-center">
                            <input type="checkbox" class="sr-only peer" '.($is_web ? 'checked' : '').' onchange="toggleProductWebsite('.$item_id.', \'inventory\', this)">
                            <div class="w-9 h-5 bg-stone-300 rounded-full peer peer-checked:bg-emerald-600 transition-colors after:content-[\'\'] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                        </div>
                        <span class="text-[11px] font-mono '.($is_web ? 'text-emerald-700 font-semibold' : 'text-stone-400').'">'.($is_web ? 'দৃশ্যমান' : 'লুকানো').'</span>
                    </label>
                </td>
                <td class="py-4 px-5 text-right font-mono">
                    <button type="button" onclick=\'editInventoryItem('.$item_json.')\' class="p-1.5 text-stone-600 hover:text-stone-900 hover:bg-[#eae5db] rounded transition-colors" title="সম্পাদনা">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                    </button>
                </td>
            </tr>';
        }
    }
} else {
    // Books tab
    $where_clauses = ["b.is_active = 1"];
    $params = [];

    if (!empty($catIdsFilter)) {
        $placeholders = implode(',', array_fill(0, count($catIdsFilter), '?'));
        $where_clauses[] = "b.category_id IN ($placeholders)";
        $params = array_merge($params, $catIdsFilter);
    }

    if (!empty($search)) {
        $clean_search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $search_param = '%' . $clean_search . '%';
        $where_clauses[] = "(b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ? OR b.title_en LIKE ? OR b.author_en LIKE ?)";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
    }

    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
    $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM books b LEFT JOIN categories c ON b.category_id = c.id $where_sql");
    $count_stmt->execute($params);
    $total_records = (int)$count_stmt->fetchColumn();
    $total_pages = max(1, (int)ceil($total_records / $limit));
    if ($page > $total_pages && $total_records > 0) $page = $total_pages;
    $offset = ($page - 1) * $limit;

    $book_sort_cols = [
        'newest'   => 'b.created_at',
        'name'     => 'b.title',
        'category' => 'c.name',
        'price'    => '(CASE WHEN b.discount_price > 0 AND b.discount_price < b.sell_price THEN b.discount_price ELSE b.sell_price END)',
        'stock'    => 'b.stock_qty',
    ];
    $order_sql = "ORDER BY {$book_sort_cols[$sort]} $dir, b.id $dir";

    $inv_stmt = $pdo->prepare("SELECT b.*, c.name as category_name 
                               FROM books b 
                               LEFT JOIN categories c ON b.category_id = c.id 
                               $where_sql
                               $order_sql
                               LIMIT $limit OFFSET $offset");
    $inv_stmt->execute($params);
    $inventory_books = $inv_stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($inventory_books)) {
        $html = '<tr><td colspan="6" class="py-16 text-center text-stone-500 font-mono text-xs">কোনো বই পাওয়া যায়নি।</td></tr>';
    } else {
        foreach ($inventory_books as $book) {
            $stock_qty = (int)($book['stock_qty'] ?? 0);
            $stock_percent = min(100, max(0, ($stock_qty / 20) * 100));
            $img_src = !empty($book['cover_image']) ? '/admin/assets/book-images/' . htmlspecialchars($book['cover_image'], ENT_QUOTES, 'UTF-8') : '';
            $book_json = htmlspecialchars(json_encode($book, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
            $category_name = !empty($book['category_name']) ? htmlspecialchars($book['category_name'], ENT_QUOTES, 'UTF-8') : 'N/A';
            $title = htmlspecialchars((string)($book['title'] ?? ''), ENT_QUOTES, 'UTF-8');
            $author = htmlspecialchars((string)($book['author'] ?? ''), ENT_QUOTES, 'UTF-8');
            $has_disc = ($book['discount_price'] > 0 && $book['discount_price'] < $book['sell_price']);
            $eff_price = $has_disc ? $book['discount_price'] : $book['sell_price'];
            $price_html = '৳' . bn_num($eff_price);
            if ($has_disc) {
                $price_html .= ' <span class="text-xs text-stone-400 line-through ml-1 font-normal">৳' . bn_num($book['sell_price']) . '</span>';
            }
            $book_id = (int)$book['id'];
            $book_slug = (string)($book['slug'] ?? '');
            $book_url = !empty($book_slug) ? '/books/' . urlencode($book_slug) : '/book-details.php?id=' . $book_id;
            $is_web = !isset($book['website']) || (int)$book['website'] === 1;

            $html .= '
            <tr class="hover:bg-[#faf8f5] transition-colors">
                <td class="py-4 px-5">
                    <div class="flex items-center gap-3.5">
                        <a href="'.$book_url.'" target="_blank" class="w-10 h-14 rounded bg-[#f4f1ea] border border-[#d8d3c7] overflow-hidden flex-shrink-0 block shadow-xs" title="বইটি দেখুন">
                            <img src="'.$img_src.'" class="w-full h-full object-cover" onerror="this.style.display=\'none\';">
                        </a>
                        <div>
                            <a href="'.$book_url.'" target="_blank" class="font-bold text-stone-900 hover:text-stone-700 transition-colors text-sm flex items-center gap-1.5" title="বইটি দেখুন">
                                <span>'.$title.'</span>
                                <svg class="w-3.5 h-3.5 text-stone-400 hover:text-stone-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                            <p class="text-xs text-stone-500 mt-0.5">'.$author.'</p>
                            '.(!empty($book['isbn']) ? '<p class="text-[10px] text-stone-500 font-mono mt-0.5">ISBN: '.htmlspecialchars((string)$book['isbn'], ENT_QUOTES, 'UTF-8').'</p>' : '').'
                        </div>
                    </div>
                </td>
                <td class="py-4 px-5">
                    <span class="inline-block px-2.5 py-1 bg-[#f4f1ea] text-stone-800 rounded text-xs border border-[#ded8cc]">'.$category_name.'</span>
                </td>
                <td class="py-4 px-5 font-mono text-stone-900 font-bold">'.$price_html.'</td>
                <td class="py-4 px-5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-20 bg-[#f0ece3] h-2 rounded-full overflow-hidden">
                            <div class="bg-stone-800 h-full rounded-full" style="width: '.$stock_percent.'%"></div>
                        </div>
                        <span class="text-xs font-mono font-bold '.($stock_qty <= 0 ? 'text-rose-600' : 'text-stone-900').'">'.$stock_qty.'টি</span>
                    </div>
                    <p class="text-[10px] font-mono mt-1 '.($stock_qty <= 0 ? 'text-rose-600 font-bold' : ($stock_qty <= 5 ? 'text-amber-700' : 'text-stone-500')).'">
                        '.($stock_qty <= 0 ? 'স্টক আউট' : ($stock_qty <= 5 ? 'স্টক সীমিত' : 'ইন স্টক')).'
                    </p>
                </td>
                <td class="py-4 px-5">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <div class="relative inline-flex items-center">
                            <input type="checkbox" class="sr-only peer" '.($is_web ? 'checked' : '').' onchange="toggleProductWebsite('.$book_id.', \'book\', this)">
                            <div class="w-9 h-5 bg-stone-300 rounded-full peer peer-checked:bg-emerald-600 transition-colors after:content-[\'\'] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                        </div>
                        <span class="text-[11px] font-mono '.($is_web ? 'text-emerald-700 font-semibold' : 'text-stone-400').'">'.($is_web ? 'দৃশ্যমান' : 'লুকানো').'</span>
                    </label>
                </td>
                <td class="py-4 px-5 text-right font-mono">
                    <div class="flex items-center justify-end gap-1.5">
                        <button type="button" onclick=\'editBook('.$book_json.')\' class="p-1.5 text-stone-600 hover:text-stone-900 hover:bg-[#eae5db] rounded transition-colors" title="সম্পাদনা">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                        </button>
                        <button type="button" onclick="deleteBook('.$book_id.')" class="p-1.5 text-stone-600 hover:text-rose-600 hover:bg-rose-50 rounded transition-colors" title="মুছে ফেলুন">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </div>
                </td>
            </tr>';
        }
    }
}

$start_record = $total_records > 0 ? ($offset + 1) : 0;
$end_record = min($offset + $limit, $total_records);
$prev_page = max(1, $page - 1);
$next_page = min($total_pages, $page + 1);

$pagination_html = '
    <span class="text-xs font-mono text-stone-500">দেখানো হচ্ছে '.bn_num($start_record).'-'.bn_num($end_record).' (মোট '.bn_num($total_records).'টি)</span>
    <div class="flex gap-2">
        <button type="button" onclick="changeInventoryPage('.$prev_page.')" '.($page <= 1 ? 'disabled' : '').' class="px-3 py-1.5 bg-[#f4f1ea] border border-[#d8d3c7] rounded-lg text-xs font-mono text-stone-700 hover:bg-[#eae5db] transition-all disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">পূর্ববর্তী</button>
        <button type="button" onclick="changeInventoryPage('.$next_page.')" '.($page >= $total_pages ? 'disabled' : '').' class="px-3 py-1.5 bg-stone-900 text-white font-semibold rounded-lg text-xs font-mono hover:bg-stone-800 transition-all disabled:opacity-40 disabled:cursor-not-allowed shadow-xs">পরবর্তী</button>
    </div>
';

echo json_encode([
    'success' => true,
    'html' => $html,
    'pagination' => $pagination_html,
    'total_records' => $total_records,
    'current_page' => $page,
    'total_pages' => $total_pages
], JSON_UNESCAPED_UNICODE);
