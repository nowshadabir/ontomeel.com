<?php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/category_helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

function escapeLike($str) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $str);
}

function getBookImagePath($image, $productType = 'Book') {
    if (!empty($image)) {
        return '../admin/assets/book-images/' . htmlspecialchars($image, ENT_QUOTES, 'UTF-8');
    }
    if ($productType === 'Inventory') {
        return 'https://images.unsplash.com/photo-1586075010923-2dd4570fb338?q=80&w=400';
    }
    return 'https://images.unsplash.com/photo-1543002588-bfa74002ed7e?q=80&w=400';
}

// 1. Sanitize & Validate Inputs
$raw_search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
if (mb_strlen($raw_search, 'UTF-8') > 100) {
    $raw_search = mb_substr($raw_search, 0, 100, 'UTF-8');
}

$search_by = isset($_GET['search_by']) ? trim((string)$_GET['search_by']) : 'all';
if (!in_array($search_by, ['all', 'title', 'author', 'publisher', 'isbn'], true)) {
    $search_by = 'all';
}

$category = isset($_GET['category']) ? trim((string)$_GET['category']) : '';
if (mb_strlen($category, 'UTF-8') > 100) {
    $category = mb_substr($category, 0, 100, 'UTF-8');
}

$product_type = isset($_GET['product_type']) ? trim((string)$_GET['product_type']) : 'all';
if (!in_array($product_type, ['all', 'Book', 'Inventory'], true)) {
    $product_type = 'all';
}

$stock = isset($_GET['stock']) ? trim((string)$_GET['stock']) : 'all';
if (!in_array($stock, ['all', 'in_stock', 'out_of_stock'], true)) {
    $stock = 'all';
}

$borrowable = isset($_GET['borrowable']) ? trim((string)$_GET['borrowable']) : 'all';
if (!in_array($borrowable, ['all', '1', '0'], true)) {
    $borrowable = 'all';
}

$discounted = isset($_GET['discounted']) ? trim((string)$_GET['discounted']) : 'all';
$min_price = isset($_GET['min_price']) && is_numeric($_GET['min_price']) && (float)$_GET['min_price'] >= 0 ? (float)$_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) && is_numeric($_GET['max_price']) && (float)$_GET['max_price'] >= 0 ? (float)$_GET['max_price'] : null;

$format = isset($_GET['format']) ? trim((string)$_GET['format']) : 'all';
if (!in_array($format, ['all', 'Hardcover', 'Paperback', 'E-book'], true)) {
    $format = 'all';
}

$sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'relevance';
if (!in_array($sort, ['relevance', 'price_asc', 'price_desc', 'newest', 'title_asc', 'author_asc'], true)) {
    $sort = 'relevance';
}

$is_autocomplete = (isset($_GET['mode']) && $_GET['mode'] === 'autocomplete') || (isset($_GET['autocomplete']) && $_GET['autocomplete'] == '1');
$page = isset($_GET['page']) && (int)$_GET['page'] >= 1 ? (int)$_GET['page'] : 1;
$limit = $is_autocomplete ? 6 : (isset($_GET['limit']) && (int)$_GET['limit'] >= 1 && (int)$_GET['limit'] <= 100 ? (int)$_GET['limit'] : 40);
$offset = ($page - 1) * $limit;

// Unified subquery: Books + Website-allowed Inventory Items
$unified_subquery = "
    SELECT 
        b.id, b.slug, b.title, b.title_en, b.subtitle, b.author, b.author_en, b.co_author,
        b.publisher, b.isbn, b.genre, b.sell_price, b.discount_price, b.cover_image,
        b.stock_qty, b.is_borrowable, b.is_suggested, b.format, b.category_id, b.created_at,
        COALESCE(c.name, 'বই') AS category_name,
        'Book' AS product_type
    FROM books b
    LEFT JOIN categories c ON b.category_id = c.id
    WHERE b.is_active = 1 AND b.website = 1 AND (c.id IS NULL OR c.website = 1)

    UNION ALL

    SELECT
        i.id, i.slug, i.item_name AS title, '' AS title_en, '' AS subtitle, '' AS author, '' AS author_en, '' AS co_author,
        '' AS publisher, i.barcode AS isbn, '' AS genre, i.sell_price, 0.00 AS discount_price, i.cover_image,
        i.quantity AS stock_qty, 0 AS is_borrowable, 0 AS is_suggested, 'Standard' AS format, i.item_type AS category_id, i.created_at,
        COALESCE(c.name, 'অন্যান্য') AS category_name,
        'Inventory' AS product_type
    FROM inventory_items i
    LEFT JOIN categories c ON i.item_type = c.id
    WHERE i.is_active = 1 AND i.website = 1 AND (c.id IS NULL OR c.website = 1)
";

// 2. Build WHERE conditions on unified view u
$where_clauses = ["1=1"];
$params = [];

if (!empty($category) && $category !== 'all') {
    $resolvedCat = resolveCategoryByParam($pdo, $category);
    if ($resolvedCat) {
        $catIds = getDescendantCategoryIds($pdo, (int)$resolvedCat['id'], true);
        if (!empty($catIds)) {
            $placeholders = implode(',', array_fill(0, count($catIds), '?'));
            $where_clauses[] = "u.category_id IN ($placeholders)";
            $params = array_merge($params, $catIds);
        } else {
            $where_clauses[] = "1=0";
        }
    } else {
        $where_clauses[] = "u.category_name = ?";
        $params[] = $category;
    }
}

if ($product_type !== 'all') {
    $where_clauses[] = "u.product_type = ?";
    $params[] = $product_type;
}

if ($stock === 'in_stock') {
    $where_clauses[] = "u.stock_qty > 0";
} elseif ($stock === 'out_of_stock') {
    $where_clauses[] = "u.stock_qty <= 0";
}

if ($borrowable === '1') {
    $where_clauses[] = "u.is_borrowable = 1";
} elseif ($borrowable === '0') {
    $where_clauses[] = "u.is_borrowable = 0";
}

if ($discounted === '1') {
    $where_clauses[] = "u.discount_price > 0 AND u.discount_price < u.sell_price";
}

if ($min_price !== null) {
    $where_clauses[] = "u.sell_price >= ?";
    $params[] = $min_price;
}
if ($max_price !== null) {
    $where_clauses[] = "u.sell_price <= ?";
    $params[] = $max_price;
}

if ($format !== 'all') {
    $where_clauses[] = "u.format = ?";
    $params[] = $format;
}

$has_search = !empty($raw_search);
if ($has_search) {
    $tokens = preg_split('/\s+/', $raw_search, 5, PREG_SPLIT_NO_EMPTY);
    foreach ($tokens as $token) {
        $escaped_token = '%' . escapeLike($token) . '%';
        if ($search_by === 'title') {
            $where_clauses[] = "(u.title LIKE ? OR u.title_en LIKE ? OR u.subtitle LIKE ?)";
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
        } elseif ($search_by === 'author') {
            $where_clauses[] = "(u.author LIKE ? OR u.author_en LIKE ? OR u.co_author LIKE ?)";
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
        } elseif ($search_by === 'publisher') {
            $where_clauses[] = "(u.publisher LIKE ?)";
            $params[] = $escaped_token;
        } elseif ($search_by === 'isbn') {
            $where_clauses[] = "(u.isbn LIKE ?)";
            $params[] = $escaped_token;
        } else {
            $where_clauses[] = "(u.title LIKE ? OR u.author LIKE ? OR u.title_en LIKE ? OR u.author_en LIKE ? OR u.co_author LIKE ? OR u.publisher LIKE ? OR u.isbn LIKE ? OR u.genre LIKE ? OR u.category_name LIKE ?)";
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
            $params[] = $escaped_token;
        }
    }
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// 3. Count Total Matching Records
$count_query = "SELECT COUNT(*) FROM ($unified_subquery) AS u $where_sql";
$count_stmt = $pdo->prepare($count_query);
$count_stmt->execute($params);
$total_books = (int)$count_stmt->fetchColumn();

// 4. Determine Dynamic Sorting
$order_by_sql = "";
$order_params = [];

if ($sort === 'price_asc') {
    $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.sell_price ASC, u.id DESC";
} elseif ($sort === 'price_desc') {
    $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.sell_price DESC, u.id DESC";
} elseif ($sort === 'newest') {
    $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.created_at DESC, u.id DESC";
} elseif ($sort === 'title_asc') {
    $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.title ASC, u.id DESC";
} elseif ($sort === 'author_asc') {
    $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.author ASC, u.id DESC";
} else {
    if ($has_search) {
        $exact_search = escapeLike($raw_search);
        $prefix_search = $exact_search . '%';
        $contains_search = '%' . $exact_search . '%';
        $order_by_sql = "ORDER BY 
            (u.stock_qty > 0) DESC,
            (CASE 
                WHEN u.title = ? THEN 1
                WHEN u.title LIKE ? THEN 2
                WHEN u.title LIKE ? THEN 3
                WHEN u.author LIKE ? THEN 4
                WHEN u.title_en LIKE ? THEN 5
                WHEN u.author_en LIKE ? THEN 6
                WHEN u.isbn = ? THEN 7
                ELSE 8
            END) ASC,
            u.created_at DESC";
        $order_params = [
            $raw_search,
            $prefix_search,
            $contains_search,
            $contains_search,
            $contains_search,
            $contains_search,
            $raw_search
        ];
    } else {
        $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.created_at DESC, u.id DESC";
    }
}

// 5. Fetch Matching Products
$query = "SELECT u.* FROM ($unified_subquery) AS u $where_sql $order_by_sql LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($query);
$stmt->execute(array_merge($params, $order_params));
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$formatted_books = [];
foreach ($products as $prod) {
    $sell_price = (float)($prod['sell_price'] ?? 0);
    $discount_price = (float)($prod['discount_price'] ?? 0);
    $has_discount = ($discount_price > 0 && $discount_price < $sell_price);
    $effective_price = $has_discount ? $discount_price : $sell_price;
    $slug = (string)($prod['slug'] ?? '');
    $prod_id = (int)$prod['id'];
    $ptype = (string)($prod['product_type'] ?? 'Book');

    if ($ptype === 'Inventory') {
        $prod_url = '../book-details.php?type=inventory&id=' . $prod_id;
    } else {
        $prod_url = !empty($slug) ? '../books/' . urlencode($slug) : '../book-details.php?id=' . $prod_id;
    }

    $formatted_books[] = [
        'id' => $prod_id,
        'item_type' => $ptype,
        'slug' => $slug,
        'url' => $prod_url,
        'title' => (string)($prod['title'] ?? ''),
        'title_en' => (string)($prod['title_en'] ?? ''),
        'author' => (string)($prod['author'] ?? ''),
        'publisher' => (string)($prod['publisher'] ?? ''),
        'isbn' => (string)($prod['isbn'] ?? ''),
        'price' => $effective_price,
        'original_price' => $sell_price,
        'discount_price' => $discount_price,
        'has_discount' => $has_discount,
        'img' => getBookImagePath($prod['cover_image'] ?? '', $ptype),
        'category' => (string)($prod['category_name'] ?? 'অন্যান্য'),
        'is_borrowable' => (int)($prod['is_borrowable'] ?? 0),
        'is_suggested' => (int)($prod['is_suggested'] ?? 0),
        'stock_qty' => (int)($prod['stock_qty'] ?? 0),
        'format' => (string)($prod['format'] ?? 'Paperback')
    ];
}

echo json_encode([
    'success' => true,
    'books' => $formatted_books,
    'total' => $total_books,
    'page' => $page,
    'limit' => $limit,
    'total_pages' => ceil($total_books / max(1, $limit)),
    'has_more' => ($offset + count($products)) < $total_books
], JSON_UNESCAPED_UNICODE);
