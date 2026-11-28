<?php
require_once __DIR__ . '/includes/admin_helpers.php';
require_once __DIR__ . '/../../includes/category_helpers.php';

$current_page = 'categories';
$page_title = 'ক্যাটাগরি ম্যানেজমেন্ট';

$flat_categories = getAllCategoriesFlat($pdo, false);
$category_tree = buildCategoryTree($flat_categories, null, 0);
$flat_options = flattenCategoryTree($category_tree);

$total_cats = count($flat_categories);
$root_cats = count($category_tree);
$sub_cats = $total_cats - $root_cats;
$web_cats = count(array_filter($flat_categories, fn($c) => (int)$c['website'] === 1));

function renderAdminCategoryTree(array $nodes, int $depth = 0): void
{
    foreach ($nodes as $node) {
        $hasChildren = !empty($node['children']);
        $id = (int)$node['id'];
        $isWeb = (int)$node['website'] === 1;
        $indentPx = min($depth * 24, 96);
        $nodeJson = htmlspecialchars(json_encode([
            'id' => $id,
            'name' => $node['name'],
            'slug' => $node['slug'],
            'parent_id' => $node['parent_id'],
            'description' => $node['description'] ?? '',
            'sort_order' => (int)$node['sort_order'],
            'website' => $isWeb ? 1 : 0,
            'image' => $node['image'] ?? ''
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="cat-tree-node border-b border-[#e7e3da] last:border-b-0" draggable="true" data-cat-id="<?php echo $id; ?>" data-cat-name="<?php echo htmlspecialchars(strtolower($node['name'] . ' ' . $node['slug'])); ?>">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 py-3.5 px-3.5 sm:px-5 hover:bg-[#faf8f5] transition-colors" style="<?php echo $depth > 0 ? 'padding-left: ' . (14 + $indentPx) . 'px;' : ''; ?>">
                <!-- Left: Drag Handle + Tree connector + Expand toggle + Image + Name -->
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 w-full md:flex-1">
                    <span class="drag-handle cursor-grab active:cursor-grabbing text-stone-400 hover:text-stone-700 p-1 select-none shrink-0" title="টেনে সিরিয়াল পরিবর্তন করুন">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M7 2a2 2 0 10.001 4.001A2 2 0 007 2zm0 6a2 2 0 10.001 4.001A2 2 0 007 8zm0 6a2 2 0 10.001 4.001A2 2 0 007 14zm6-8a2 2 0 10-.001-4.001A2 2 0 0013 6zm0 2a2 2 0 10.001 4.001A2 2 0 0013 8zm0 6a2 2 0 10.001 4.001A2 2 0 0013 14z"/></svg>
                    </span>
                    <?php if ($depth > 0): ?>
                        <span class="text-stone-300 font-mono text-xs sm:text-sm select-none shrink-0">└─</span>
                    <?php endif; ?>

                    <?php if ($hasChildren): ?>
                        <button type="button" onclick="toggleBranch(<?php echo $id; ?>)" id="branch-btn-<?php echo $id; ?>"
                            class="w-6 h-6 rounded-md bg-[#f4f1ea] hover:bg-[#eae5db] border border-[#d8d3c7] flex items-center justify-center text-stone-600 transition-colors shrink-0" title="সাব-ক্যাটাগরি দেখুন/লুকান">
                            <svg class="w-3.5 h-3.5 transition-transform duration-200" id="branch-icon-<?php echo $id; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                    <?php else: ?>
                        <span class="w-5 h-5 sm:w-6 sm:h-6 flex items-center justify-center text-stone-300 shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full bg-stone-300"></span>
                        </span>
                    <?php endif; ?>

                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-lg bg-[#f4f1ea] border border-[#d8d3c7] overflow-hidden flex items-center justify-center shrink-0">
                        <?php if (!empty($node['image'])): ?>
                            <img src="/admin/assets/category-images/<?php echo htmlspecialchars($node['image']); ?>" alt="" class="w-full h-full object-cover">
                        <?php else: ?>
                            <svg class="w-4 h-4 text-stone-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" /></svg>
                        <?php endif; ?>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                            <span class="font-bold text-sm text-stone-900 truncate"><?php echo htmlspecialchars($node['name']); ?></span>
                            <?php if ($depth === 0): ?>
                                <span class="px-1.5 py-0.5 bg-stone-900 text-white rounded text-[10px] font-mono">Root</span>
                            <?php else: ?>
                                <span class="px-1.5 py-0.5 bg-[#f4f1ea] text-stone-600 border border-[#ded8cc] rounded text-[10px] font-mono">Level <?php echo $depth + 1; ?></span>
                            <?php endif; ?>
                            <?php if ($hasChildren): ?>
                                <span class="px-1.5 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded text-[10px] font-mono whitespace-nowrap">
                                    <?php echo bn_num(count($node['children'])); ?>টি সাব
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center flex-wrap gap-x-2 gap-y-0.5 mt-0.5 text-[11px] font-mono text-stone-500">
                            <span class="truncate max-w-[140px] sm:max-w-none">/<?php echo htmlspecialchars($node['slug']); ?></span>
                            <span class="hidden sm:inline">•</span>
                            <span class="whitespace-nowrap">মোট প্রোডাক্ট: <strong class="text-stone-800"><?php echo bn_num($node['total_count']); ?></strong>
                                (বই <?php echo bn_num($node['direct_book_count']); ?>, আইটেম <?php echo bn_num($node['direct_item_count']); ?>)
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right: Website Toggle + Actions -->
                <div class="flex flex-wrap items-center justify-between md:justify-end gap-2 sm:gap-2.5 w-full md:w-auto shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-[#f0ece3]">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none px-2.5 py-1.5 rounded-lg border border-[#e7e3da] bg-[#faf8f5] hover:bg-[#f4f1ea] transition-colors" title="ওয়েবসাইটে দেখানো হবে কিনা">
                        <span class="text-[11px] font-mono <?php echo $isWeb ? 'text-emerald-700 font-semibold' : 'text-stone-500'; ?>" id="web-label-<?php echo $id; ?>">
                            <?php echo $isWeb ? 'ওয়েব: চালু' : 'ওয়েব: বন্ধ'; ?>
                        </span>
                        <div class="relative inline-flex items-center">
                            <input type="checkbox" class="sr-only peer" <?php echo $isWeb ? 'checked' : ''; ?> onchange="toggleCategoryWebsite(<?php echo $id; ?>, this)">
                            <div class="w-9 h-5 bg-stone-300 rounded-full peer peer-checked:bg-emerald-600 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
                        </div>
                    </label>

                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="openAddCategoryModal(<?php echo $id; ?>)"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-[#f4f1ea] hover:bg-[#eae5db] border border-[#d8d3c7] text-stone-800 rounded-lg text-[11px] font-semibold transition-colors whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                            <span>সাব-ক্যাটাগরি</span>
                        </button>

                        <button type="button" onclick='openEditCategoryModal(<?php echo $nodeJson; ?>)'
                            class="p-1.5 text-stone-600 hover:text-stone-900 hover:bg-[#eae5db] rounded-lg transition-colors" title="সম্পাদনা">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                        </button>

                        <button type="button" onclick="deleteCategory(<?php echo $id; ?>, '<?php echo htmlspecialchars(addslashes($node['name']), ENT_QUOTES); ?>')"
                            class="p-1.5 text-stone-600 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors" title="মুছে ফেলুন">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    </div>
                </div>
            </div>

            <?php if ($hasChildren): ?>
                <div id="branch-children-<?php echo $id; ?>" class="cat-branch-children bg-[#fdfcf9]">
                    <?php renderAdminCategoryTree($node['children'], $depth + 1); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <?php include __DIR__ . '/includes/head.php'; ?>
    <title><?php echo $page_title; ?> - অন্ত্যমিল অ্যাডমিন</title>
</head>
<body class="bg-[#faf8f5] text-stone-900 font-anek antialiased min-h-screen flex selection:bg-stone-200 selection:text-stone-900">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <div class="flex-1 min-w-0 flex flex-col min-h-screen bg-[#faf8f5] lg:pl-64">
        <?php include __DIR__ . '/includes/header.php'; ?>

        <main class="flex-1 p-6 lg:p-10 space-y-6 max-w-7xl w-full mx-auto">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#e7e3da] pb-6">
                <div>
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold tracking-tight text-stone-900"><?php echo $page_title; ?></h1>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-mono font-medium bg-[#f4f1ea] text-stone-700 border border-[#ded8cc]">
                            <?php echo bn_num($total_cats); ?> টি ক্যাটাগরি
                        </span>
                    </div>
                    <p class="text-xs text-stone-500 mt-1">ট্রি-স্টাইলে যত খুশি তত ধাপের ক্যাটাগরি ও সাব-ক্যাটাগরি তৈরি ও পরিচালনা করুন।</p>
                </div>
                <div class="flex items-center gap-2.5">
                    <button type="button" onclick="openAddCategoryModal(null)"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-stone-900 hover:bg-stone-800 text-white rounded-lg text-xs font-semibold transition-all shadow-xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                        <span>নতুন ক্যাটাগরি যোগ করুন</span>
                    </button>
                </div>
            </div>

            <!-- Summary Stats -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white border border-[#e7e3da] rounded-xl p-4 shadow-xs">
                    <p class="text-[11px] font-mono text-stone-500 uppercase">মোট ক্যাটাগরি</p>
                    <p class="text-2xl font-bold text-stone-900 mt-1 font-mono"><?php echo bn_num($total_cats); ?></p>
                </div>
                <div class="bg-white border border-[#e7e3da] rounded-xl p-4 shadow-xs">
                    <p class="text-[11px] font-mono text-stone-500 uppercase">রুট ক্যাটাগরি</p>
                    <p class="text-2xl font-bold text-stone-900 mt-1 font-mono"><?php echo bn_num($root_cats); ?></p>
                </div>
                <div class="bg-white border border-[#e7e3da] rounded-xl p-4 shadow-xs">
                    <p class="text-[11px] font-mono text-stone-500 uppercase">সাব-ক্যাটাগরি</p>
                    <p class="text-2xl font-bold text-stone-900 mt-1 font-mono"><?php echo bn_num($sub_cats); ?></p>
                </div>
                <div class="bg-white border border-[#e7e3da] rounded-xl p-4 shadow-xs">
                    <p class="text-[11px] font-mono text-stone-500 uppercase">ওয়েবসাইটে চালু</p>
                    <p class="text-2xl font-bold text-emerald-700 mt-1 font-mono"><?php echo bn_num($web_cats); ?></p>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="bg-white border border-[#e7e3da] rounded-xl p-4 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 shadow-xs">
                <div class="relative flex-1 max-w-md">
                    <input type="text" id="cat-search-input" oninput="filterCategoryTree()" placeholder="ক্যাটাগরির নাম বা স্লাগ দিয়ে খুঁজুন..."
                        class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg pl-9 pr-4 py-2 text-xs focus:outline-none focus:border-stone-900 transition-colors">
                    <svg class="w-4 h-4 text-stone-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="expandAllBranches(true)" class="px-3 py-2 bg-[#f4f1ea] hover:bg-[#eae5db] border border-[#d8d3c7] rounded-lg text-xs font-mono text-stone-700 transition-colors">সব খুলুন</button>
                    <button type="button" onclick="expandAllBranches(false)" class="px-3 py-2 bg-[#f4f1ea] hover:bg-[#eae5db] border border-[#d8d3c7] rounded-lg text-xs font-mono text-stone-700 transition-colors">সব বন্ধ করুন</button>
                </div>
            </div>

            <!-- Tree Container -->
            <div class="bg-white border border-[#e7e3da] rounded-xl overflow-hidden shadow-sm">
                <div class="bg-[#f4f1ea] px-5 py-3 border-b border-[#e7e3da] flex items-center justify-between text-[11px] font-mono uppercase text-stone-700 font-bold tracking-wider">
                    <span>ক্যাটাগরি ট্রি হায়ারার্কি</span>
                    <span>ভিজিবিলিটি ও অ্যাকশন</span>
                </div>
                <div id="category-tree-root">
                    <?php if (empty($category_tree)): ?>
                        <div class="py-16 text-center text-stone-500 text-sm">কোনো ক্যাটাগরি পাওয়া যায়নি। নতুন ক্যাটাগরি যোগ করুন।</div>
                    <?php else: ?>
                        <?php renderAdminCategoryTree($category_tree); ?>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Add / Edit Category Modal -->
    <div id="category-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-stone-900/40 backdrop-blur-xs">
        <div class="bg-white border border-[#e7e3da] w-full max-w-lg rounded-2xl shadow-2xl overflow-hidden flex flex-col">
            <div class="p-5 border-b border-[#e7e3da] flex justify-between items-center bg-[#faf8f5]">
                <h3 id="cat-modal-title" class="text-base font-bold text-stone-900">নতুন ক্যাটাগরি যোগ করুন</h3>
                <button type="button" onclick="closeCategoryModal()" class="p-1.5 text-stone-400 hover:text-stone-900 rounded-lg">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form id="category-form" onsubmit="saveCategory(event)" class="p-6 space-y-4 text-xs overflow-y-auto max-h-[80vh]">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="cat_form_id" value="0">

                <div>
                    <label class="block font-bold text-stone-700 mb-1.5">ক্যাটাগরির নাম <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" id="cat_form_name" required oninput="autoFillSlug()"
                        placeholder="যেমন: উপন্যাস বা কলম ও স্টেশনারি"
                        class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3.5 py-2.5 text-sm focus:outline-none focus:border-stone-900">
                </div>

                <div>
                    <label class="block font-bold text-stone-700 mb-1.5">প্যারেন্ট ক্যাটাগরি (ট্রি অবস্থান)</label>
                    <select name="parent_id" id="cat_form_parent_id"
                        class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3.5 py-2.5 text-xs focus:outline-none focus:border-stone-900">
                        <option value="">-- মূল / রুট ক্যাটাগরি (Root) --</option>
                        <?php foreach ($flat_options as $opt): ?>
                            <option value="<?php echo $opt['id']; ?>">
                                <?php echo str_repeat('── ', $opt['depth']) . htmlspecialchars($opt['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold text-stone-700 mb-1.5">URL স্লাগ (Slug)</label>
                        <input type="text" name="slug" id="cat_form_slug" placeholder="auto-generated"
                            class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3.5 py-2.5 font-mono text-xs focus:outline-none focus:border-stone-900">
                    </div>
                    <div>
                        <label class="block font-bold text-stone-700 mb-1.5">সর্ট অর্ডার</label>
                        <input type="number" name="sort_order" id="cat_form_sort" value="0"
                            class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3.5 py-2.5 font-mono text-xs focus:outline-none focus:border-stone-900">
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-stone-700 mb-1.5">সংক্ষিপ্ত বিবরণ</label>
                    <textarea name="description" id="cat_form_desc" rows="2" placeholder="ক্যাটাগরি সম্পর্কে সংক্ষিপ্ত বিবরণ..."
                        class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3.5 py-2 text-xs focus:outline-none focus:border-stone-900"></textarea>
                </div>

                <div>
                    <label class="block font-bold text-stone-700 mb-1.5">ক্যাটাগরি ছবি (ঐচ্ছিক)</label>
                    <input type="file" name="image" id="cat_form_image" accept="image/*"
                        class="w-full bg-[#faf8f5] border border-[#d8d3c7] rounded-lg px-3 py-2 text-xs">
                </div>

                <label class="flex items-center justify-between p-3.5 bg-[#faf8f5] border border-[#e7e3da] rounded-xl cursor-pointer">
                    <div>
                        <span class="font-bold text-stone-900 block">ওয়েবসাইটে দেখান</span>
                        <span class="text-[11px] text-stone-500">চালু থাকলে পাবলিক /category ও /library পেজে প্রদর্শিত হবে</span>
                    </div>
                    <div class="relative inline-flex items-center">
                        <input type="checkbox" name="website" id="cat_form_website" value="1" checked class="sr-only peer">
                        <div class="w-10 h-5 bg-stone-300 rounded-full peer peer-checked:bg-emerald-600 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-5"></div>
                    </div>
                </label>

                <div class="pt-3 border-t border-[#e7e3da] flex justify-end gap-2.5">
                    <button type="button" onclick="closeCategoryModal()" class="px-4 py-2 bg-[#f4f1ea] text-stone-700 rounded-lg font-semibold hover:bg-[#eae5db]">বাতিল</button>
                    <button type="submit" id="cat-submit-btn" class="px-5 py-2 bg-stone-900 text-white rounded-lg font-semibold hover:bg-stone-800">সংরক্ষণ করুন</button>
                </div>
            </form>
        </div>
    </div>

    <div id="toastContainer" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2"></div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            let draggedNode = null;

            async function saveContainerOrder(container) {
                if (!container) return;
                const orderedIds = Array.from(container.children)
                    .filter(el => el.classList.contains('cat-tree-node'))
                    .map(el => parseInt(el.dataset.catId, 10))
                    .filter(id => id > 0);
                if (orderedIds.length === 0) return;

                try {
                    const fd = new FormData();
                    fd.append('action', 'reorder');
                    fd.append('order', JSON.stringify(orderedIds));
                    const res = await fetch('/admin/dashboard/process_category.php', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data.success) {
                        showToast(data.message);
                    } else {
                        showToast(data.message || 'সিরিয়াল সেভ করতে সমস্যা হয়েছে', true);
                    }
                } catch (err) {
                    showToast('সার্ভার সমস্যা হয়েছে।', true);
                }
            }

            document.querySelectorAll('.cat-tree-node').forEach(node => {
                node.addEventListener('dragstart', (e) => {
                    if (e.target.closest('button, input, a, label')) {
                        e.preventDefault();
                        return;
                    }
                    e.stopPropagation();
                    draggedNode = node;
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', node.dataset.catId);
                    setTimeout(() => node.classList.add('opacity-50', 'bg-amber-50/60'), 0);
                });

                node.addEventListener('dragover', (e) => {
                    if (!draggedNode || draggedNode === node) return;
                    if (draggedNode.parentElement !== node.parentElement) return;
                    e.preventDefault();
                    e.stopPropagation();
                    e.dataTransfer.dropEffect = 'move';

                    const rect = node.getBoundingClientRect();
                    const insertBefore = (e.clientY - rect.top) < (rect.height / 2);
                    const parent = node.parentElement;
                    if (insertBefore) {
                        if (node.previousElementSibling !== draggedNode) {
                            parent.insertBefore(draggedNode, node);
                        }
                    } else {
                        if (node.nextElementSibling !== draggedNode) {
                            parent.insertBefore(draggedNode, node.nextSibling);
                        }
                    }
                });

                node.addEventListener('drop', (e) => {
                    if (!draggedNode || draggedNode.parentElement !== node.parentElement) return;
                    e.preventDefault();
                    e.stopPropagation();
                });

                node.addEventListener('dragend', (e) => {
                    e.stopPropagation();
                    node.classList.remove('opacity-50', 'bg-amber-50/60');
                    if (draggedNode === node) {
                        const parent = node.parentElement;
                        draggedNode = null;
                        saveContainerOrder(parent);
                    }
                });
            });
        });

        let slugManuallyEdited = false;
        document.getElementById('cat_form_slug').addEventListener('input', () => { slugManuallyEdited = true; });

        function autoFillSlug() {
            if (slugManuallyEdited || document.getElementById('cat_form_id').value !== '0') return;
            const name = document.getElementById('cat_form_name').value;
            const slug = name.toLowerCase().trim().replace(/[^a-z0-9-]+/g, '-').replace(/^-+|-+$/g, '');
            document.getElementById('cat_form_slug').value = slug;
        }

        function showToast(message, isError = false) {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = 'bg-stone-900 text-white px-4 py-3 rounded-lg shadow-xl text-xs font-mono flex items-center gap-2.5';
            toast.innerHTML = `<span class="w-2 h-2 rounded-full ${isError ? 'bg-rose-400' : 'bg-emerald-400'}"></span><span>${message}</span>`;
            container.appendChild(toast);
            setTimeout(() => toast.remove(), 3500);
        }

        function toggleBranch(id) {
            const box = document.getElementById('branch-children-' + id);
            const icon = document.getElementById('branch-icon-' + id);
            if (!box) return;
            const hidden = box.classList.toggle('hidden');
            if (icon) icon.style.transform = hidden ? 'rotate(-90deg)' : 'rotate(0deg)';
        }

        function expandAllBranches(expand) {
            document.querySelectorAll('.cat-branch-children').forEach(el => {
                el.classList.toggle('hidden', !expand);
            });
            document.querySelectorAll('[id^="branch-icon-"]').forEach(icon => {
                icon.style.transform = expand ? 'rotate(0deg)' : 'rotate(-90deg)';
            });
        }

        function filterCategoryTree() {
            const q = document.getElementById('cat-search-input').value.trim().toLowerCase();
            const nodes = document.querySelectorAll('.cat-tree-node');
            if (!q) {
                nodes.forEach(n => n.classList.remove('hidden'));
                return;
            }
            expandAllBranches(true);
            nodes.forEach(n => {
                const text = n.dataset.catName || '';
                const hasMatchChild = Array.from(n.querySelectorAll('.cat-tree-node')).some(c => (c.dataset.catName || '').includes(q));
                n.classList.toggle('hidden', !(text.includes(q) || hasMatchChild));
            });
        }

        function openAddCategoryModal(parentId = null) {
            slugManuallyEdited = false;
            document.getElementById('cat-modal-title').innerText = parentId ? 'নতুন সাব-ক্যাটাগরি যোগ করুন' : 'নতুন ক্যাটাগরি যোগ করুন';
            document.getElementById('category-form').reset();
            document.getElementById('cat_form_id').value = '0';
            document.getElementById('cat_form_parent_id').value = parentId ? String(parentId) : '';
            document.getElementById('cat_form_website').checked = true;
            const modal = document.getElementById('category-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function openEditCategoryModal(cat) {
            slugManuallyEdited = true;
            document.getElementById('cat-modal-title').innerText = 'ক্যাটাগরি সম্পাদনা: ' + cat.name;
            document.getElementById('cat_form_id').value = cat.id;
            document.getElementById('cat_form_name').value = cat.name;
            document.getElementById('cat_form_slug').value = cat.slug || '';
            document.getElementById('cat_form_parent_id').value = cat.parent_id ? String(cat.parent_id) : '';
            document.getElementById('cat_form_desc').value = cat.description || '';
            document.getElementById('cat_form_sort').value = cat.sort_order || 0;
            document.getElementById('cat_form_website').checked = parseInt(cat.website) === 1;
            const modal = document.getElementById('category-modal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeCategoryModal() {
            const modal = document.getElementById('category-modal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        async function saveCategory(e) {
            e.preventDefault();
            const btn = document.getElementById('cat-submit-btn');
            btn.disabled = true;
            btn.innerText = 'সংরক্ষণ হচ্ছে...';
            try {
                const formData = new FormData(document.getElementById('category-form'));
                const res = await fetch('/admin/dashboard/process_category.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 500);
                } else {
                    showToast(data.message || 'সমস্যা হয়েছে', true);
                    btn.disabled = false;
                    btn.innerText = 'সংরক্ষণ করুন';
                }
            } catch (err) {
                showToast('সার্ভার সমস্যা হয়েছে।', true);
                btn.disabled = false;
                btn.innerText = 'সংরক্ষণ করুন';
            }
        }

        async function toggleCategoryWebsite(id, checkbox) {
            const website = checkbox.checked ? 1 : 0;
            const label = document.getElementById('web-label-' + id);
            try {
                const fd = new FormData();
                fd.append('action', 'toggle_website');
                fd.append('id', id);
                fd.append('website', website);
                const res = await fetch('/admin/dashboard/process_category.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    if (label) {
                        label.innerText = website ? 'ওয়েব: চালু' : 'ওয়েব: বন্ধ';
                        label.className = 'text-[11px] font-mono ' + (website ? 'text-emerald-700 font-semibold' : 'text-stone-500');
                    }
                    showToast(data.message);
                } else {
                    checkbox.checked = !checkbox.checked;
                    showToast(data.message || 'আপডেট ব্যর্থ হয়েছে', true);
                }
            } catch (err) {
                checkbox.checked = !checkbox.checked;
                showToast('সার্ভার সমস্যা হয়েছে।', true);
            }
        }

        async function deleteCategory(id, name) {
            if (!confirm(`আপনি কি নিশ্চিতভাবে "${name}" ক্যাটাগরিটি মুছে ফেলতে চান? এর সাব-ক্যাটাগরিগুলো উপরের লেভেলে স্থানান্তরিত হবে।`)) return;
            try {
                const fd = new FormData();
                fd.append('action', 'delete');
                fd.append('id', id);
                const res = await fetch('/admin/dashboard/process_category.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (data.success) {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 500);
                } else {
                    showToast(data.message || 'মুছতে সমস্যা হয়েছে', true);
                }
            } catch (err) {
                showToast('সার্ভার সমস্যা হয়েছে।', true);
            }
        }
    </script>
</body>
</html>
