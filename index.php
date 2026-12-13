<?php
$page_title = 'অন্ত্যমিল | বই ও লাইব্রেরি - প্রিমিয়াম বুকস্টোর';
$page_description = 'অন্ত্যমিল - একটি প্রিমিয়াম বুকস্টোর। এখানে আপনি বই কিনতে এবং ধার নিতে পারেন। সাহিত্য ও জ্ঞানের এক অনন্য ভান্ডার।';
$page_keywords = 'বুকস্টোর, লাইব্রেরি, বই ধার, সাহিত্য, অন্ত্যমিল, Ontomeel, Bookshop, Library, VIVAGO TECHNOLOGIES, অনলাইন লাইব্রেরি, গল্পের বই';
$path_prefix = '';
include 'includes/db_connect.php';
require_once 'includes/helpers.php';
include 'includes/header.php';

// Fetch Suggested Books (Filtered by is_suggested column)
$stmt = $pdo->query("SELECT b.*, c.name as category_name
FROM books b
LEFT JOIN categories c ON b.category_id = c.id
WHERE b.is_active = 1 AND b.is_suggested = 1
ORDER BY b.created_at DESC LIMIT 15");
$suggested_books = $stmt->fetchAll();

// We no longer fetch all books here for optimization. 
// Search will be redirected to the library page.
$all_books_db = []; 
?>

<!-- Hero Section (Compact & Refined) -->
<header class="relative overflow-hidden bg-brand-900 pt-28 pb-14 sm:pt-32 sm:pb-18 md:pt-36 md:pb-20 flex items-center justify-center">
    <!-- Background Image with Overlay -->
    <div class="absolute inset-0 z-0">
        <img src="assets/img/image-og.jpeg" class="w-full h-full object-cover opacity-30" alt="Background">
        <div class="absolute inset-0 bg-gradient-to-b from-brand-900/90 via-brand-900/60 to-brand-900"></div>
        <div class="absolute inset-0 mesh-gradient opacity-20"></div>
    </div>

    <div class="relative z-10 max-w-4xl mx-auto px-4 sm:px-6 text-center">
        <!-- Badge -->
        <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-brand-gold/15 border border-brand-gold/30 text-brand-gold text-xs font-anek font-semibold mb-4 shadow-sm animate-slide-up">
            <span class="w-1.5 h-1.5 rounded-full bg-brand-gold animate-pulse"></span>
            <span>বুকস্টোর ও লাইব্রেরি</span>
        </div>

        <h1 class="text-3xl sm:text-5xl md:text-6xl font-anek font-extrabold text-white mb-4 leading-tight tracking-tight animate-slide-up"
            style="animation-delay: 0.15s;">
            পড়ুন, ধার নিন, <span class="text-transparent bg-clip-text bg-gradient-to-r from-brand-gold via-amber-200 to-brand-gold">সংগ্রহ করুন।</span>
        </h1>

        <p class="text-gray-300 text-xs sm:text-sm md:text-base font-light mb-7 max-w-xl mx-auto leading-relaxed animate-slide-up"
            style="animation-delay: 0.25s;">
            অন্ত্যমিল—একটি কিউরেটেড বুকস্টোর ও কমিউনিটি লাইব্রেরি। আমাদের সমৃদ্ধ সংগ্রহশালা থেকে পছন্দের বই কিনুন অথবা ধার নিন।
        </p>

        <div class="flex flex-wrap items-center justify-center gap-3 animate-slide-up"
            style="animation-delay: 0.35s;">
            <a href="#discover"
                class="px-6 sm:px-7 py-3 bg-brand-gold text-brand-900 font-anek font-bold text-sm sm:text-base rounded-xl hover:bg-white hover:shadow-lg transition-all duration-200 shadow-md shadow-brand-gold/20 flex items-center gap-2">
                <span>কালেকশন দেখুন</span>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </a>
            <a href="membership/"
                class="px-6 sm:px-7 py-3 bg-white/10 hover:bg-white/15 border border-white/20 text-white font-anek font-semibold text-sm sm:text-base rounded-xl transition-all duration-200 backdrop-blur-md">
                মেম্বারশিপ প্ল্যান
            </a>
        </div>
    </div>
</header>

<!-- Curated Collection Section (Suggested Books & Search Results) -->
<section id="discover"
    class="py-12 sm:py-16 px-4 sm:px-6 lg:px-8 max-w-[1440px] mx-auto bg-white rounded-3xl shadow-sm my-8 sm:my-10 border border-gray-100">
    <div class="flex flex-col md:flex-row justify-between items-end mb-8 sm:mb-10">
        <div class="max-w-xl">
            <span id="section-subtitle" class="text-brand-gold font-medium tracking-wider text-xs sm:text-sm font-anek uppercase">আমাদের কালেকশন</span>
            <h2 id="section-title" class="text-3xl sm:text-4xl md:text-5xl font-serif text-brand-900 mt-1 mb-2">সাজেস্টেড বই</h2>
            <p id="section-desc" class="text-gray-500 font-light text-xs sm:text-sm leading-relaxed">আপনার জন্য আমাদের বাছাইকৃত কিছু চমৎকার বই, যা আপনি কিনতে বা লাইব্রেরি থেকে ধার নিতে পারেন।</p>
        </div>
        <button onclick="clearFilters()" id="clearFilterBtn"
            class="hidden mt-4 md:mt-0 px-5 py-2 border border-brand-900 text-brand-900 rounded-full hover:bg-brand-900 hover:text-white transition-colors text-xs font-semibold">
            সব বই দেখুন
        </button>
    </div>

    <!-- Empty State for Search -->
    <div id="no-results" class="hidden text-center py-16">
        <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
        </svg>
        <h3 class="text-xl font-serif text-brand-900">কোনো বই পাওয়া যায়নি</h3>
        <p class="text-gray-500 mt-1 text-xs sm:text-sm">অনুগ্রহ করে অন্য কোনো নাম দিয়ে খুঁজুন অথবা ক্যাটাগরি পরিবর্তন করুন।</p>
    </div>

    <!-- Books Grid -->
    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3.5 sm:gap-4 md:gap-5" id="book-grid">
        <?php foreach ($suggested_books as $index => $book): 
            $book_url = !empty($book['slug']) ? 'books/' . urlencode($book['slug']) : 'book-details.php?id=' . $book['id'];
            $has_discount = ($book['discount_price'] > 0 && $book['discount_price'] < $book['sell_price']);
            $effective_price = $has_discount ? $book['discount_price'] : $book['sell_price'];
            $discount_pct = $has_discount ? round((($book['sell_price'] - $book['discount_price']) / $book['sell_price']) * 100) : 0;
        ?>
            <div class="book-card reveal active group" style="transition-delay: <?php echo ($index % 5) * 40; ?>ms">
                <div class="h-full flex flex-col bg-white rounded-2xl border border-gray-100 p-2.5 sm:p-3 transition-all duration-300 group-hover:-translate-y-1 group-hover:border-[#eadfcb] group-hover:shadow-[0_20px_40px_-20px_rgba(60,40,10,0.35)]">
                    <a href="<?php echo $book_url; ?>" class="relative block aspect-[2/3] rounded-xl overflow-hidden bg-[#f4efe6] shadow-[0_6px_14px_-8px_rgba(0,0,0,0.3)]">
                        <img src="<?php echo getBookImage($book['cover_image']); ?>" 
                             alt="<?php echo htmlspecialchars($book['title']); ?>"
                             class="w-full h-full object-cover transform group-hover:scale-105 transition-transform duration-500"
                             loading="lazy">
                        <?php if ($has_discount): ?>
                            <span class="absolute top-2 left-2 bg-brand-900 text-brand-gold text-[10px] font-bold font-anek px-2 py-0.5 rounded-full shadow">-<?php echo $discount_pct; ?>%</span>
                        <?php endif; ?>
                        <?php if ($book['is_borrowable']): ?>
                            <span class="absolute top-2 right-2 w-6 h-6 rounded-full bg-white/95 flex items-center justify-center shadow" title="লাইব্রেরিতে রয়েছে">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            </span>
                        <?php endif; ?>
                        <div class="absolute inset-x-0 bottom-0 p-2.5 bg-gradient-to-t from-black/70 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex justify-center">
                            <span class="text-[11px] font-bold font-anek bg-white text-brand-900 px-3 py-1 rounded-full shadow">বিস্তারিত দেখুন</span>
                        </div>
                    </a>
                    <div class="pt-3 px-1 flex flex-col flex-1 font-anek">
                        <p class="text-[#a87c45] text-[10px] sm:text-[11px] font-semibold tracking-wide truncate"><?php echo htmlspecialchars($book['category_name'] ?? 'বই'); ?></p>
                        <h3 class="text-brand-900 font-serif font-bold text-sm sm:text-[15px] leading-snug mt-0.5 line-clamp-1 group-hover:text-[#a87c45] transition-colors">
                            <a href="<?php echo $book_url; ?>"><?php echo htmlspecialchars($book['title']); ?></a>
                        </h3>
                        <p class="text-gray-500 text-xs truncate mt-0.5"><?php echo htmlspecialchars($book['author']); ?></p>
                        <div class="mt-auto pt-2.5 flex items-center justify-between gap-2 border-t border-dashed border-gray-200 mt-3">
                            <div class="flex items-baseline gap-1.5">
                                <span class="text-brand-900 font-bold text-sm sm:text-base">৳<?php echo (int)$effective_price; ?></span>
                                <?php if ($has_discount): ?>
                                    <span class="text-gray-400 text-[11px] line-through">৳<?php echo (int)$book['sell_price']; ?></span>
                                <?php endif; ?>
                            </div>
                            <a href="<?php echo $book_url; ?>" class="w-7 h-7 shrink-0 rounded-full bg-brand-light border border-gray-200 text-brand-900 flex items-center justify-center group-hover:bg-brand-900 group-hover:text-white group-hover:border-brand-900 transition-colors" aria-label="বিস্তারিত">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        
        <?php if (empty($suggested_books)): ?>
            <div class="col-span-full py-16 text-center">
                <p class="text-gray-400 font-anek text-sm">বর্তমানে কোনো সাজেস্টেড বই পাওয়া যায়নি।</p>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- The Library Experience (Split Section) -->
<section id="library" class="py-12 sm:py-16 bg-[#f7f2ea] relative overflow-hidden border-y border-[#ece3d3]">
    <div class="absolute -top-24 -right-24 w-72 h-72 bg-brand-gold/15 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-24 -left-24 w-72 h-72 bg-amber-100/70 rounded-full blur-3xl pointer-events-none"></div>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">

            <!-- Image -->
            <div class="lg:col-span-5 reveal">
                <div class="relative rounded-2xl overflow-hidden aspect-[16/10] lg:aspect-[4/5] lg:max-h-[440px] w-full shadow-[0_20px_50px_-20px_rgba(60,40,10,0.45)] border-4 border-white bg-stone-100">
                    <img src="https://images.unsplash.com/photo-1568667256549-094345857637?q=80&w=900&auto=format&fit=crop"
                        alt="অন্ত্যমিল আধুনিক লাইব্রেরি" loading="lazy"
                        class="object-cover w-full h-full">
                    <div class="absolute bottom-3 left-3 right-3 p-3 rounded-xl bg-white/90 backdrop-blur-md flex items-center justify-between gap-3 shadow-sm">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-lg bg-brand-gold/20 flex items-center justify-center text-[#a87c45] shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            </div>
                            <div>
                                <p class="font-anek font-bold text-brand-900 text-sm">‘বইয়ের আনন্দ’ লাইব্রেরি</p>
                                <p class="font-anek text-xs text-stone-500">হাজারো বই পড়ার অফুরন্ত সুযোগ</p>
                            </div>
                        </div>
                        <span class="text-[11px] font-anek font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">একটিভ</span>
                    </div>
                </div>
            </div>

            <!-- Content -->
            <div class="lg:col-span-7 reveal">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white border border-brand-gold/30 text-[#a87c45] text-xs font-anek font-semibold mb-3 shadow-sm">
                    <span class="w-1.5 h-1.5 rounded-full bg-brand-gold"></span>
                    শুধু বই কেনা নয়, এক নতুন অভিজ্ঞতা
                </div>

                <h2 class="text-2xl sm:text-3xl lg:text-4xl font-serif font-bold leading-snug text-brand-900 mb-3">
                    আধুনিক লাইব্রেরির <span class="italic text-[#a87c45]">অনন্য সান্নিধ্য</span>
                </h2>

                <p class="text-stone-600 font-anek text-sm sm:text-base mb-6 leading-relaxed max-w-2xl">
                    অন্ত্যমিল আপনাকে দেয় বই কেনা এবং পড়ার সম্পূর্ণ স্বাধীনতা। নতুন বই সংগ্রহ করতে চান কিংবা নিয়মিত পছন্দের বই ধার নিয়ে পড়তে চান—আমাদের সমৃদ্ধ লাইব্রেরি ও সহজ মেম্বারশিপ সার্ভিস আপনার পড়াশোনাকে করবে আরও সাবলীল।
                </p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-7">
                    <div class="p-3.5 rounded-xl bg-white border border-[#ece3d3] hover:border-brand-gold/60 hover:shadow-sm transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-brand-gold/15 flex items-center justify-center text-[#a87c45] shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        </div>
                        <div>
                            <h4 class="font-anek font-bold text-brand-900 text-sm mb-0.5">সহজ বই ধার সুবিধা</h4>
                            <p class="font-anek text-xs text-stone-500 leading-relaxed">অনলাইনে পছন্দের বই সিলেক্ট করে যেকোনো সময় ধার নেওয়ার সহজ ব্যবস্থা।</p>
                        </div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white border border-[#ece3d3] hover:border-brand-gold/60 hover:shadow-sm transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-brand-gold/15 flex items-center justify-center text-[#a87c45] shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        </div>
                        <div>
                            <h4 class="font-anek font-bold text-brand-900 text-sm mb-0.5">দ্রুত ডেলিভারি সার্ভিস</h4>
                            <p class="font-anek text-xs text-stone-500 leading-relaxed">আপনার পছন্দের বই সরাসরি আপনার দোরগোড়ায় পৌঁছে দেওয়ার নির্ভরযোগ্য ব্যবস্থা।</p>
                        </div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white border border-[#ece3d3] hover:border-brand-gold/60 hover:shadow-sm transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-brand-gold/15 flex items-center justify-center text-[#a87c45] shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        </div>
                        <div>
                            <h4 class="font-anek font-bold text-brand-900 text-sm mb-0.5">বই ক্রয়ে বিশেষ ছাড়</h4>
                            <p class="font-anek text-xs text-stone-500 leading-relaxed">আমাদের মেম্বারদের জন্য বই কেনায় রয়েছে সর্বোচ্চ ১০% পর্যন্ত নিশ্চিত ছাড়।</p>
                        </div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white border border-[#ece3d3] hover:border-brand-gold/60 hover:shadow-sm transition-all flex items-start gap-3">
                        <div class="w-8 h-8 rounded-lg bg-brand-gold/15 flex items-center justify-center text-[#a87c45] shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                        </div>
                        <div>
                            <h4 class="font-anek font-bold text-brand-900 text-sm mb-0.5">এক্সপেরিয়েন্স বুথ ও লাউঞ্জ</h4>
                            <p class="font-anek text-xs text-stone-500 leading-relaxed">নেসক্যাফে এক্সপেরিয়েন্স বুথ ও মনোরম পরিবেশে বই পড়ার চমৎকার সুযোগ।</p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="library/"
                        class="px-5 py-2.5 bg-brand-900 text-white font-anek font-bold text-sm rounded-xl hover:bg-brand-gold hover:text-brand-900 transition-all duration-200 shadow-md flex items-center gap-2">
                        <span>লাইব্রেরি এক্সপ্লোর করুন</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    </a>
                    <a href="#membership"
                        class="px-5 py-2.5 bg-white border border-stone-200 hover:border-brand-gold text-brand-900 font-anek font-semibold text-sm rounded-xl transition-all duration-200">
                        মেম্বারশিপ সুবিধা দেখুন
                    </a>
                </div>
            </div>

        </div>
    </div>
</section>

<style>
    .paper-bg { background-color: #f7f2ea; background-image: radial-gradient(circle at 15% 20%, rgba(205,168,115,.18), transparent 40%), radial-gradient(circle at 85% 80%, rgba(205,168,115,.14), transparent 45%); }
    .eyebrow { display:inline-flex; align-items:center; gap:.5rem; color:#9a7442; font-size:.75rem; font-weight:600; letter-spacing:.04em; }
    .eyebrow::before { content:""; width:1.25rem; height:1px; background:#cda873; }
</style>

<!-- Membership Plans -->
<section id="membership" class="bg-white py-12 sm:py-16">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-xl mx-auto mb-10 reveal">
            <span class="eyebrow font-anek">মেম্বারশিপ</span>
            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-serif font-bold text-brand-900 mt-2 mb-3">আপনার পড়ার অভ্যাসের সাথে মিলিয়ে নিন</h2>
            <p class="text-gray-500 text-sm font-anek">সব প্ল্যানেই লাইব্রেরি থেকে বই ধার নেওয়া যায়। প্ল্যান যত বড়, কেনার ছাড় তত বেশি, সাথে কিছু উপহারও।</p>
        </div>

        <?php
        $plans = [
            ['name' => 'সাধারণ পাঠক', 'desc' => 'মাসে এক-দুটো বই পড়েন যাঁরা', 'price' => 500, 'slug' => 'General', 'featured' => false,
             'perks' => ['টোট ব্যাগ', 'বই কেনায় ৫% পর্যন্ত ছাড়']],
            ['name' => 'নিয়মিত পাঠক', 'desc' => 'ব্যাগে সবসময় একটা বই থাকে যাঁদের', 'price' => 750, 'slug' => 'BookLover', 'featured' => true,
             'perks' => ['টোট ব্যাগ ও টি-শার্ট', 'বই কেনায় ৮% পর্যন্ত ছাড়']],
            ['name' => 'সাহিত্য অনুরাগী', 'desc' => 'পড়েন, জমান, তাক সাজান যাঁরা', 'price' => 1000, 'slug' => 'Collector', 'featured' => false,
             'perks' => ['টোট ব্যাগ, টি-শার্ট, বুকমার্ক ও কীরিং', 'বই কেনায় ১০% পর্যন্ত ছাড়']],
        ];
        $common_perks = ['‘বইয়ের আনন্দ’ লাইব্রেরি থেকে ধার', 'নেসক্যাফে বুথে বসে পড়া'];
        ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
            <?php foreach ($plans as $i => $plan): $f = $plan['featured']; ?>
            <div class="relative rounded-2xl p-6 flex flex-col justify-between h-full reveal transition-all duration-300 <?php echo $f ? 'paper-bg border-2 border-[#cda873] shadow-[0_20px_50px_-20px_rgba(60,40,10,.45)] md:-translate-y-2' : 'bg-white border border-gray-200 hover:border-[#d9c7a8] hover:shadow-lg'; ?>" style="transition-delay: <?php echo $i * 80; ?>ms;">
                <?php if ($f): ?>
                <span class="absolute -top-3 left-6 bg-brand-900 text-white px-3 py-0.5 rounded-full text-[11px] font-bold font-anek">সবচেয়ে বেশি নেওয়া</span>
                <?php endif; ?>
                <div>
                    <h3 class="text-lg font-serif font-bold text-brand-900"><?php echo $plan['name']; ?></h3>
                    <p class="text-gray-500 text-xs sm:text-sm font-anek mt-0.5"><?php echo $plan['desc']; ?></p>
                    <div class="mt-4 mb-5 pb-5 border-b border-dashed border-[#d9c7a8] font-anek">
                        <span class="text-3xl font-bold text-brand-900">৳<?php echo $plan['price']; ?></span>
                    </div>
                    <ul class="space-y-2.5 mb-6 text-gray-700 font-anek text-sm">
                        <?php foreach (array_merge($plan['perks'], $common_perks) as $perk): ?>
                        <li class="flex items-start gap-2.5">
                            <svg class="w-4 h-4 text-[#a87c45] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            <span><?php echo $perk; ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <a href="membership/request.php?plan=<?php echo $plan['slug']; ?>"
                    class="block text-center w-full py-3 rounded-full font-anek font-bold text-sm transition-colors <?php echo $f ? 'bg-brand-900 text-white hover:bg-[#a87c45]' : 'bg-white border border-brand-900 text-brand-900 hover:bg-brand-900 hover:text-white'; ?>">এই প্ল্যানে যোগ দিন</a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>

<script>
    // Populate allBooks from DB
    allBooks = [];

    // Initial Suggested books are now rendered by PHP directly.
    // JS allBooks array is kept for Search and Filter functionality.
    document.addEventListener('DOMContentLoaded', () => {
        const isSubscribed = localStorage.getItem('is_subscribed') === 'true';
        if (isSubscribed) {
            document.querySelectorAll('.borrow-icon').forEach(el => el.classList.add('hidden'));
        }
        console.log("Suggested books rendered by PHP. Search enabled.");
    });
</script>