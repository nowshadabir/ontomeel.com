<?php
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/helpers.php';

// Detect whether accessed via /books/slug rewrite or directly
$is_slug_route = (strpos($_SERVER['REQUEST_URI'] ?? '', '/books/') !== false);
$path_prefix = $is_slug_route ? '../' : '';

// Get book slug, type, or ID from URL
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';
$book_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$item_type_param = isset($_GET['type']) ? trim($_GET['type']) : 'book';

$book = null;
$is_inventory_item = ($item_type_param === 'inventory');

if ($is_inventory_item && $book_id > 0) {
    $stmt = $pdo->prepare("SELECT i.id, i.item_name AS title, i.slug, i.description, i.sell_price, 0 AS discount_price, i.quantity AS stock_qty, i.cover_image, i.barcode AS isbn, i.item_type AS category_id, c.name AS category_name, '' AS author, '' AS subtitle, '' AS publisher, '' AS publish_year, 'Standard' AS format, 'New' AS book_condition, 'Standard' AS language, 0 AS is_borrowable, 0 AS is_suggested, '' AS photo_2, '' AS photo_3
                           FROM inventory_items i
                           LEFT JOIN categories c ON i.item_type = c.id
                           WHERE i.id = ? AND i.is_active = 1 LIMIT 1");
    $stmt->execute([$book_id]);
    $book = $stmt->fetch();
} elseif (!empty($slug)) {
    // 1. Fetch by slug
    $stmt = $pdo->prepare("SELECT b.*, c.name as category_name 
                          FROM books b 
                          LEFT JOIN categories c ON b.category_id = c.id 
                          WHERE b.slug = ? AND b.is_active = 1 LIMIT 1");
    $stmt->execute([$slug]);
    $book = $stmt->fetch();

    // Fallback: match by title_en formatted as slug
    if (!$book) {
        $stmt = $pdo->prepare("SELECT b.*, c.name as category_name 
                              FROM books b 
                              LEFT JOIN categories c ON b.category_id = c.id 
                              WHERE (LOWER(REPLACE(b.title_en, ' ', '-')) = ? OR b.title_en = ?) AND b.is_active = 1 LIMIT 1");
        $stmt->execute([strtolower($slug), $slug]);
        $book = $stmt->fetch();
    }
} elseif ($book_id > 0) {
    // 2. Fetch by ID
    $stmt = $pdo->prepare("SELECT b.*, c.name as category_name 
                          FROM books b 
                          LEFT JOIN categories c ON b.category_id = c.id 
                          WHERE b.id = ? AND b.is_active = 1 LIMIT 1");
    $stmt->execute([$book_id]);
    $book = $stmt->fetch();
}

if (!$book) {
    header("Location: " . ($is_slug_route ? '../library/index.php' : 'library/index.php'));
    exit;
}

// SEO Meta Tags
$canonical_slug = !empty($book['slug']) ? $book['slug'] : $book['id'];
$page_title = $book['title'] . (!empty($book['author']) ? ' | ' . $book['author'] : '') . ' - অন্ত্যমিল';
$page_description = $book['title'] . (!empty($book['author']) ? ' বাই ' . $book['author'] : '') . ' - ' . mb_substr(strip_tags($book['description'] ?? ''), 0, 160) . '...';
$page_keywords = $book['title'] . ', ' . ($book['title_en'] ?? '') . ', ' . $book['author'] . ', ' . ($book['category_name'] ?? 'বই') . ', অন্ত্যমিল, VIVAGO TECHNOLOGIES, অনলাইন বুকস্টোর';
// $og_image = getBookImage($book['cover_image'] ?? '', $path_prefix); // Dynamic preview image disabled for now


// Pricing
$has_discount = ($book['discount_price'] > 0 && $book['discount_price'] < $book['sell_price']);
$effective_price = $has_discount ? $book['discount_price'] : $book['sell_price'];
$discount_pct = $has_discount ? round((($book['sell_price'] - $book['discount_price']) / $book['sell_price']) * 100) : 0;
$can_borrow = !$is_inventory_item && !empty($book['is_borrowable']);

// Gallery images
$cover_src = getBookImage($book['cover_image'] ?? '', $path_prefix);
$gallery = [$cover_src];
foreach (['photo_2', 'photo_3'] as $ph) {
    if (!empty($book[$ph])) $gallery[] = $path_prefix . 'admin/assets/book-images/' . htmlspecialchars($book[$ph]);
}

// Specifications (only filled values)
$specs = array_filter([
    'লেখক' => $book['author'] ?? '',
    'প্রকাশনী' => $book['publisher'] ?? '',
    'প্রকাশকাল' => $book['publish_year'] ?? '',
    'ভাষা' => $book['language'] ?? '',
    'ফরম্যাট' => $book['format'] ?? '',
    'অবস্থা' => $book['book_condition'] ?? '',
    'ক্যাটাগরি' => $book['category_name'] ?? '',
    'ISBN' => $book['isbn'] ?? '',
], fn($v) => trim((string)$v) !== '');

// Related books from the same category
$related_books = [];
if (!$is_inventory_item && !empty($book['category_id'])) {
    $rel = $pdo->prepare("SELECT b.*, c.name AS category_name FROM books b
                          LEFT JOIN categories c ON b.category_id = c.id
                          WHERE b.is_active = 1 AND b.category_id = ? AND b.id <> ?
                          ORDER BY b.is_suggested DESC, b.created_at DESC LIMIT 6");
    $rel->execute([$book['category_id'], $book['id']]);
    $related_books = $rel->fetchAll();
}

$cart_payload = htmlspecialchars(json_encode([
    'id' => $book['id'],
    'item_type' => $is_inventory_item ? 'Inventory' : 'Book',
    'title' => $book['title'],
    'price' => (float)$effective_price,
    'img' => !empty($book['cover_image']) ? getBookImage($book['cover_image'], $path_prefix) : ($is_inventory_item ? 'https://images.unsplash.com/photo-1586075010923-2dd4570fb338?q=80&w=400' : getBookImage('', $path_prefix)),
    'author' => $book['author']
]), ENT_QUOTES, 'UTF-8');
$borrow_payload = htmlspecialchars(json_encode([
    'id' => $book['id'],
    'title' => $book['title'],
    'price' => 0,
    'img' => $cover_src,
    'author' => $book['author']
]), ENT_QUOTES, 'UTF-8');

include __DIR__ . '/includes/header.php';
?>

<main class="pt-24 sm:pt-28 pb-16 bg-white min-h-screen font-anek text-brand-900">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Breadcrumb -->
        <nav class="text-xs text-stone-400 mb-6 flex flex-wrap items-center gap-x-2">
            <a href="<?php echo $path_prefix; ?>index.php" class="hover:text-brand-900">হোম</a><span>/</span>
            <a href="<?php echo $path_prefix; ?>library/index.php" class="hover:text-brand-900">লাইব্রেরি</a>
            <?php if (!empty($book['category_name'])): ?><span>/</span><span><?php echo htmlspecialchars($book['category_name']); ?></span><?php endif; ?>
        </nav>

        <!-- Product -->
        <div class="grid grid-cols-1 md:grid-cols-[260px_1fr] lg:grid-cols-[300px_1fr] gap-8 lg:gap-12">

            <!-- Cover -->
            <div>
                <div class="border border-stone-200 p-3 max-w-[260px] md:max-w-none mx-auto">
                    <img id="main-image" src="<?php echo $cover_src; ?>" alt="<?php echo htmlspecialchars($book['title']); ?>"
                        class="w-full aspect-[3/4] object-cover transition-opacity duration-150">
                </div>
                <?php if (count($gallery) > 1): ?>
                    <div class="flex justify-center md:justify-start gap-2 mt-3">
                        <?php foreach ($gallery as $gi => $gsrc): ?>
                            <button type="button" onclick="changeImage(this, '<?php echo $gsrc; ?>')"
                                class="thumb w-12 h-16 border <?php echo $gi === 0 ? 'border-brand-900' : 'border-stone-200'; ?> p-0.5">
                                <img src="<?php echo $gsrc; ?>" class="w-full h-full object-cover" alt="">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Info -->
            <div class="min-w-0">
                <h1 class="text-2xl sm:text-[1.75rem] font-bold leading-snug"><?php echo htmlspecialchars($book['title']); ?></h1>
                <?php if (!empty($book['subtitle'])): ?>
                    <p class="text-stone-500 mt-1"><?php echo htmlspecialchars($book['subtitle']); ?></p>
                <?php endif; ?>

                <p class="text-sm text-stone-500 mt-2 space-x-1">
                    <?php if (!empty($book['author'])): ?>
                        <span>লেখক:</span><span class="text-brand-900"><?php echo htmlspecialchars($book['author']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($book['publisher'])): ?>
                        <span class="text-stone-300 px-1">|</span><span>প্রকাশনী:</span><span class="text-brand-900"><?php echo htmlspecialchars($book['publisher']); ?></span>
                    <?php endif; ?>
                </p>

                <hr class="my-5 border-stone-200">

                <!-- Price -->
                <div class="flex items-baseline flex-wrap gap-x-3 gap-y-1">
                    <span class="text-3xl font-bold">৳<?php echo (int)$effective_price; ?></span>
                    <?php if ($has_discount): ?>
                        <span class="text-stone-400 line-through">৳<?php echo (int)$book['sell_price']; ?></span>
                        <span class="text-sm text-emerald-700"><?php echo $discount_pct; ?>% ছাড়</span>
                    <?php endif; ?>
                </div>
                <!-- Availability: online always available; in-store depends on stock -->
                <?php
                $store_qty = (int)($book['stock_qty'] ?? 0);
                $in_store = $store_qty > 0;
                $copies_word = $is_inventory_item ? '' : ($store_qty === 1 ? ' copy' : ' copies');
                ?>
                <dl class="flex flex-wrap items-center gap-x-6 gap-y-1 mt-3 text-sm">
                    <div class="flex items-center gap-1.5">
                        <dt class="text-stone-500">Online:</dt>
                        <dd class="font-semibold text-emerald-700">Available</dd>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <dt class="text-stone-500">In-store:</dt>
                        <dd class="font-semibold <?php echo $in_store ? 'text-emerald-700' : 'text-rose-600'; ?>"><?php echo $in_store ? 'Available (' . $store_qty . $copies_word . ' left)' : 'Not Available'; ?></dd>
                    </div>
                </dl>
                <!-- Actions -->
                <div class="flex flex-wrap gap-3 mt-5">
                    <button type="button" onclick="addToCart(<?php echo $cart_payload; ?>)"
                        class="px-8 py-3 bg-brand-900 text-white text-sm font-semibold rounded hover:bg-brand-700 transition-colors">
                        কার্টে যোগ করুন
                    </button>
                    <?php if ($can_borrow): ?>
                        <button type="button" onclick="borrowBook(<?php echo $borrow_payload; ?>)"
                            class="px-8 py-3 border border-brand-900 text-brand-900 text-sm font-semibold rounded hover:bg-stone-50 transition-colors inline-flex items-center gap-2">
                            <span class="borrow-icon-main">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            </span>
                            ধার নিন
                        </button>
                    <?php endif; ?>
                </div>

                <p class="text-xs text-stone-500 mt-5">
                    অর্ডার বা বই নিয়ে প্রশ্ন: <a href="https://wa.me/8801330975787" target="_blank" rel="noopener" class="text-brand-900 underline underline-offset-2">০১৩৩০৯৭৫৭৮৭</a> (হোয়াটসঅ্যাপ)
                </p>

                <!-- Tabs -->
                <div class="mt-10">
                    <div class="flex gap-6 border-b border-stone-200 text-sm">
                        <button type="button" data-tab="summary" class="tab-btn -mb-px pb-2.5 border-b-2 border-brand-900 font-semibold">সারসংক্ষেপ</button>
                        <?php if ($specs): ?>
                            <button type="button" data-tab="specs" class="tab-btn -mb-px pb-2.5 border-b-2 border-transparent text-stone-500 hover:text-brand-900">বিস্তারিত তথ্য</button>
                        <?php endif; ?>
                    </div>

                    <div data-panel="summary" class="tab-panel pt-5 text-[15px] text-stone-700 leading-7 max-w-3xl">
                        <?php echo $book['description'] ?: 'এই বইটির কোনো বিবরণ এখনো যোগ করা হয়নি।'; ?>
                    </div>

                    <?php if ($specs): ?>
                        <div data-panel="specs" class="tab-panel hidden pt-5 max-w-xl">
                            <table class="w-full text-sm">
                                <tbody class="divide-y divide-stone-100">
                                    <?php foreach ($specs as $label => $value): ?>
                                        <tr>
                                            <th class="py-2.5 pr-4 text-left font-normal text-stone-500 w-1/3"><?php echo $label; ?></th>
                                            <td class="py-2.5"><?php echo htmlspecialchars($value); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Related books -->
        <?php if ($related_books): ?>
            <section class="mt-16 pt-8 border-t border-stone-200">
                <div class="flex items-baseline justify-between mb-5">
                    <h2 class="text-lg font-bold">একই ক্যাটাগরির আরও বই</h2>
                    <a href="<?php echo $path_prefix; ?>library/index.php" class="text-sm text-stone-500 hover:text-brand-900">সব দেখুন</a>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-x-4 gap-y-6">
                    <?php foreach ($related_books as $rb):
                        $rb_url = $path_prefix . (!empty($rb['slug']) ? 'books/' . urlencode($rb['slug']) : 'book-details.php?id=' . (int)$rb['id']);
                        $rb_disc = ($rb['discount_price'] > 0 && $rb['discount_price'] < $rb['sell_price']);
                        $rb_price = $rb_disc ? $rb['discount_price'] : $rb['sell_price'];
                    ?>
                        <a href="<?php echo $rb_url; ?>" class="group block">
                            <div class="aspect-[3/4] border border-stone-200 p-2 bg-white">
                                <img src="<?php echo getBookImage($rb['cover_image'] ?? '', $path_prefix); ?>" alt="<?php echo htmlspecialchars($rb['title']); ?>" loading="lazy" class="w-full h-full object-cover">
                            </div>
                            <h3 class="mt-2 text-sm font-semibold line-clamp-1 group-hover:underline underline-offset-2"><?php echo htmlspecialchars($rb['title']); ?></h3>
                            <p class="text-xs text-stone-500 line-clamp-1"><?php echo htmlspecialchars($rb['author'] ?? ''); ?></p>
                            <p class="text-sm font-bold mt-1">৳<?php echo (int)$rb_price; ?>
                                <?php if ($rb_disc): ?><span class="ml-1 text-xs font-normal text-stone-400 line-through">৳<?php echo (int)$rb['sell_price']; ?></span><?php endif; ?>
                            </p>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

<script>
    function changeImage(btn, src) {
        const mainImg = document.getElementById('main-image');
        mainImg.style.opacity = '0';
        setTimeout(() => { mainImg.src = src; mainImg.style.opacity = '1'; }, 120);
        document.querySelectorAll('.thumb').forEach(t => t.classList.replace('border-brand-900', 'border-stone-200'));
        btn.classList.replace('border-stone-200', 'border-brand-900');
    }

    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.tab-btn').forEach(b => {
                const active = b === btn;
                b.classList.toggle('border-brand-900', active);
                b.classList.toggle('font-semibold', active);
                b.classList.toggle('border-transparent', !active);
                b.classList.toggle('text-stone-500', !active);
            });
            document.querySelectorAll('.tab-panel').forEach(p => p.classList.toggle('hidden', p.dataset.panel !== btn.dataset.tab));
        });
    });

    document.addEventListener('DOMContentLoaded', () => {
        // Handle subscription check for detail page lock icon
        if (localStorage.getItem('is_subscribed') === 'true') {
            document.querySelectorAll('.borrow-icon-main').forEach(icon => icon.classList.add('hidden'));
        }
    });
</script>
