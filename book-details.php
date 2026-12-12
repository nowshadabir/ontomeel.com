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

include __DIR__ . '/includes/header.php';
?>

<div class="pt-32 pb-20 bg-brand-light min-h-screen font-anek">
    <div class="max-w-7xl mx-auto px-6 lg:px-8">

        <!-- Breadcrumb -->
        <nav class="flex mb-12 text-sm text-gray-400 font-medium">
            <a href="<?php echo $path_prefix; ?>index.php" class="hover:text-brand-gold transition-colors">হোম</a>
            <span class="mx-3">/</span>
            <a href="<?php echo $path_prefix; ?>library/index.php" class="hover:text-brand-gold transition-colors">লাইব্রেরি</a>
            <span class="mx-3">/</span>
            <span class="text-brand-900"><?php echo htmlspecialchars($book['title']); ?></span>
        </nav>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-20 items-start">

            <!-- Left: Book Visuals -->
            <div class="lg:col-span-5 space-y-8">
                <div class="relative group">
                    <div
                        class="rounded-3xl overflow-hidden shadow-2xl bg-white border border-gray-100 aspect-[3/4] transition-transform duration-700 hover:scale-[1.02]">
                        <img id="main-image" src="<?php echo getBookImage($book['cover_image'] ?? '', $path_prefix); ?>"
                            alt="<?php echo htmlspecialchars($book['title']); ?>" class="w-full h-full object-cover">

                        <!-- Premium Badge -->
                        <?php if (!empty($book['is_suggested'])): ?>
                            <div
                                class="absolute top-6 left-6 bg-brand-gold text-brand-900 px-4 py-1.5 rounded-full text-[10px] font-bold uppercase tracking-widest shadow-lg">
                                সাজেস্টেড
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Thumbnail Gallery (if multiple photos exist) -->
                <div class="grid grid-cols-3 gap-4">
                    <button onclick="changeImage('<?php echo getBookImage($book['cover_image'] ?? '', $path_prefix); ?>')"
                        class="aspect-square rounded-xl overflow-hidden border-2 border-brand-gold shadow-sm">
                        <img src="<?php echo getBookImage($book['cover_image'] ?? '', $path_prefix); ?>" class="w-full h-full object-cover">
                    </button>
                    <?php if (!empty($book['photo_2'])): ?>
                        <button onclick="changeImage('<?php echo $path_prefix . 'admin/assets/book-images/' . htmlspecialchars($book['photo_2']); ?>')"
                            class="aspect-square rounded-xl overflow-hidden border-2 border-transparent hover:border-brand-gold transition-all opacity-70 hover:opacity-100">
                            <img src="<?php echo $path_prefix . 'admin/assets/book-images/' . htmlspecialchars($book['photo_2']); ?>"
                                class="w-full h-full object-cover">
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($book['photo_3'])): ?>
                        <button onclick="changeImage('<?php echo $path_prefix . 'admin/assets/book-images/' . htmlspecialchars($book['photo_3']); ?>')"
                            class="aspect-square rounded-xl overflow-hidden border-2 border-transparent hover:border-brand-gold transition-all opacity-70 hover:opacity-100">
                            <img src="<?php echo $path_prefix . 'admin/assets/book-images/' . htmlspecialchars($book['photo_3']); ?>"
                                class="w-full h-full object-cover">
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right: Book Details & Actions -->
            <div class="lg:col-span-7">
                <div class="space-y-8">
                    <div>
                        <span
                            class="text-brand-gold font-bold uppercase tracking-[0.2em] text-xs"><?php echo $book['category_name']; ?></span>
                        <h1 class="text-4xl md:text-5xl font-serif text-brand-900 mt-2 font-bold">
                            <?php echo $book['title']; ?></h1>
                        <?php if ($book['subtitle']): ?>
                            <p class="text-xl text-gray-500 mt-2 italic"><?php echo $book['subtitle']; ?></p>
                        <?php endif; ?>

                        <div class="flex items-center gap-6 mt-6 pb-6 border-b border-gray-200">
                            <div class="flex items-center gap-3">
                                <span
                                    class="w-10 h-10 rounded-full bg-brand-light flex items-center justify-center text-brand-900 font-bold">
                                    <svg class="w-5 h-5 text-brand-gold" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                    </svg>
                                </span>
                                <div>
                                    <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest">লেখক</p>
                                    <p class="text-brand-900 font-bold"><?php echo $book['author']; ?></p>
                                </div>
                            </div>
                            <?php if ($book['is_borrowable']): ?>
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-green-500"></span>
                                    <span class="text-xs font-bold text-gray-500 uppercase tracking-widest">লাইব্রেরিতে
                                        রয়েছে</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Price -->
                    <?php 
                        $has_discount = ($book['discount_price'] > 0 && $book['discount_price'] < $book['sell_price']);
                        $effective_price = $has_discount ? $book['discount_price'] : $book['sell_price'];
                        $in_store = (int)($book['stock_qty'] ?? 0) > 0;
                    ?>
                    <div class="flex items-end gap-10">
                        <div>
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">বিক্রয় মূল্য</p>
                            <div class="flex items-baseline gap-2">
                                <span class="text-4xl font-bold text-brand-900">৳<?php echo (int)$effective_price; ?></span>
                                <?php if ($has_discount): ?>
                                    <span class="text-lg text-gray-400 line-through font-anek">৳<?php echo (int)$book['sell_price']; ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Availability: online always available, in-store depends on real stock -->
                    <div class="flex flex-wrap items-center gap-2 mt-4">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold border <?php echo $in_store ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-600 border-rose-200'; ?>"
                            title="দোকানে <?php echo $in_store ? 'আছে' : 'নেই'; ?>">
                            <span class="w-1.5 h-1.5 rounded-full <?php echo $in_store ? 'bg-emerald-500' : 'bg-rose-500'; ?>"></span>
                            In-store <?php echo $in_store ? '✓' : '✗'; ?>
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                            title="অনলাইনে সবসময় অর্ডার করা যাবে">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                            Online ✓
                        </span>
                    </div>

                    <!-- Description -->
                    <div class="prose prose-brand max-w-none">
                        <h4 class="text-brand-900 font-bold mb-3">বইয়ের সারসংক্ষেপ</h4>
                        <p class="text-gray-600 leading-relaxed font-light">
                            <?php echo $book['description'] ?: 'এই বইটির কোনো বিবরণ এখনো যোগ করা হয়নি।'; ?>
                        </p>
                    </div>

                    <!-- Specifications Grid -->
                    <div
                        class="grid grid-cols-2 md:grid-cols-3 gap-6 p-8 bg-white rounded-3xl border border-gray-100 shadow-sm">
                        <div>
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">ভাষা</p>
                            <p class="text-brand-900 font-bold"><?php echo $book['language']; ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">ফরম্যাট</p>
                            <p class="text-brand-900 font-bold"><?php echo $book['format']; ?></p>
                        </div>
                        <div>
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">অবস্থা</p>
                            <p class="text-brand-900 font-bold"><?php echo $book['book_condition']; ?></p>
                        </div>
                        <?php if ($book['publisher']): ?>
                            <div>
                                <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">প্রকাশনী</p>
                                <p class="text-brand-900 font-bold"><?php echo $book['publisher']; ?></p>
                            </div>
                        <?php endif; ?>
                        <?php if ($book['publish_year']): ?>
                            <div>
                                <p class="text-[10px] text-gray-400 uppercase font-bold tracking-widest mb-1">প্রকাশকাল</p>
                                <p class="text-brand-900 font-bold"><?php echo $book['publish_year']; ?></p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex flex-col sm:flex-row gap-4 pt-6">
                        <button
                            onclick="addToCart(<?php echo htmlspecialchars(json_encode([
                                'id' => $book['id'], 
                                'item_type' => $is_inventory_item ? 'Inventory' : 'Book',
                                'title' => $book['title'],
                                'price' => (float)$effective_price,
                                'img' => !empty($book['cover_image']) ? getBookImage($book['cover_image'], $path_prefix) : ($is_inventory_item ? 'https://images.unsplash.com/photo-1586075010923-2dd4570fb338?q=80&w=400' : getBookImage('', $path_prefix)),
                                'author' => $book['author']
                            ]), ENT_QUOTES, 'UTF-8'); ?>)"
                            class="flex-1 px-10 py-5 bg-brand-gold text-brand-900 font-bold text-lg rounded-xl shadow-xl shadow-brand-gold/20 hover:bg-brand-900 hover:text-white transition-all duration-500 transform hover:-translate-y-1">
                            কার্টে যোগ করুন
                        </button>

                        <?php if ($book['is_borrowable']): ?>
                            <button
                                onclick="borrowBook(<?php echo htmlspecialchars(json_encode([
                                    'id' => $book['id'], 
                                    'title' => $book['title'],
                                    'price' => 0,
                                    'img' => getBookImage($book['cover_image'] ?? '', $path_prefix),
                                    'author' => $book['author']
                                ]), ENT_QUOTES, 'UTF-8'); ?>)"
                                class="flex-1 px-10 py-5 bg-white border-2 border-brand-900 text-brand-900 font-bold text-lg rounded-xl hover:bg-brand-900 hover:text-white transition-all duration-500 transform hover:-translate-y-1 flex items-center justify-center gap-3">
                                <span class="borrow-icon-main">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                        </path>
                                    </svg>
                                </span>
                                ধার নিন
                            </button>
                        <?php endif; ?>
                    </div>

                    <!-- Additional Help -->
                    <p class="text-center text-xs text-gray-400 mt-6">
                        যোগাযোগ: <span class="text-brand-gold font-bold">০১৩৩০৯৭৫৭৮৭ (হোয়াটসঅ‍্যাপ)</span>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function changeImage(src) {
        const mainImg = document.getElementById('main-image');
        mainImg.style.opacity = '0';
        setTimeout(() => {
            mainImg.src = src;
            mainImg.style.opacity = '1';
        }, 200);
    }

    document.addEventListener('DOMContentLoaded', () => {
        // Handle subscription check for detail page lock icon
        const isSubscribed = localStorage.getItem('is_subscribed') === 'true';
        if (isSubscribed) {
            const icon = document.querySelector('.borrow-icon-main');
            if (icon) icon.classList.add('hidden');
        }
    });
</script>

<?php include 'includes/footer.php'; ?>