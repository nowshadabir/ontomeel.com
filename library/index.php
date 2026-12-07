<?php
$page_title = 'কালেকশন ও লাইব্রেরি | বই ও প্রোডাক্টের সমাহার - অন্ত্যমিল';
$page_description = 'অন্ত্যমিল লাইব্রেরি ও শপ - বই, স্টেশনারি, লাইফস্টাইল ও নান্দনিক সব প্রোডাক্টের সমাহার।';
$page_keywords = 'লাইব্রেরি, বইয়ের তালিকা, স্টেশনারি, অন্ত্যমিল, Book Collection, Online Bookstore';
$path_prefix = '../';
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/category_helpers.php';
include __DIR__ . '/../includes/header.php';

function escapeLike($str) {
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $str);
}

// 1. Sanitize & Validate GET parameters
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

$min_price = isset($_GET['min_price']) && is_numeric($_GET['min_price']) && (float)$_GET['min_price'] >= 0 ? (float)$_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) && is_numeric($_GET['max_price']) && (float)$_GET['max_price'] >= 0 ? (float)$_GET['max_price'] : null;

$sort = isset($_GET['sort']) ? trim((string)$_GET['sort']) : 'relevance';
if (!in_array($sort, ['relevance', 'price_asc', 'price_desc', 'newest', 'title_asc', 'author_asc'], true)) {
    $sort = 'relevance';
}

// Fetch website-visible hierarchical categories
$all_categories = getFlatCategoryTreeOptions($pdo, true);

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

// Build Initial SSR Query
$where_clauses = ["1=1"];
$params = [];
$resolved_cat_row = null;

if (!empty($category) && $category !== 'all') {
    $resolved_cat_row = resolveCategoryByParam($pdo, $category);
    if ($resolved_cat_row) {
        $catIds = getDescendantCategoryIds($pdo, (int)$resolved_cat_row['id'], true);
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

if ($min_price !== null) {
    $where_clauses[] = "u.sell_price >= ?";
    $params[] = $min_price;
}
if ($max_price !== null) {
    $where_clauses[] = "u.sell_price <= ?";
    $params[] = $max_price;
}

$has_search = !empty($raw_search);
if ($has_search) {
    $tokens = preg_split('/\s+/', $raw_search, 5, PREG_SPLIT_NO_EMPTY);
    foreach ($tokens as $token) {
        $escaped_token = '%' . escapeLike($token) . '%';
        if ($search_by === 'title') {
            $where_clauses[] = "(u.title LIKE ? OR u.title_en LIKE ? OR u.subtitle LIKE ?)";
            $params[] = $escaped_token; $params[] = $escaped_token; $params[] = $escaped_token;
        } elseif ($search_by === 'author') {
            $where_clauses[] = "(u.author LIKE ? OR u.author_en LIKE ? OR u.co_author LIKE ?)";
            $params[] = $escaped_token; $params[] = $escaped_token; $params[] = $escaped_token;
        } elseif ($search_by === 'publisher') {
            $where_clauses[] = "(u.publisher LIKE ?)";
            $params[] = $escaped_token;
        } elseif ($search_by === 'isbn') {
            $where_clauses[] = "(u.isbn LIKE ?)";
            $params[] = $escaped_token;
        } else {
            $where_clauses[] = "(u.title LIKE ? OR u.author LIKE ? OR u.title_en LIKE ? OR u.author_en LIKE ? OR u.co_author LIKE ? OR u.publisher LIKE ? OR u.isbn LIKE ? OR u.genre LIKE ? OR u.category_name LIKE ?)";
            for ($k = 0; $k < 9; $k++) $params[] = $escaped_token;
        }
    }
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Total count
$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM ($unified_subquery) AS u $where_sql");
$count_stmt->execute($params);
$total_books_count = (int)$count_stmt->fetchColumn();

// Sorting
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
        $order_params = [$raw_search, $prefix_search, $contains_search, $contains_search, $contains_search, $contains_search, $raw_search];
    } else {
        $order_by_sql = "ORDER BY (u.stock_qty > 0) DESC, u.created_at DESC, u.id DESC";
    }
}

$limit = 40;
$stmt = $pdo->prepare("SELECT u.* FROM ($unified_subquery) AS u $where_sql $order_by_sql LIMIT $limit");
$stmt->execute(array_merge($params, $order_params));
$initial_books = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!function_exists('getBookImage')) {
    function getBookImage($image, $productType = 'Book') {
        if (!empty($image)) {
            return '../admin/assets/book-images/' . htmlspecialchars($image, ENT_QUOTES, 'UTF-8');
        }
        if ($productType === 'Inventory') {
            return 'https://images.unsplash.com/photo-1586075010923-2dd4570fb338?q=80&w=400';
        }
        return 'https://images.unsplash.com/photo-1543002588-bfa74002ed7e?q=80&w=400';
    }
}

if (!function_exists('bn_num')) {
    function bn_num($num) {
        if ($num === null || $num === '') return '০';
        $bn_digits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return str_replace(range(0, 9), $bn_digits, (string)$num);
    }
}
?>

<style>
.autocomplete-scroll::-webkit-scrollbar { width: 5px; }
.autocomplete-scroll::-webkit-scrollbar-track { background: #faf8f5; border-radius: 8px; }
.autocomplete-scroll::-webkit-scrollbar-thumb { background: #d6d3d1; border-radius: 8px; }
.cat-sidebar-scroll::-webkit-scrollbar { width: 4px; }
.cat-sidebar-scroll::-webkit-scrollbar-thumb { background: #e7e5e4; border-radius: 8px; }
.lib-hero-title {
    font-size: clamp(1.5rem, 1.1rem + 1.8vw, 2.25rem);
    line-height: 1.2;
    text-wrap: balance;
}
.lib-hero-subtitle {
    line-height: 1.65;
    text-wrap: pretty;
    max-width: 52ch;
}
</style>

<!-- Minimal Editorial Warm Ivory Hero + Search -->
<section class="pt-28 sm:pt-32 pb-8 sm:pb-10 bg-gradient-to-b from-white via-[#fcfaf6] to-[#faf8f5] relative border-b border-stone-200/80">
    <div class="absolute inset-0 overflow-hidden pointer-events-none" aria-hidden="true">
        <div class="absolute -top-24 left-1/2 -translate-x-1/2 w-[36rem] h-[16rem] rounded-full bg-brand-gold/10 blur-3xl"></div>
    </div>

    <div class="relative z-10 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center font-anek">

        <h1 id="libHeroTitle" class="lib-hero-title font-serif font-extrabold text-brand-900 tracking-tight mb-2">
            <?php echo $resolved_cat_row ? htmlspecialchars($resolved_cat_row['name']) : 'সংগ্রহশালা ও বুকশপ'; ?>
        </h1>
        <p class="lib-hero-subtitle mx-auto text-xs sm:text-sm text-stone-500 mb-5">
            বই, লেখক, স্টেশনারি কিংবা লাইফস্টাইল প্রোডাক্ট—এক জায়গায় খুঁজুন আমাদের সম্পূর্ণ সংগ্রহশালা।
        </p>

        <!-- Slim Editorial Search Bar -->
        <div class="relative max-w-2xl mx-auto z-30 text-left">
            <div class="bg-white rounded-2xl p-1.5 shadow-lg shadow-stone-900/5 border border-stone-200/90 focus-within:border-brand-gold transition-colors flex items-center gap-1.5">
                <span class="pl-2.5 text-stone-400 shrink-0" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </span>

                <div class="relative flex-1 min-w-0">
                    <input type="text" id="librarySearchInput" aria-label="Search books and products"
                        value="<?php echo htmlspecialchars($raw_search, ENT_QUOTES, 'UTF-8'); ?>"
                        oninput="onSearchInput(event)"
                        onkeydown="onSearchKeyDown(event)"
                        placeholder="বই বা প্রোডাক্ট খুঁজুন..."
                        autocomplete="off"
                        class="w-full bg-transparent border-0 px-2 py-2 text-brand-900 placeholder-stone-400 focus:outline-none font-anek text-xs sm:text-sm">
                    <div class="absolute right-1.5 top-1/2 -translate-y-1/2 flex items-center gap-1">
                        <button type="button" id="clearSearchBtn" onclick="clearLibrarySearch()"
                            class="<?php echo empty($raw_search) ? 'hidden' : ''; ?> text-stone-400 hover:text-brand-900 p-1 rounded-full transition-colors" title="মুছে ফেলুন" aria-label="Clear search">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                        <svg id="search-spinner" class="w-3.5 h-3.5 hidden animate-spin text-brand-gold" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </div>
                </div>

                <button type="button" onclick="triggerSearchNow()"
                    class="px-4 sm:px-5 py-2 sm:py-2.5 bg-brand-900 hover:bg-brand-gold text-white hover:text-brand-900 font-anek font-bold text-xs rounded-xl transition-all flex items-center justify-center gap-1.5 shrink-0">
                    <span>খুঁজুন</span>
                </button>
            </div>

            <!-- Live Autocomplete Dropdown -->
            <div id="autocompleteDropdown" class="hidden absolute left-0 right-0 top-full mt-1.5 bg-white rounded-xl shadow-2xl border border-stone-200 overflow-hidden z-50 text-left">
                <div id="autocompleteResults" class="max-h-[300px] overflow-y-auto autocomplete-scroll divide-y divide-stone-100"></div>
                <div class="bg-[#faf8f5] px-3.5 py-1.5 border-t border-stone-200 flex justify-between items-center text-[10px] font-anek text-stone-500">
                    <span>সকল ফলাফলের জন্য Enter চাপুন</span>
                    <button type="button" onclick="hideAutocomplete()" class="text-brand-900 font-bold hover:text-brand-gold">বন্ধ করুন</button>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Minimal Premium Storefront -->
<main class="bg-[#faf8f5] min-h-screen py-6 sm:py-8 font-anek">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <!-- Mobile Filter Bar -->
        <div class="lg:hidden flex items-center justify-between gap-2.5 mb-4">
            <button type="button" onclick="toggleFilterDrawer()"
                class="flex-1 inline-flex items-center justify-center gap-2 px-3.5 py-2 bg-white border border-stone-200/80 rounded-xl text-xs font-bold text-brand-900">
                <svg class="w-3.5 h-3.5 text-brand-gold" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path></svg>
                <span>ফিল্টার</span>
                <span id="activeFiltersBadge" class="hidden px-1.5 py-0.5 rounded-full bg-brand-gold text-brand-900 text-[10px]">0</span>
            </button>
            <div class="text-[11px] font-medium text-stone-500 bg-white px-3 py-2 rounded-xl border border-stone-200/80">
                মোট <span class="font-bold text-brand-900" id="mobile-count-mirror"><?php echo bn_num($total_books_count); ?></span>টি
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- Compact Left Sidebar -->
            <aside id="advancedFilterPanel" class="hidden lg:block lg:col-span-3 space-y-4 lg:sticky lg:top-24">
                
                <!-- 1. Category Tree Card -->
                <div class="bg-white rounded-xl border border-stone-200/70 p-4">
                    <div class="flex items-center justify-between mb-2.5 pb-2 border-b border-stone-100">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-stone-500">ক্যাটাগরি</h3>
                        <a href="../category/index.php" class="text-[10px] font-semibold text-brand-gold hover:underline">সব দেখুন</a>
                    </div>

                    <select id="filterCategory" onchange="applyFilters()" class="hidden">
                        <option value="all">সব ক্যাটাগরি</option>
                        <?php foreach ($all_categories as $c):
                            $cVal = $c['slug'] ?: $c['name'];
                            $isSelected = ($resolved_cat_row && (int)$resolved_cat_row['id'] === (int)$c['id']) || $category === $c['name'] || $category === $c['slug'];
                        ?>
                            <option value="<?php echo htmlspecialchars($cVal, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <div class="space-y-0.5 max-h-60 overflow-y-auto cat-sidebar-scroll pr-1">
                        <button type="button" onclick="selectCategory('all')" data-cat-btn="all"
                            class="cat-tree-btn w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-[11px] transition-all <?php echo empty($category) || $category === 'all' ? 'bg-brand-900 text-white font-bold' : 'text-stone-600 hover:bg-[#faf8f5]'; ?>">
                            <span>সব প্রোডাক্ট</span>
                            <span class="text-[10px] opacity-70"><?php echo bn_num($total_books_count); ?></span>
                        </button>
                        <?php foreach ($all_categories as $c):
                            $cVal = $c['slug'] ?: $c['name'];
                            $isSel = ($resolved_cat_row && (int)$resolved_cat_row['id'] === (int)$c['id']) || $category === $c['name'] || $category === $c['slug'];
                            $padLeft = 10 + ((int)$c['depth'] * 12);
                        ?>
                            <button type="button" onclick="selectCategory('<?php echo htmlspecialchars($cVal, ENT_QUOTES, 'UTF-8'); ?>')" data-cat-btn="<?php echo htmlspecialchars($cVal, ENT_QUOTES, 'UTF-8'); ?>" data-cat-name="<?php echo htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                style="padding-left: <?php echo $padLeft; ?>px;"
                                class="cat-tree-btn w-full flex items-center justify-between pr-2.5 py-1.5 rounded-lg text-[11px] transition-all <?php echo $isSel ? 'bg-brand-900 text-white font-bold' : 'text-stone-600 hover:bg-[#faf8f5]'; ?>">
                                <span class="truncate flex items-center gap-1">
                                    <?php if ((int)$c['depth'] > 0): ?><span class="opacity-40">└</span><?php endif; ?>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </span>
                                <span class="text-[10px] opacity-70 shrink-0"><?php echo bn_num($c['web_count']); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 2. Product Type & Availability -->
                <div class="bg-white rounded-xl border border-stone-200/70 p-4 space-y-3.5">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-stone-500 mb-2">প্রোডাক্ট ধরন</label>
                        <div class="grid grid-cols-3 gap-1 bg-[#faf8f5] p-0.5 rounded-lg border border-stone-200/60">
                            <button type="button" onclick="setProductType('all')" data-ptype="all"
                                class="ptype-btn py-1 rounded-md text-[11px] font-bold transition-all <?php echo $product_type === 'all' ? 'bg-white text-brand-900 shadow-2xs' : 'text-stone-500 hover:text-brand-900'; ?>">সব</button>
                            <button type="button" onclick="setProductType('Book')" data-ptype="Book"
                                class="ptype-btn py-1 rounded-md text-[11px] font-bold transition-all <?php echo $product_type === 'Book' ? 'bg-white text-brand-900 shadow-2xs' : 'text-stone-500 hover:text-brand-900'; ?>">বই</button>
                            <button type="button" onclick="setProductType('Inventory')" data-ptype="Inventory"
                                class="ptype-btn py-1 rounded-md text-[11px] font-bold transition-all <?php echo $product_type === 'Inventory' ? 'bg-white text-brand-900 shadow-2xs' : 'text-stone-500 hover:text-brand-900'; ?>">অন্যান্য</button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-stone-500 mb-1.5">প্রাপ্যতা</label>
                        <select id="filterStock" onchange="applyFilters()"
                            class="w-full bg-[#faf8f5] border border-stone-200/80 rounded-lg px-2.5 py-1.5 text-[11px] font-medium text-brand-900 focus:outline-none focus:border-brand-gold">
                            <option value="all" <?php echo $stock === 'all' && $borrowable === 'all' ? 'selected' : ''; ?>>সব প্রোডাক্ট</option>
                            <option value="in_stock" <?php echo $stock === 'in_stock' ? 'selected' : ''; ?>>স্টকে আছে</option>
                            <option value="borrowable" <?php echo $borrowable === '1' ? 'selected' : ''; ?>>লাইব্রেরিতে ধারযোগ্য</option>
                            <option value="out_of_stock" <?php echo $stock === 'out_of_stock' ? 'selected' : ''; ?>>স্টক আউট</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-stone-500 mb-1.5">মূল্য সীমা (৳)</label>
                        <div class="flex items-center gap-1.5 mb-2">
                            <input type="number" id="filterMinPrice" placeholder="সর্বনিম্ন" min="0"
                                value="<?php echo $min_price !== null ? (float)$min_price : ''; ?>"
                                class="w-1/2 bg-[#faf8f5] border border-stone-200/80 rounded-lg px-2 py-1.5 text-[11px] text-brand-900 focus:outline-none focus:border-brand-gold">
                            <span class="text-stone-400 text-xs">-</span>
                            <input type="number" id="filterMaxPrice" placeholder="সর্বোচ্চ" min="0"
                                value="<?php echo $max_price !== null ? (float)$max_price : ''; ?>"
                                class="w-1/2 bg-[#faf8f5] border border-stone-200/80 rounded-lg px-2 py-1.5 text-[11px] text-brand-900 focus:outline-none focus:border-brand-gold">
                        </div>
                        <div class="flex flex-wrap gap-1 mb-2.5">
                            <button type="button" onclick="setPriceRange(0, 300)" class="px-2 py-0.5 rounded-md text-[10px] bg-[#faf8f5] border border-stone-200/80 hover:border-brand-gold text-stone-600">৳300-</button>
                            <button type="button" onclick="setPriceRange(301, 600)" class="px-2 py-0.5 rounded-md text-[10px] bg-[#faf8f5] border border-stone-200/80 hover:border-brand-gold text-stone-600">৳301-600</button>
                            <button type="button" onclick="setPriceRange(601, null)" class="px-2 py-0.5 rounded-md text-[10px] bg-[#faf8f5] border border-stone-200/80 hover:border-brand-gold text-stone-600">৳600+</button>
                        </div>
                        <button type="button" onclick="applyFilters()" class="w-full py-1.5 bg-brand-900 hover:bg-brand-gold hover:text-brand-900 text-white rounded-lg text-[11px] font-bold transition-colors">
                            প্রয়োগ করুন
                        </button>
                    </div>

                    <button type="button" onclick="resetAllFilters()" class="w-full pt-2 border-t border-stone-100 text-[11px] font-semibold text-stone-400 hover:text-rose-600 text-center transition-colors">
                        রিসেট করুন
                    </button>
                </div>
            </aside>

            <!-- Right Main Content Area -->
            <div class="lg:col-span-9">
                <!-- Minimal Results Toolbar -->
                <div class="bg-white rounded-xl border border-stone-200/70 px-4 py-2.5 mb-4 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-stone-500">
                        মোট <span id="book-count-total" class="text-brand-900 font-bold text-sm"><?php echo bn_num($total_books_count); ?></span>টি প্রোডাক্ট
                    </p>

                    <div class="flex items-center gap-2">
                        <label for="filterSort" class="text-[11px] text-stone-400 hidden sm:inline">সাজান:</label>
                        <select id="filterSort" onchange="applyFilters()"
                            class="bg-[#faf8f5] border border-stone-200/80 rounded-lg px-2.5 py-1.5 text-[11px] font-semibold text-brand-900 focus:outline-none focus:border-brand-gold cursor-pointer">
                            <option value="relevance" <?php echo $sort === 'relevance' ? 'selected' : ''; ?>>সেরা মিল</option>
                            <option value="newest" <?php echo $sort === 'newest' ? 'selected' : ''; ?>>নতুন সংযোজিত</option>
                            <option value="price_asc" <?php echo $sort === 'price_asc' ? 'selected' : ''; ?>>দাম: কম থেকে বেশি</option>
                            <option value="price_desc" <?php echo $sort === 'price_desc' ? 'selected' : ''; ?>>দাম: বেশি থেকে কম</option>
                            <option value="title_asc" <?php echo $sort === 'title_asc' ? 'selected' : ''; ?>>নাম (A-Z)</option>
                            <option value="author_asc" <?php echo $sort === 'author_asc' ? 'selected' : ''; ?>>লেখক (A-Z)</option>
                        </select>
                    </div>
                </div>

                <!-- Active Filter Chips -->
                <div id="activeChipsContainer" class="mb-4 flex flex-wrap items-center gap-1.5 empty:hidden"></div>

                <!-- Empty State -->
                <div id="no-results" class="<?php echo empty($initial_books) ? '' : 'hidden'; ?> text-center py-16 bg-white rounded-2xl border border-stone-200/70 mb-6">
                    <h3 class="text-base font-bold text-brand-900">কোনো প্রোডাক্ট পাওয়া যায়নি</h3>
                    <p class="text-stone-500 mt-1 text-xs max-w-sm mx-auto">আপনার খোঁজ বা ফিল্টার পরিবর্তন করে পুনরায় চেষ্টা করুন।</p>
                    <button type="button" onclick="resetAllFilters()"
                        class="mt-4 px-5 py-2 rounded-lg bg-brand-gold text-brand-900 font-bold text-xs hover:bg-amber-400 transition-colors">
                        সব প্রোডাক্ট দেখুন
                    </button>
                </div>

                <!-- Minimal Scaled-Down Product Grid (4 cols lg, 5 cols xl? 4 cols in 9-col container = sleek compact cards!) -->
                <div id="library-book-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3.5 sm:gap-4">
                    <?php foreach ($initial_books as $book):
                        $ptype = $book['product_type'] ?? 'Book';
                        $img = getBookImage($book['cover_image'], $ptype);
                        $isOutOfStock = $book['stock_qty'] <= 0;
                        $isLowStock = !$isOutOfStock && $book['stock_qty'] <= 5;
                        $canBorrow = ($book['is_borrowable'] == 1 && !$isOutOfStock && $ptype === 'Book');
                        $has_disc = ($book['discount_price'] > 0 && $book['discount_price'] < $book['sell_price']);
                        $effective_price = $has_disc ? (float)$book['discount_price'] : (float)$book['sell_price'];
                        $book_url = ($ptype === 'Inventory')
                            ? '../book-details.php?type=inventory&id=' . (int)$book['id']
                            : (!empty($book['slug']) ? '../books/' . urlencode($book['slug']) : '../book-details.php?id=' . (int)$book['id']);
                        $cartData = htmlspecialchars(json_encode([
                            'id' => (int)$book['id'],
                            'item_type' => $ptype,
                            'title' => (string)($book['title'] ?? ''),
                            'price' => $effective_price,
                            'img' => $img,
                            'author' => (string)($book['author'] ?? '')
                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        $borrowData = htmlspecialchars(json_encode([
                            'id' => (int)$book['id'],
                            'item_type' => 'Book',
                            'title' => (string)($book['title'] ?? ''),
                            'price' => 0,
                            'img' => $img,
                            'author' => (string)($book['author'] ?? '')
                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    ?>
                    <article class="group bg-white rounded-xl border border-stone-200/70 overflow-hidden hover:shadow-md hover:border-brand-gold/60 transition-all duration-300 flex flex-col <?php echo $isOutOfStock ? 'opacity-75' : ''; ?>">
                        <a href="<?php echo $book_url; ?>" class="relative aspect-[3/4] bg-[#f4f1ea] overflow-hidden block">
                            <img src="<?php echo $img; ?>" alt="<?php echo htmlspecialchars($book['title']); ?>"
                                class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105 <?php echo $isOutOfStock ? 'grayscale' : ''; ?>" loading="lazy">

                            <?php if ($isOutOfStock): ?>
                                <span class="absolute top-2 left-2 bg-rose-600/90 text-white text-[9px] font-bold px-2 py-0.5 rounded-full">স্টক আউট</span>
                            <?php elseif ($isLowStock): ?>
                                <span class="absolute top-2 left-2 bg-amber-500/90 text-white text-[9px] font-bold px-2 py-0.5 rounded-full">অল্প বাকি</span>
                            <?php endif; ?>

                            <?php if ($canBorrow): ?>
                                <span class="absolute top-2 right-2 bg-white/90 text-emerald-700 text-[9px] font-bold px-1.5 py-0.5 rounded-full border border-emerald-200">ধারযোগ্য</span>
                            <?php endif; ?>
                        </a>

                        <div class="p-2.5 sm:p-3 flex-1 flex flex-col">
                            <span class="text-[9px] font-semibold uppercase tracking-wider text-stone-400 mb-0.5 truncate">
                                <?php echo htmlspecialchars($book['category_name'] ?? 'অন্যান্য'); ?>
                            </span>
                            <a href="<?php echo $book_url; ?>" class="block">
                                <h3 class="font-serif text-[13px] font-bold text-brand-900 group-hover:text-brand-gold transition-colors line-clamp-1 leading-snug">
                                    <?php echo htmlspecialchars($book['title']); ?>
                                </h3>
                            </a>
                            <?php if (!empty($book['author'])): ?>
                                <p class="text-[11px] text-stone-400 mt-0.5 line-clamp-1"><?php echo htmlspecialchars($book['author']); ?></p>
                            <?php endif; ?>

                            <div class="mt-auto pt-2.5 flex items-center justify-between gap-1.5 border-t border-stone-100/80">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-sm font-bold text-brand-900">৳<?php echo (int)$effective_price; ?></span>
                                    <?php if ($has_disc): ?>
                                        <span class="text-[10px] text-stone-400 line-through">৳<?php echo (int)$book['sell_price']; ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="flex items-center gap-1">
                                    <?php if ($isOutOfStock): ?>
                                        <span class="text-[10px] text-stone-400 font-semibold">নেই</span>
                                    <?php else: ?>
                                        <button type="button" onclick='addToCart(<?php echo $cartData; ?>)'
                                            class="px-2.5 py-1 bg-brand-900 hover:bg-brand-gold text-white hover:text-brand-900 rounded-lg text-[11px] font-bold transition-colors">
                                            + কার্ট
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canBorrow): ?>
                                        <button type="button" onclick='borrowBook(<?php echo $borrowData; ?>)' title="লাইব্রেরি থেকে ধার নিন"
                                            class="px-2 py-1 bg-[#faf8f5] hover:bg-emerald-50 text-stone-600 hover:text-emerald-700 border border-stone-200 rounded-lg text-[10px] font-bold transition-colors">
                                            ধার
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination Controls -->
                <div id="pagination-controls" class="flex flex-wrap justify-center items-center gap-2 mt-10 mb-8">
                    <?php
                    $total_pages = ceil($total_books_count / $limit);
                    if ($total_pages > 1) {
                        echo '<button disabled class="px-3.5 py-2 rounded-xl border border-brand-gold bg-brand-gold text-brand-900 font-bold text-xs sm:text-sm">১</button>';
                        if ($total_pages >= 2) echo '<button onclick="fetchPage(2)" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 text-xs sm:text-sm">' . bn_num(2) . '</button>';
                        if ($total_pages >= 3) echo '<button onclick="fetchPage(3)" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 text-xs sm:text-sm">' . bn_num(3) . '</button>';
                        if ($total_pages > 3) {
                            echo '<span class="px-2 text-stone-400">...</span>';
                            echo '<button onclick="fetchPage('.$total_pages.')" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 text-xs sm:text-sm">' . bn_num($total_pages) . '</button>';
                        }
                        echo '<button onclick="fetchPage(2)" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 font-bold text-xs sm:text-sm">পরবর্তী &raquo;</button>';
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
    let currentPage = 1;
    let isLoading = false;
    const itemsPerPage = 40;

    let searchState = {
        search: '<?php echo addslashes($raw_search); ?>',
        search_by: '<?php echo addslashes($search_by); ?>',
        category: '<?php echo addslashes($category); ?>',
        product_type: '<?php echo addslashes($product_type); ?>',
        stock: '<?php echo addslashes($stock); ?>',
        borrowable: '<?php echo addslashes($borrowable); ?>',
        min_price: '<?php echo $min_price !== null ? (float)$min_price : ''; ?>',
        max_price: '<?php echo $max_price !== null ? (float)$max_price : ''; ?>',
        sort: '<?php echo addslashes($sort); ?>',
        page: 1
    };

    const searchInput = document.getElementById('librarySearchInput');
    const searchScopeSelect = document.getElementById('searchScopeSelect');
    const clearSearchBtn = document.getElementById('clearSearchBtn');
    const searchSpinner = document.getElementById('search-spinner');
    const autocompleteDropdown = document.getElementById('autocompleteDropdown');
    const autocompleteResults = document.getElementById('autocompleteResults');
    const grid = document.getElementById('library-book-grid');
    const totalCountEl = document.getElementById('book-count-total');
    const mobileCountEl = document.getElementById('mobile-count-mirror');
    const noResultsEl = document.getElementById('no-results');
    const paginationContainer = document.getElementById('pagination-controls');
    const activeChipsContainer = document.getElementById('activeChipsContainer');
    const activeFiltersBadge = document.getElementById('activeFiltersBadge');

    const bnNum = (num) => {
        if (num === null || num === undefined) return '০';
        const digits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return num.toString().split('').map(d => digits[d] || d).join('');
    };

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    document.addEventListener('DOMContentLoaded', () => {
        updateActiveChips();
        updateActiveFilterBadge();
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#autocompleteDropdown') && !e.target.closest('#librarySearchInput')) {
            hideAutocomplete();
        }
    });

    let searchDebounceTimer = null;
    let autocompleteDebounceTimer = null;

    function onSearchInput(event) {
        const query = event.target.value.trim();
        searchState.search = query;
        clearSearchBtn.classList.toggle('hidden', query.length === 0);
        if (query.length === 0) hideAutocomplete();

        clearTimeout(autocompleteDebounceTimer);
        if (query.length >= 2) {
            autocompleteDebounceTimer = setTimeout(() => fetchAutocomplete(query), 250);
        } else {
            hideAutocomplete();
        }

        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(() => fetchPage(1), 600);
    }

    function onSearchKeyDown(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            hideAutocomplete();
            clearTimeout(searchDebounceTimer);
            fetchPage(1);
        } else if (event.key === 'Escape') {
            hideAutocomplete();
        }
    }

    function onScopeChange() {
        if (searchScopeSelect) searchState.search_by = searchScopeSelect.value;
        fetchPage(1);
    }

    function triggerSearchNow() {
        hideAutocomplete();
        clearTimeout(searchDebounceTimer);
        fetchPage(1);
    }

    function clearLibrarySearch() {
        searchInput.value = '';
        searchState.search = '';
        clearSearchBtn.classList.add('hidden');
        hideAutocomplete();
        fetchPage(1);
    }

    function selectCategory(catVal) {
        searchState.category = catVal;
        const select = document.getElementById('filterCategory');
        if (select) select.value = catVal;
        document.querySelectorAll('.cat-tree-btn').forEach(btn => {
            const active = btn.dataset.catBtn === catVal;
            btn.className = 'cat-tree-btn w-full flex items-center justify-between pr-3 py-2 rounded-xl text-xs transition-all ' +
                (active ? 'bg-brand-900 text-white font-bold' : 'text-stone-700 hover:bg-[#faf8f5]');
            if (btn.dataset.catBtn === 'all') btn.style.paddingLeft = '12px';
        });
        updateHeroTitle(catVal);
        fetchPage(1);
    }

    const DEFAULT_HERO_TITLE = 'সংগ্রহশালা ও বুকশপ';
    function updateHeroTitle(catVal) {
        const titleEl = document.getElementById('libHeroTitle');
        if (!titleEl) return;
        let name = DEFAULT_HERO_TITLE;
        if (catVal && catVal !== 'all') {
            const btn = Array.from(document.querySelectorAll('.cat-tree-btn')).find(b => b.dataset.catBtn === catVal);
            name = (btn && btn.dataset.catName) ? btn.dataset.catName : catVal;
        }
        titleEl.textContent = name;
    }

    function setProductType(ptype) {
        searchState.product_type = ptype;
        document.querySelectorAll('.ptype-btn').forEach(btn => {
            const active = btn.dataset.ptype === ptype;
            btn.className = 'ptype-btn py-1.5 rounded-lg text-[11px] font-bold transition-all ' +
                (active ? 'bg-white text-brand-900 shadow-xs' : 'text-stone-500 hover:text-brand-900');
        });
        fetchPage(1);
    }

    function setPriceRange(min, max) {
        searchState.min_price = min !== null ? min : '';
        searchState.max_price = max !== null ? max : '';
        document.getElementById('filterMinPrice').value = searchState.min_price;
        document.getElementById('filterMaxPrice').value = searchState.max_price;
        fetchPage(1);
    }

    function toggleFilterDrawer() {
        const panel = document.getElementById('advancedFilterPanel');
        if (panel) panel.classList.toggle('hidden');
    }

    function applyFilters() {
        const stockVal = document.getElementById('filterStock').value;
        if (stockVal === 'borrowable') {
            searchState.borrowable = '1';
            searchState.stock = 'all';
        } else {
            searchState.borrowable = 'all';
            searchState.stock = stockVal;
        }
        searchState.min_price = document.getElementById('filterMinPrice').value.trim();
        searchState.max_price = document.getElementById('filterMaxPrice').value.trim();
        searchState.sort = document.getElementById('filterSort').value;
        fetchPage(1);
    }

    function resetAllFilters() {
        searchState = { search: '', search_by: 'all', category: 'all', product_type: 'all', stock: 'all', borrowable: 'all', min_price: '', max_price: '', sort: 'relevance', page: 1 };
        searchInput.value = '';
        if (searchScopeSelect) searchScopeSelect.value = 'all';
        clearSearchBtn.classList.add('hidden');
        document.getElementById('filterCategory').value = 'all';
        document.getElementById('filterStock').value = 'all';
        document.getElementById('filterMinPrice').value = '';
        document.getElementById('filterMaxPrice').value = '';
        document.getElementById('filterSort').value = 'relevance';
        selectCategory('all');
        setProductType('all');
    }

    function removeFilter(key) {
        if (key === 'search') {
            searchState.search = ''; searchInput.value = ''; clearSearchBtn.classList.add('hidden');
        } else if (key === 'category') {
            selectCategory('all'); return;
        } else if (key === 'product_type') {
            setProductType('all'); return;
        } else if (key === 'stock' || key === 'borrowable') {
            searchState.stock = 'all'; searchState.borrowable = 'all'; document.getElementById('filterStock').value = 'all';
        } else if (key === 'price') {
            searchState.min_price = ''; searchState.max_price = ''; document.getElementById('filterMinPrice').value = ''; document.getElementById('filterMaxPrice').value = '';
        }
        fetchPage(1);
    }

    function updateActiveChips() {
        if (!activeChipsContainer) return;
        let chipsHtml = '';
        if (searchState.search) {
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white text-brand-900 border border-stone-200">🔍 "${escapeHtml(searchState.search)}" <button onclick="removeFilter('search')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        }
        if (searchState.category && searchState.category !== 'all') {
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white text-brand-900 border border-stone-200">📁 ${escapeHtml(searchState.category)} <button onclick="removeFilter('category')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        }
        if (searchState.product_type && searchState.product_type !== 'all') {
            const ptLabel = searchState.product_type === 'Book' ? 'শুধু বই' : 'অন্যান্য প্রোডাক্ট';
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white text-brand-900 border border-stone-200">🏷️ ${ptLabel} <button onclick="removeFilter('product_type')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        }
        if (searchState.borrowable === '1') {
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">📖 ধারযোগ্য <button onclick="removeFilter('borrowable')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        } else if (searchState.stock === 'in_stock') {
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-800 border border-blue-200">✅ স্টকে আছে <button onclick="removeFilter('stock')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        }
        if (searchState.min_price || searchState.max_price) {
            chipsHtml += `<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white text-brand-900 border border-stone-200">৳${searchState.min_price || 0} - ${searchState.max_price ? '৳' + searchState.max_price : '∞'} <button onclick="removeFilter('price')" class="hover:text-rose-600 font-bold ml-1">&times;</button></span>`;
        }
        activeChipsContainer.innerHTML = chipsHtml;
    }

    function updateActiveFilterBadge() {
        if (!activeFiltersBadge) return;
        let count = 0;
        if (searchState.category && searchState.category !== 'all') count++;
        if (searchState.product_type && searchState.product_type !== 'all') count++;
        if (searchState.stock !== 'all' || searchState.borrowable !== 'all') count++;
        if (searchState.min_price || searchState.max_price) count++;
        activeFiltersBadge.innerText = count;
        activeFiltersBadge.classList.toggle('hidden', count === 0);
    }

    let autocompleteController = null;

    async function fetchAutocomplete(query) {
        if (autocompleteController) autocompleteController.abort();
        autocompleteController = new AbortController();
        const { signal } = autocompleteController;
        try {
            const params = new URLSearchParams({ search: query, search_by: searchState.search_by, mode: 'autocomplete', limit: 6 });
            const res = await fetch(`fetch_books.php?${params.toString()}`, { signal });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const data = await res.json();
            // Ignore responses for a query the user has already changed
            if (query !== searchInput.value.trim()) return;
            if (data.success && data.books && data.books.length > 0) {
                autocompleteResults.innerHTML = data.books.map(book => {
                    const isOut = parseInt(book.stock_qty) <= 0;
                    const bookUrl = book.url || `../book-details.php?id=${book.id}`;
                    return `
                        <a href="${bookUrl}" class="flex items-center gap-3.5 p-3 hover:bg-[#faf8f5] transition-colors group">
                            <img src="${escapeHtml(book.img)}" class="w-11 h-14 object-cover rounded-lg border border-stone-200 flex-shrink-0" alt="">
                            <div class="flex-1 min-w-0">
                                <h4 class="text-sm font-bold text-brand-900 group-hover:text-brand-gold truncate">${escapeHtml(book.title)}</h4>
                                ${book.author ? `<p class="text-xs text-stone-500 truncate mt-0.5">${escapeHtml(book.author)}</p>` : ''}
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="text-[10px] font-bold text-brand-gold bg-[#faf8f5] px-2 py-0.5 rounded">${escapeHtml(book.category)}</span>
                                    <span class="text-xs font-bold text-brand-900">৳${book.price}</span>
                                    ${isOut ? '<span class="text-[10px] text-rose-600 font-semibold">স্টক নেই</span>' : ''}
                                </div>
                            </div>
                        </a>`;
                }).join('');
                autocompleteDropdown.classList.remove('hidden');
            } else {
                hideAutocomplete();
            }
        } catch (err) {
            if (err.name === 'AbortError') return;
            hideAutocomplete();
        }
    }

    function hideAutocomplete() {
        if (autocompleteDropdown) autocompleteDropdown.classList.add('hidden');
    }

    // ---- Result fetching: latest request wins, small in-memory cache, delayed loader ----
    const RESULT_CACHE_MAX = 30;
    const RESULT_CACHE_TTL = 60 * 1000;
    const resultCache = new Map();
    const inflightPrefetch = new Map();
    let pageController = null;
    let loaderTimer = null;

    function buildApiParams(state, pageNum) {
        return new URLSearchParams({
            search: state.search,
            search_by: state.search_by,
            category: state.category,
            product_type: state.product_type,
            stock: state.stock,
            borrowable: state.borrowable,
            min_price: state.min_price,
            max_price: state.max_price,
            sort: state.sort,
            page: pageNum,
            limit: itemsPerPage
        }).toString();
    }

    function getCachedResult(key) {
        const hit = resultCache.get(key);
        if (!hit) return null;
        if (Date.now() - hit.time > RESULT_CACHE_TTL) { resultCache.delete(key); return null; }
        return hit.data;
    }

    function setCachedResult(key, data) {
        resultCache.delete(key);
        resultCache.set(key, { data, time: Date.now() });
        if (resultCache.size > RESULT_CACHE_MAX) resultCache.delete(resultCache.keys().next().value);
    }

    async function requestResults(key, signal) {
        const cached = getCachedResult(key);
        if (cached) return cached;
        if (inflightPrefetch.has(key)) return inflightPrefetch.get(key);
        const res = await fetch(`fetch_books.php?${key}`, { signal });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        setCachedResult(key, data);
        return data;
    }

    // Warm the cache when the user hovers a category (results usually ready by click time)
    function prefetchCategory(catVal) {
        const key = buildApiParams({ ...searchState, category: catVal }, 1);
        if (getCachedResult(key) || inflightPrefetch.has(key)) return;
        const p = fetch(`fetch_books.php?${key}`)
            .then(res => { if (!res.ok) throw new Error(`HTTP ${res.status}`); return res.json(); })
            .then(data => { setCachedResult(key, data); return data; })
            .finally(() => inflightPrefetch.delete(key));
        p.catch(() => {});
        inflightPrefetch.set(key, p);
    }

    document.addEventListener('pointerenter', (e) => {
        const btn = e.target.closest && e.target.closest('.cat-tree-btn');
        if (btn && btn.dataset.catBtn) prefetchCategory(btn.dataset.catBtn);
    }, true);

    function showLoading() {
        clearTimeout(loaderTimer);
        // Only show the loader if the response is not near-instant (avoids flicker)
        loaderTimer = setTimeout(() => {
            searchSpinner.classList.remove('hidden');
            grid.style.opacity = '0.45';
            grid.style.pointerEvents = 'none';
            grid.setAttribute('aria-busy', 'true');
        }, 120);
    }

    function hideLoading() {
        clearTimeout(loaderTimer);
        searchSpinner.classList.add('hidden');
        grid.style.opacity = '1';
        grid.style.pointerEvents = 'auto';
        grid.removeAttribute('aria-busy');
    }

    async function fetchPage(pageNum) {
        // Cancel any older request so the latest filter always wins
        if (pageController) pageController.abort();
        pageController = new AbortController();
        const { signal } = pageController;

        const pageChanged = pageNum !== currentPage;
        isLoading = true;
        currentPage = pageNum;
        searchState.page = pageNum;

        const urlParams = new URLSearchParams();
        if (searchState.search) urlParams.set('search', searchState.search);
        if (searchState.search_by && searchState.search_by !== 'all') urlParams.set('search_by', searchState.search_by);
        if (searchState.category && searchState.category !== 'all') urlParams.set('category', searchState.category);
        if (searchState.product_type && searchState.product_type !== 'all') urlParams.set('product_type', searchState.product_type);
        if (searchState.stock && searchState.stock !== 'all') urlParams.set('stock', searchState.stock);
        if (searchState.borrowable && searchState.borrowable !== 'all') urlParams.set('borrowable', searchState.borrowable);
        if (searchState.min_price) urlParams.set('min_price', searchState.min_price);
        if (searchState.max_price) urlParams.set('max_price', searchState.max_price);
        if (searchState.sort && searchState.sort !== 'relevance') urlParams.set('sort', searchState.sort);
        if (pageNum > 1) urlParams.set('page', pageNum);

        window.history.replaceState({ ...searchState }, '', window.location.pathname + (urlParams.toString() ? '?' + urlParams.toString() : ''));
        updateActiveChips();
        updateActiveFilterBadge();

        const key = buildApiParams(searchState, pageNum);
        const cachedData = getCachedResult(key);
        if (!cachedData) showLoading();

        try {
            const data = cachedData || await requestResults(key, signal);
            if (signal.aborted) return;

            totalCountEl.innerText = bnNum(data.total);
            if (mobileCountEl) mobileCountEl.innerText = bnNum(data.total);
            grid.innerHTML = '';

            if (!data.books || data.books.length === 0) {
                noResultsEl.classList.remove('hidden');
                if (paginationContainer) paginationContainer.innerHTML = '';
            } else {
                noResultsEl.classList.add('hidden');
                grid.innerHTML = data.books.map(book => {
                    const isOut = parseInt(book.stock_qty) <= 0;
                    const isLow = !isOut && parseInt(book.stock_qty) <= 5;
                    const canBorrow = parseInt(book.is_borrowable) === 1 && !isOut && book.item_type !== 'Inventory';
                    const bookUrl = book.url || `../book-details.php?id=${book.id}`;
                    const cartPayload = JSON.stringify({
                        id: Number(book.id),
                        item_type: String(book.item_type || 'Book'),
                        title: String(book.title || ''),
                        price: Number(book.price || 0),
                        img: String(book.img || ''),
                        author: String(book.author || '')
                    }).replace(/'/g, '&#39;').replace(/"/g, '&quot;');
                    const borrowPayload = JSON.stringify({
                        id: Number(book.id),
                        item_type: 'Book',
                        title: String(book.title || ''),
                        price: 0,
                        img: String(book.img || ''),
                        author: String(book.author || '')
                    }).replace(/'/g, '&#39;').replace(/"/g, '&quot;');

                    return `
                    <article class="group bg-white rounded-xl border border-stone-200/70 overflow-hidden hover:shadow-md hover:border-brand-gold/60 transition-all duration-300 flex flex-col ${isOut ? 'opacity-75' : ''}">
                        <a href="${bookUrl}" class="relative aspect-[3/4] bg-[#f4f1ea] overflow-hidden block">
                            <img src="${escapeHtml(book.img)}" alt="${escapeHtml(book.title)}" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105 ${isOut ? 'grayscale' : ''}" loading="lazy">
                            ${isOut ? '<span class="absolute top-2 left-2 bg-rose-600/90 text-white text-[9px] font-bold px-2 py-0.5 rounded-full">স্টক আউট</span>' : (isLow ? '<span class="absolute top-2 left-2 bg-amber-500/90 text-white text-[9px] font-bold px-2 py-0.5 rounded-full">অল্প বাকি</span>' : '')}
                            ${canBorrow ? '<span class="absolute top-2 right-2 bg-white/90 text-emerald-700 text-[9px] font-bold px-1.5 py-0.5 rounded-full border border-emerald-200">ধারযোগ্য</span>' : ''}
                        </a>
                        <div class="p-2.5 sm:p-3 flex-1 flex flex-col">
                            <span class="text-[9px] font-semibold uppercase tracking-wider text-stone-400 mb-0.5 truncate">${escapeHtml(book.category)}</span>
                            <a href="${bookUrl}" class="block">
                                <h3 class="font-serif text-[13px] font-bold text-brand-900 group-hover:text-brand-gold transition-colors line-clamp-1 leading-snug">${escapeHtml(book.title)}</h3>
                            </a>
                            ${book.author ? `<p class="text-[11px] text-stone-400 mt-0.5 line-clamp-1">${escapeHtml(book.author)}</p>` : ''}
                            <div class="mt-auto pt-2.5 flex items-center justify-between gap-1.5 border-t border-stone-100/80">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-sm font-bold text-brand-900">৳${parseInt(book.price)}</span>
                                    ${book.has_discount ? `<span class="text-[10px] text-stone-400 line-through">৳${parseInt(book.original_price)}</span>` : ''}
                                </div>
                                <div class="flex items-center gap-1">
                                    ${isOut
                                        ? '<span class="text-[10px] text-stone-400 font-semibold">নেই</span>'
                                        : `<button type="button" onclick='addToCart(${cartPayload})' class="px-2.5 py-1 bg-brand-900 hover:bg-brand-gold text-white hover:text-brand-900 rounded-lg text-[11px] font-bold transition-colors">+ কার্ট</button>`
                                    }
                                    ${canBorrow ? `<button type="button" onclick='borrowBook(${borrowPayload})' class="px-2 py-1 bg-[#faf8f5] hover:bg-emerald-50 text-stone-600 hover:text-emerald-700 border border-stone-200 rounded-lg text-[10px] font-bold transition-colors">ধার</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </article>`;
                }).join('');
                renderPagination(data.page, data.total_pages);
            }

            if (pageChanged) {
                const top = grid.getBoundingClientRect().top + window.scrollY - 110;
                if (window.scrollY > top) window.scrollTo({ top, behavior: 'smooth' });
            }
        } catch (err) {
            if (err.name === 'AbortError') return;
            console.error('Fetch error:', err);
            grid.innerHTML = `<div class="col-span-full text-center py-12 text-sm text-stone-500">
                ফলাফল লোড করা যায়নি।
                <button type="button" onclick="fetchPage(${pageNum})" class="ml-1 font-bold text-brand-900 hover:text-brand-gold underline">আবার চেষ্টা করুন</button>
            </div>`;
            if (paginationContainer) paginationContainer.innerHTML = '';
        } finally {
            if (!signal.aborted) {
                isLoading = false;
                hideLoading();
            }
        }
    }

    function renderPagination(current, total) {
        if (!paginationContainer) return;
        if (total <= 1) { paginationContainer.innerHTML = ''; return; }
        let html = '';
        if (current > 1) html += `<button onclick="fetchPage(${current - 1})" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 font-bold text-xs sm:text-sm">&laquo; পূর্ববর্তী</button>`;
        let start = Math.max(1, current - 2);
        let end = Math.min(total, current + 2);
        for (let i = start; i <= end; i++) {
            html += i === current
                ? `<button disabled class="px-3.5 py-2 rounded-xl border border-brand-gold bg-brand-gold text-brand-900 font-bold text-xs sm:text-sm">${bnNum(i)}</button>`
                : `<button onclick="fetchPage(${i})" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 text-xs sm:text-sm">${bnNum(i)}</button>`;
        }
        if (current < total) html += `<button onclick="fetchPage(${current + 1})" class="px-3.5 py-2 rounded-xl border border-stone-200 bg-white text-stone-700 hover:bg-brand-gold hover:text-brand-900 font-bold text-xs sm:text-sm">পরবর্তী &raquo;</button>`;
        paginationContainer.innerHTML = html;
    }
</script>
</body>
</html>
