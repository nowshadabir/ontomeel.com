<?php
$path_prefix = '../';
include '../includes/db_connect.php';
require_once '../includes/category_helpers.php';

if (!function_exists('bn_num')) {
    function bn_num($num) {
        $bn_digits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        return str_replace(range(0, 9), $bn_digits, (string)$num);
    }
}

$category_tree = getCategoryTree($pdo, true);
$parentParam = isset($_GET['parent']) ? trim((string)$_GET['parent']) : '';
$activeParentNode = null;
$breadcrumb = [];

if ($parentParam !== '') {
    $resolved = resolveCategoryByParam($pdo, $parentParam);
    if ($resolved) {
        $activeParentNode = findCategoryNodeInTree($category_tree, (int)$resolved['id']);
        if ($activeParentNode) {
            $breadcrumb = getCategoryBreadcrumb($pdo, (int)$activeParentNode['id'], true);
            // If this category has no sub-categories, redirect directly to /library filtered
            if (empty($activeParentNode['children'])) {
                $targetSlug = !empty($activeParentNode['slug']) ? $activeParentNode['slug'] : $activeParentNode['id'];
                header('Location: ../library/?category=' . urlencode($targetSlug));
                exit;
            }
        }
    }
}

$displayNodes = $activeParentNode ? ($activeParentNode['children'] ?? []) : $category_tree;

if ($activeParentNode) {
    $page_title = htmlspecialchars($activeParentNode['name']) . ' - সাব-ক্যাটাগরি | অন্ত্যমিল';
    $page_description = $activeParentNode['description'] ?: ($activeParentNode['name'] . ' এর সাব-ক্যাটাগরি ও প্রোডাক্ট সমূহ।');
} else {
    $page_title = 'ক্যাটাগরি | বই ও প্রোডাক্টের সমাহার - অন্ত্যমিল';
    $page_description = 'বই, স্টেশনারি, লাইফস্টাইল ও অন্যান্য প্রোডাক্টের সমাহার। অন্ত্যমিল ক্যাটাগরি পেজে আপনার পছন্দের ক্যাটাগরি বেছে নিন।';
}
$page_keywords = 'ক্যাটাগরি, সাব-ক্যাটাগরি, বই, স্টেশনারি, লাইফস্টাইল, অন্ত্যমিল, Book Categories';

include '../includes/header.php';
?>

<!-- Minimal Compact Header -->
<section class="pt-28 sm:pt-30 pb-7 sm:pb-9 bg-brand-900 relative border-b border-stone-800/80">
    <div class="absolute inset-0 overflow-hidden pointer-events-none">
        <div class="mesh-gradient absolute inset-0 opacity-25"></div>
    </div>
    <div class="relative z-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <?php if ($activeParentNode): ?>
            <!-- Breadcrumb -->
            <nav class="flex items-center justify-center flex-wrap gap-1.5 text-[11px] text-stone-400 font-anek mb-2.5">
                <a href="index.php" class="hover:text-brand-gold transition-colors">সব ক্যাটাগরি</a>
                <?php foreach ($breadcrumb as $idx => $bc):
                    $isLast = ($idx === count($breadcrumb) - 1);
                    $bcParam = !empty($bc['slug']) ? $bc['slug'] : $bc['id'];
                ?>
                    <span>/</span>
                    <?php if ($isLast): ?>
                        <span class="text-brand-gold font-bold"><?php echo htmlspecialchars($bc['name']); ?></span>
                    <?php else: ?>
                        <a href="?parent=<?php echo urlencode($bcParam); ?>" class="hover:text-brand-gold transition-colors"><?php echo htmlspecialchars($bc['name']); ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
            <h1 class="text-2xl sm:text-3xl font-anek font-extrabold text-white mb-2">
                <?php echo htmlspecialchars($activeParentNode['name']); ?>
            </h1>
            <p class="text-stone-300 max-w-lg mx-auto text-xs font-light leading-relaxed font-anek">
                <?php echo htmlspecialchars($activeParentNode['description'] ?: 'নিচে থেকে পছন্দের সাব-ক্যাটাগরি বেছে নিন অথবা এই ক্যাটাগরির সব প্রোডাক্ট দেখুন।'); ?>
            </p>
        <?php else: ?>
            <span class="inline-flex items-center gap-1.5 text-brand-gold text-[10px] font-bold uppercase tracking-[0.25em] font-anek mb-1.5">
                আপনার পছন্দের বিষয়
            </span>
            <h1 class="text-2xl sm:text-3xl font-anek font-extrabold text-white mb-2">
                প্রোডাক্ট ক্যাটাগরি
            </h1>
            <p class="text-stone-300 max-w-lg mx-auto text-xs font-light leading-relaxed font-anek">
                যেকোনো ক্যাটাগরিতে ক্লিক করে তার সাব-ক্যাটাগরি বা সরাসরি কালেকশন দেখুন।
            </p>
        <?php endif; ?>
    </div>
</section>

<!-- Minimal Scaled-Down Category / Sub-Category Grid -->
<main class="bg-[#faf8f5] min-h-screen py-7 sm:py-10 font-anek">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Slim Toolbar -->
        <div class="bg-white rounded-xl border border-stone-200/70 px-4 py-2.5 mb-5 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 text-xs text-stone-500">
                <?php if ($activeParentNode): ?>
                    <a href="<?php echo count($breadcrumb) > 1 ? '?parent=' . urlencode($breadcrumb[count($breadcrumb)-2]['slug'] ?: $breadcrumb[count($breadcrumb)-2]['id']) : 'index.php'; ?>"
                        class="inline-flex items-center gap-1 text-brand-900 font-bold hover:text-brand-gold transition-colors">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
                        <span>ফিরে যান</span>
                    </a>
                    <span class="text-stone-300">|</span>
                <?php endif; ?>
                <span>
                    মোট <span class="font-bold text-brand-900"><?php echo bn_num(count($displayNodes)); ?></span>টি
                    <?php echo $activeParentNode ? 'সাব-ক্যাটাগরি' : 'মূল ক্যাটাগরি'; ?>
                </span>
            </div>

            <?php if ($activeParentNode):
                $activeParentSlug = !empty($activeParentNode['slug']) ? $activeParentNode['slug'] : $activeParentNode['id'];
            ?>
                <a href="../library/?category=<?php echo urlencode($activeParentSlug); ?>"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-brand-900 hover:bg-brand-gold text-white hover:text-brand-900 rounded-lg text-[11px] font-bold transition-colors">
                    <span><?php echo htmlspecialchars($activeParentNode['name']); ?>-এর সব প্রোডাক্ট (<?php echo bn_num($activeParentNode['web_count']); ?>)</span>
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" /></svg>
                </a>
            <?php else: ?>
                <a href="../library/index.php"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-brand-900 hover:bg-brand-gold text-white hover:text-brand-900 rounded-lg text-[11px] font-bold transition-colors">
                    <span>সব প্রোডাক্ট দেখুন</span>
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" /></svg>
                </a>
            <?php endif; ?>
        </div>

        <?php if (empty($displayNodes)): ?>
            <div class="text-center py-16 bg-white rounded-2xl border border-stone-200/70">
                <p class="text-stone-500 text-sm mb-3">বর্তমানে কোনো ক্যাটাগরি প্রদর্শিত হচ্ছে না।</p>
                <a href="../library/index.php" class="inline-block px-5 py-2 bg-brand-gold text-brand-900 font-bold rounded-lg text-xs">সব প্রোডাক্ট দেখুন</a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3 sm:gap-4">
                <?php
                $fallback_images = [
                    'Books' => 'https://images.unsplash.com/photo-1512820790803-83ca734da794?q=80&w=600',
                    'Stationery' => 'https://images.unsplash.com/photo-1456735190827-d1262f71b8a3?q=80&w=600',
                    'Life-style' => 'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?q=80&w=600',
                    'Nescafe' => 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?q=80&w=600',
                ];
                foreach ($displayNodes as $cat):
                    $img = !empty($cat['image'])
                        ? '../admin/assets/category-images/' . htmlspecialchars($cat['image'], ENT_QUOTES, 'UTF-8')
                        : ($fallback_images[$cat['name']] ?? 'https://images.unsplash.com/photo-1524995997946-a1c2e315a42f?q=80&w=600');
                    $catParam = !empty($cat['slug']) ? $cat['slug'] : $cat['id'];
                    $hasSub = !empty($cat['children']);
                    // If it has sub-categories -> drill down in /category/?parent=...; otherwise -> filter in /library
                    $cardUrl = $hasSub
                        ? '?parent=' . urlencode($catParam)
                        : '../library/?category=' . urlencode($catParam);
                    $subCount = count($cat['children'] ?? []);
                ?>
                <article class="group bg-white rounded-xl border border-stone-200/70 overflow-hidden hover:shadow-md hover:border-brand-gold/60 transition-all duration-300 flex flex-col">
                    <a href="<?php echo $cardUrl; ?>" class="relative h-28 sm:h-36 bg-[#f4f1ea] overflow-hidden block">
                        <img src="<?php echo $img; ?>" alt="<?php echo htmlspecialchars($cat['name']); ?>"
                            class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" loading="lazy">
                        <span class="absolute top-2 right-2 bg-white/95 text-brand-900 text-[9px] sm:text-[10px] font-bold px-2 py-0.5 rounded-full border border-stone-200/80">
                            <?php echo bn_num($cat['web_count']); ?>টি
                        </span>
                        <?php if ($hasSub): ?>
                            <span class="absolute top-2 left-2 bg-brand-900/85 text-brand-gold text-[9px] sm:text-[10px] font-bold px-2 py-0.5 rounded-full">
                                <?php echo bn_num($subCount); ?>টি সাব
                            </span>
                        <?php endif; ?>
                    </a>

                    <div class="p-3 sm:p-4 flex-1 flex flex-col">
                        <a href="<?php echo $cardUrl; ?>" class="block">
                            <h2 class="font-serif text-sm sm:text-base font-bold text-brand-900 group-hover:text-brand-gold transition-colors line-clamp-1">
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </h2>
                        </a>
                        <p class="text-[10px] sm:text-[11px] text-stone-500 mt-0.5 sm:mt-1 line-clamp-1">
                            <?php echo htmlspecialchars($cat['description'] ?: ($hasSub ? 'সাব-ক্যাটাগরিগুলো দেখুন' : 'নির্বাচিত কালেকশন দেখুন')); ?>
                        </p>

                        <div class="mt-auto pt-2.5 sm:pt-3 flex items-center justify-between border-t border-stone-100/80 gap-2">
                            <a href="<?php echo $cardUrl; ?>"
                                class="text-[11px] sm:text-xs font-bold text-brand-900 group-hover:text-brand-gold transition-colors inline-flex items-center gap-1">
                                <span><?php echo $hasSub ? 'সাব-ক্যাটাগরি' : 'কালেকশন দেখুন'; ?></span>
                                <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" /></svg>
                            </a>
                            <?php if ($hasSub): ?>
                                <a href="../library/?category=<?php echo urlencode($catParam); ?>" class="text-[10px] text-stone-400 hover:text-brand-900 font-semibold whitespace-nowrap">
                                    সব প্রোডাক্ট
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php include '../includes/footer.php'; ?>
</body>
</html>
