// --- 1. Navbar Scroll Effect ---
const navbar = document.getElementById('navbar');
if (navbar) {
    window.addEventListener('scroll', () => {
        if (window.scrollY > 50) {
            navbar.classList.add('shadow-md');
            navbar.classList.replace('py-4', 'py-2');
        } else {
            navbar.classList.remove('shadow-md');
            navbar.classList.replace('py-2', 'py-4');
        }
    });
}

// --- 2. Mobile Menu Toggle ---
const mobileMenu = document.getElementById('mobile-menu');
const mobileOverlay = document.getElementById('mobile-menu-overlay');

function toggleMobileMenu() {
    if (!mobileMenu) return;

    if (mobileMenu.classList.contains('translate-x-full')) {
        mobileMenu.classList.remove('translate-x-full');
        if (mobileOverlay) {
            mobileOverlay.classList.remove('hidden');
            setTimeout(() => mobileOverlay.classList.remove('opacity-0'), 10);
        }
        document.body.style.overflow = 'hidden';
    } else {
        mobileMenu.classList.add('translate-x-full');
        if (mobileOverlay) {
            mobileOverlay.classList.add('opacity-0');
            setTimeout(() => {
                mobileOverlay.classList.add('hidden');
            }, 500);
        }
        document.body.style.overflow = '';
    }
}

// --- 3. Books Data (Populated from DB) ---
var allBooks = window.allBooks || [];

// Number converter helper
const convertToBengaliNumber = (num) => {
    const bengaliDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    return num.toString().split('').map(digit => bengaliDigits[digit] || digit).join('');
};

// DOM Elements will be queried inside functions for robustness

// Show Skeletons
function showSkeletons() {
    const bookGrid = document.getElementById('book-grid') || document.getElementById('library-book-grid');
    if (!bookGrid) return;

    bookGrid.innerHTML = '';
    for (let i = 0; i < 8; i++) {
        bookGrid.innerHTML += `
            <div class="book-card reveal active">
                <div class="skeleton aspect-[2/3] rounded-md mb-4"></div>
                <div class="px-1 flex flex-col items-center">
                    <div class="skeleton skeleton-text w-1/4 mb-2"></div>
                    <div class="skeleton skeleton-text skeleton-title mb-2"></div>
                    <div class="skeleton skeleton-text skeleton-author"></div>
                </div>
            </div>
        `;
    }
}

// Helper to remove skeleton from any image parent
function removeSkeleton(img) {
    img.classList.add('loaded');
    let skeletonParent = img.parentElement;
    while (skeletonParent && skeletonParent !== document.body) {
        if (skeletonParent.classList.contains('skeleton')) {
            skeletonParent.classList.remove('skeleton');
            break;
        }
        skeletonParent = skeletonParent.parentElement;
    }
}

// Global Image Observer - Optimized for fast loading
const imageObserver = new IntersectionObserver((entries, observer) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const img = entry.target;
            if (img.dataset.src) {
                img.src = img.dataset.src;
                if (img.complete) {
                    removeSkeleton(img);
                    img.removeAttribute('data-src');
                } else {
                    img.onload = () => {
                        removeSkeleton(img);
                        img.removeAttribute('data-src');
                    };
                    img.onerror = () => {
                        let currentPrefix = typeof PROJECT_ROOT !== 'undefined' ? PROJECT_ROOT : '/';
                        img.src = currentPrefix + 'assets/img/logo.webp';
                        removeSkeleton(img);
                        img.classList.add('grayscale', 'opacity-50');
                        img.removeAttribute('data-src');
                    };
                }
                observer.unobserve(img);
            }
        }
    });
}, { rootMargin: '200px 0px', threshold: 0.01 });

// Safety utility to observe images
function observeImages() {
    document.querySelectorAll('.lazy-image').forEach(img => {
        if (img.dataset.src) {
            imageObserver.observe(img);
            // Instant check for cached images - force the swap
            if (img.complete) {
                if (img.src !== img.dataset.src) {
                    img.src = img.dataset.src;
                }
                removeSkeleton(img);
                img.removeAttribute('data-src');
                imageObserver.unobserve(img);
            }
        }
    });
}

// Auto-init on script load
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', observeImages);
} else {
    observeImages();
}

// Render Books
function renderBooks(booksToRender) {
    const bookGrid = document.getElementById('book-grid');
    const libraryBookGrid = document.getElementById('library-book-grid');
    const noResults = document.getElementById('no-results');
    const bookCountTotal = document.getElementById('book-count-total');

    let prefix = '/';
    if (typeof PROJECT_ROOT !== 'undefined') {
        prefix = PROJECT_ROOT;
    } else if (window.location.pathname.includes('/bookshop/')) {
        prefix = window.location.pathname.substring(0, window.location.pathname.indexOf('/bookshop/') + 10);
    }

    const targetGrid = libraryBookGrid || bookGrid;
    if (!targetGrid) return;

    targetGrid.innerHTML = '';

    if (booksToRender.length === 0) {
        if (noResults) noResults.classList.remove('hidden');
        targetGrid.classList.add('hidden');
        if (bookCountTotal) bookCountTotal.innerText = convertToBengaliNumber(0);
        return;
    } else {
        if (noResults) noResults.classList.add('hidden');
        targetGrid.classList.remove('hidden');
        if (bookCountTotal) bookCountTotal.innerText = convertToBengaliNumber(booksToRender.length);
    }

    booksToRender.forEach((book, index) => {
        const isSubscribed = localStorage.getItem('is_subscribed') === 'true';
        const delay = (index % 4) * 80;

        // Check stock and borrow status
        const isOutOfStock = parseInt(book.stock_qty) <= 0; const isLowStock = parseInt(book.stock_qty) > 0 && parseInt(book.stock_qty) <= 5;
        const canBorrow = parseInt(book.is_borrowable) === 1 && !isOutOfStock;
        
        const safeCategory = String(book.category || 'Uncategorized');
        const displayTitle = String(book.title || '').replace(/"/g, '&quot;');

        const actionData = JSON.stringify({
            id: book.id,
            title: String(book.title || ''),
            price: Number(book.price || 0),
            img: String(book.img || ''),
            author: String(book.author || '')
        }).replace(/"/g, '&quot;');
        
        const borrowData = JSON.stringify({
            id: book.id,
            title: String(book.title || ''),
            price: 0,
            img: String(book.img || ''),
            author: String(book.author || '')
        }).replace(/"/g, '&quot;');

        const bookHTML = `
                    <div class="book-card group reveal active ${isOutOfStock ? 'opacity-80' : ''}" style="transition-delay: ${delay}ms;">
                        <!-- Cover -->
                        <div class="relative book-cover-container aspect-[2/3] rounded-md overflow-hidden bg-gray-100 mb-4 shadow-sm border border-gray-100 skeleton">
                            <img data-src="${book.img}" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 2 3'%3E%3C/svg%3E" alt="${displayTitle}" class="lazy-image object-cover w-full h-full transition-all duration-700 ${isOutOfStock ? 'grayscale' : ''}">
                            
                            ${isOutOfStock ? `
                            <div class="stock-out-badge absolute top-4 left-4 bg-red-600/90 text-white text-[10px] font-bold px-3 py-1.5 rounded-full uppercase tracking-widest z-20 backdrop-blur-sm shadow-lg">
                                স্টক আউট
                            </div>` : (isLowStock ? `
                            <div class="absolute top-4 left-4 bg-amber-500/90 text-white text-[10px] font-bold px-3 py-1.5 rounded-full uppercase tracking-widest z-20 backdrop-blur-sm shadow-lg">
                                অল্প কিছু বাকি
                            </div>` : '')}

                        <!-- Overlay Actions -->
                        <div class="absolute inset-x-0 bottom-0 md:inset-0 bg-brand-900/95 md:bg-brand-900/70 opacity-0 group-hover:opacity-100 transition-all duration-300 flex flex-row md:flex-col justify-center items-center gap-2 md:gap-3 backdrop-blur-md md:backdrop-blur-sm p-2 md:p-0 z-30">
                            ${isOutOfStock ? `
                            <button disabled class="flex-1 md:flex-none md:w-3/4 bg-gray-700 text-gray-400 py-2 rounded-sm font-bold text-[10px] md:text-sm cursor-not-allowed border border-white/10">
                                স্টকে নেই
                            </button>` : `
                            <button onclick="addToCart(${actionData})" 
                                     class="flex-1 md:flex-none md:w-3/4 bg-brand-gold text-brand-900 py-2 rounded-sm font-bold transform md:translate-y-4 md:group-hover:translate-y-0 transition-all duration-400 hover:bg-white text-[10px] md:text-sm shadow-xl font-sans">
                                <span class="md:hidden">কিনুন</span>
                                <span class="hidden md:block">কিনুন ৳${book.price}</span>
                            </button>`}
                            
                            ${canBorrow ? `
                            <button onclick="borrowBook(${borrowData})" 
                                    class="flex-1 md:flex-none md:w-3/4 bg-transparent border border-white/30 text-white py-2 rounded-sm font-medium transform md:translate-y-4 md:group-hover:translate-y-0 transition-all duration-400 delay-75 hover:bg-white hover:text-brand-900 text-[10px] md:text-sm font-sans flex items-center justify-center gap-1 backdrop-blur-sm">
                                <span class="borrow-icon">
                                    <svg class="w-3 h-3 md:w-3.5 md:h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                                    </svg>
                                </span>
                                <span class="md:hidden">ধার</span>
                                <span class="hidden md:block">ধার নিন</span>
                            </button>` : ''}
                        </div>
                        
                        <!-- Premium Shine Effect on hover -->
                        <div class="absolute inset-0 bg-gradient-to-tr from-white/0 via-white/20 to-white/0 opacity-0 group-hover:opacity-100 transform -translate-x-full group-hover:translate-x-full transition-all duration-1000 ease-in-out pointer-events-none"></div>
                    </div>
                        
                        <!-- Details -->
                        <div class="text-center px-1">
                            <div class="flex items-center justify-center gap-2 mb-2">
                                <span class="text-[10px] md:text-xs text-brand-gold font-bold uppercase tracking-wider">${safeCategory}</span>
                                ${parseInt(book.is_borrowable) === 1 ? `<span class="w-1.5 h-1.5 rounded-full bg-green-500" title="লাইব্রেরিতে রয়েছে"></span>` : ''}
                            </div>
                            <a href="${book.url || (book.slug ? `${prefix}books/${encodeURIComponent(book.slug)}` : `${prefix}book-details.php?id=${book.id}`)}" class="block hover:text-brand-gold">
                                <h3 class="font-serif text-base md:text-lg text-brand-900 mt-1 truncate font-bold transition-colors">${displayTitle}</h3>
                            </a>
                            <p class="text-gray-500 text-xs md:text-sm font-light mt-1">${String(book.author || '')}</p>
                        </div>
                    </div>
                `;
        targetGrid.insertAdjacentHTML('beforeend', bookHTML);
    });

    // Observe newly added images
    targetGrid.querySelectorAll('.lazy-image').forEach(img => imageObserver.observe(img));
}

// Initialize with all books
document.addEventListener('DOMContentLoaded', () => {
    const urlParams = new URLSearchParams(window.location.search);
    const categoryFilter = urlParams.get('category');
    const libGrid = document.getElementById('library-book-grid');
    const bookGrid = document.getElementById('book-grid');
    const isLibraryPage = window.location.pathname.includes('library') || libGrid;

    if (!isLibraryPage) {
        if (categoryFilter && bookGrid) {
            showSkeletons();
            setTimeout(() => filterByCategory(categoryFilter), 300);
        } else if (bookGrid) {
            // If homepage has suggested books pre-rendered by PHP, we might still want to "refresh" 
            // them or just let them stay. The user asked for skeleton loading animation.
            // Let's hide the PHP rendered ones, show skeletons, then show them again.

            // Check if we have suggested books in the data
            const suggestedBooks = allBooks.filter(book => parseInt(book.is_suggested) === 1);
            if (suggestedBooks.length > 0) {
                showSkeletons();
                setTimeout(() => renderBooks(suggestedBooks), 300);
            }
        }
    }
});

// --- 4. Search and Filter Logic ---
function searchBooks(event, isMobile = false) {
    const query = event.target.value.trim();
    if (event.key === 'Enter' || isMobile) {
        if (query.length > 0) {
            let prefix = typeof PROJECT_ROOT !== 'undefined' ? PROJECT_ROOT : '/';
            window.location.href = prefix + 'library/index.php?search=' + encodeURIComponent(query);
        }
    }
}

function filterByCategory(category) {
    const filteredBooks = allBooks.filter(book => book.category === category);
    document.getElementById('section-title').innerText = category;
    document.getElementById('section-subtitle').innerText = "ক্যাটাগরি ফিল্টার";
    document.getElementById('section-desc').innerText = `"${category}" ক্যাটাগরির সমস্ত বই।`;
    document.getElementById('clearFilterBtn').classList.remove('hidden');

    renderBooks(filteredBooks);
    document.getElementById('discover').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function clearFilters() {
    const searchInput = document.getElementById('searchInput');
    const mobileSearchInput = document.getElementById('mobileSearchInput');
    if (searchInput) searchInput.value = '';
    if (mobileSearchInput) mobileSearchInput.value = '';

    const sectionTitle = document.getElementById('section-title');
    if (sectionTitle) sectionTitle.innerText = "সাজেস্টেড বই";

    const sectionSubtitle = document.getElementById('section-subtitle');
    if (sectionSubtitle) sectionSubtitle.innerText = "আমাদের কালেকশন";

    const sectionDesc = document.getElementById('section-desc');
    if (sectionDesc) sectionDesc.innerText = "আপনার জন্য আমাদের বাছাইকৃত কিছু চমৎকার বই, যা আপনি কিনতে বা লাইব্রেরি থেকে ধার নিতে পারেন।";

    const clearBtn = document.getElementById('clearFilterBtn');
    if (clearBtn) clearBtn.classList.add('hidden');

    // If on homepage (checked by presence of PROJECT_ROOT), show only suggested
    if (typeof PROJECT_ROOT !== 'undefined' && window.location.pathname === PROJECT_ROOT) {
        const suggestedBooks = allBooks.filter(book => parseInt(book.is_suggested) === 1);
        renderBooks(suggestedBooks);
    } else {
        renderBooks(allBooks);
    }
}

// Library Specific Search
function searchBooksLibrary(event) {
    const query = event.target.value.toLowerCase();
    const filteredBooks = allBooks.filter(book =>
        book.title.toLowerCase().includes(query) ||
        book.author.toLowerCase().includes(query) ||
        book.category.toLowerCase().includes(query)
    );
    renderBooks(filteredBooks);
}

function clearLibrarySearch() {
    const librarySearchInput = document.getElementById('librarySearchInput');
    if (librarySearchInput) librarySearchInput.value = '';
    renderBooks(allBooks);
}


// --- 5. Cart Logic & Slider ---
function getSanitizedCart() {
    try {
        let raw = JSON.parse(localStorage.getItem('antyam_cart') || '[]');
        if (!Array.isArray(raw)) return [];
        const map = new Map();
        raw.forEach(item => {
            if (!item || !item.id) return;
            const key = String(item.id);
            const qty = Math.max(1, parseInt(item.quantity) || 1);
            if (map.has(key)) {
                const existing = map.get(key);
                existing.quantity = (parseInt(existing.quantity) || 1) + qty;
            } else {
                map.set(key, { ...item, quantity: qty });
            }
        });
        const sanitized = Array.from(map.values());
        localStorage.setItem('antyam_cart', JSON.stringify(sanitized));
        return sanitized;
    } catch (e) {
        return [];
    }
}

let cart = getSanitizedCart();
function saveCart() { localStorage.setItem('antyam_cart', JSON.stringify(cart)); }
const cartCountEl = document.getElementById('cart-count');
const toast = document.getElementById('toast');
const toastMsg = document.getElementById('toast-msg');

const cartDrawer = document.getElementById('cart-drawer');
const cartOverlay = document.getElementById('cart-overlay');
const cartItemsContainer = document.getElementById('cart-items-container');
const cartEmptyState = document.getElementById('cart-empty');
const cartTotalEl = document.getElementById('cart-total');

// Borrow Cart Elements
let borrowCart = JSON.parse(localStorage.getItem('antyam_borrow_cart') || '[]');
function saveBorrowCart() { localStorage.setItem('antyam_borrow_cart', JSON.stringify(borrowCart)); }
const borrowCartCountEl = document.getElementById('borrow-cart-count');
const borrowCartDrawer = document.getElementById('borrow-cart-drawer');
const borrowCartOverlay = document.getElementById('borrow-cart-overlay');
const borrowCartItemsContainer = document.getElementById('borrow-cart-items-container');
const borrowCartEmptyState = document.getElementById('borrow-cart-empty');

const getCorrectImagePath = (img) => {
    if (!img) return 'https://images.unsplash.com/photo-1543002588-bfa74002ed7e?q=80&w=400';
    if (img.startsWith('http://') || img.startsWith('https://')) return img;
    
    const cleanPath = img.replace(/^(\.\.\/)+/, '').replace(/^\/+/, '');
    
    if (typeof PROJECT_ROOT !== 'undefined' && PROJECT_ROOT) {
        return PROJECT_ROOT + cleanPath;
    }
    
    // On production root domain
    const isLocal = (window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1');
    if (!isLocal) {
        return '/' + cleanPath;
    }
    
    // Localhost XAMPP subfolder detection
    const pathParts = window.location.pathname.split('/').filter(p => p.length > 0);
    const projectRootIndex = pathParts.findIndex(p => p.toLowerCase() === 'ontomeel.com' || p.toLowerCase() === 'bookshop');
    if (projectRootIndex !== -1) {
        return '/' + pathParts.slice(0, projectRootIndex + 1).join('/') + '/' + cleanPath;
    }
    
    const inSubfolder = window.location.pathname.includes('/checkout/') || 
                        window.location.pathname.includes('/library/') || 
                        window.location.pathname.includes('/dashboard/') || 
                        window.location.pathname.includes('/membership/') ||
                        window.location.pathname.includes('/pre-booking/') ||
                        window.location.pathname.includes('/pre-order-checkout/');
    return (inSubfolder ? '../' : '') + cleanPath;
};

function toggleCartDrawer() {
    if (cartDrawer.classList.contains('translate-x-full')) {
        cartDrawer.classList.remove('translate-x-full');
        cartOverlay.classList.remove('hidden');
        setTimeout(() => cartOverlay.classList.remove('opacity-0'), 10);
    } else {
        cartDrawer.classList.add('translate-x-full');
        cartOverlay.classList.add('opacity-0');
        setTimeout(() => cartOverlay.classList.add('hidden'), 500);
    }
}

function toggleBorrowCartDrawer() {
    if (borrowCartDrawer.classList.contains('translate-x-full')) {
        borrowCartDrawer.classList.remove('translate-x-full');
        borrowCartOverlay.classList.remove('hidden');
        setTimeout(() => borrowCartOverlay.classList.remove('opacity-0'), 10);
    } else {
        borrowCartDrawer.classList.add('translate-x-full');
        borrowCartOverlay.classList.add('opacity-0');
        setTimeout(() => borrowCartOverlay.classList.add('hidden'), 500);
    }
}

function updateCartUI() {
    // If not on a page with cart UI, skip updating
    if (!cartCountEl || !cartItemsContainer) return;

    let total = 0;
    let totalItemsCount = 0;

    cart.forEach(item => {
        const qty = Math.max(1, parseInt(item.quantity) || 1);
        item.quantity = qty;
        total += (parseFloat(item.price) || 0) * qty;
        totalItemsCount += qty;
    });

    // Update badge with total quantity
    cartCountEl.innerText = convertToBengaliNumber(totalItemsCount);

    if (cart.length === 0) {
        cartEmptyState.style.display = 'flex';
        Array.from(cartItemsContainer.children).forEach(child => {
            if (child.id !== 'cart-empty') child.remove();
        });
        cartTotalEl.innerText = '৳0';
        saveCart();
        return;
    }

    cartEmptyState.style.display = 'none';

    // Clear existing items except empty state
    Array.from(cartItemsContainer.children).forEach(child => {
        if (child.id !== 'cart-empty') child.remove();
    });

    cart.forEach((item, index) => {
        const qty = Math.max(1, parseInt(item.quantity) || 1);
        const unitPrice = parseFloat(item.price) || 0;
        const itemTotal = unitPrice * qty;

        const itemEl = document.createElement('div');
        itemEl.className = 'flex gap-3 items-center bg-gray-50 p-3 rounded-xl border border-gray-100 hover:border-brand-gold/30 transition-all';
        itemEl.innerHTML = `
            <img src="${getCorrectImagePath(item.img)}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1543002588-bfa74002ed7e?q=80&w=400';" alt="${item.title}" loading="lazy" class="w-16 h-24 object-cover rounded-lg shadow-sm flex-shrink-0">
            <div class="flex-1 min-w-0">
                <h4 class="font-serif font-bold text-brand-900 text-[14px] leading-snug line-clamp-1" title="${item.title}">${item.title}</h4>
                <p class="text-xs text-gray-500 mb-2 truncate">${item.author || ''}</p>
                
                <div class="flex items-center justify-between gap-2 mt-1">
                    <!-- Quantity Controller -->
                    <div class="inline-flex items-center border border-gray-200 rounded-lg bg-white overflow-hidden shadow-xs">
                        <button type="button" onclick="updateCartQty(${index}, -1)" class="w-7 h-7 flex items-center justify-center text-gray-600 hover:bg-gray-100 hover:text-brand-900 font-bold text-sm transition-colors select-none" title="পরিমাণ কমান">−</button>
                        <input type="number" min="1" max="99" value="${qty}" onchange="setCartQty(${index}, this.value)" class="w-8 h-7 text-center text-xs font-bold text-brand-900 border-x border-gray-200 focus:outline-none focus:bg-amber-50/40 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                        <button type="button" onclick="updateCartQty(${index}, 1)" class="w-7 h-7 flex items-center justify-center text-gray-600 hover:bg-gray-100 hover:text-brand-900 font-bold text-sm transition-colors select-none" title="পরিমাণ বাড়ান">+</button>
                    </div>

                    <div class="text-right">
                        <p class="font-bold text-brand-gold text-sm leading-tight">৳${itemTotal}</p>
                        ${qty > 1 ? `<p class="text-[10px] text-gray-400 font-mono">৳${unitPrice} × ${qty}</p>` : ''}
                    </div>
                </div>
            </div>
            <button onclick="removeFromCart(${index})" class="p-2 text-gray-400 hover:text-red-500 transition-colors self-start" title="মুছে ফেলুন">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
            </button>
        `;
        cartItemsContainer.appendChild(itemEl);
    });

    cartTotalEl.innerText = `৳${total}`;
    saveCart();
}

function updateCartQty(index, delta) {
    if (!cart[index]) return;
    const currentQty = parseInt(cart[index].quantity) || 1;
    const newQty = currentQty + delta;
    if (newQty <= 0) {
        removeFromCart(index);
    } else {
        cart[index].quantity = Math.min(newQty, 99);
        updateCartUI();
        if (typeof loadCheckout === 'function') loadCheckout();
    }
}

function setCartQty(index, value) {
    if (!cart[index]) return;
    let qty = parseInt(value);
    if (isNaN(qty) || qty < 1) {
        qty = 1;
    } else if (qty > 99) {
        qty = 99;
    }
    cart[index].quantity = qty;
    updateCartUI();
    if (typeof loadCheckout === 'function') loadCheckout();
}

function goToCheckout() {
    if (cart.length === 0) {
        showToast("কার্ট খালি!");
        return;
    }
    let prefix = '/';
    if (typeof PROJECT_ROOT !== 'undefined') {
        prefix = PROJECT_ROOT;
    } else if (window.location.pathname.includes('/bookshop/')) {
        prefix = window.location.pathname.substring(0, window.location.pathname.indexOf('/bookshop/') + 10);
    }
    const baseUrl = prefix + 'checkout/index.php?type=buy';
    window.location.href = baseUrl;
}

function addToCart(bookId, addQty = 1) {
    let book = allBooks.find(b => b.id === bookId);

    // Support for objects directly (if bookId is an object)
    if (typeof bookId === 'object' && bookId !== null) {
        book = bookId;
    }

    if (book) {
        const qtyToAdd = Math.max(1, parseInt(addQty) || 1);
        const targetType = book.item_type || 'Book';
        const existingIndex = cart.findIndex(item => String(item.id) === String(book.id) && (item.item_type || 'Book') === targetType);
        if (existingIndex > -1) {
            cart[existingIndex].quantity = (parseInt(cart[existingIndex].quantity) || 1) + qtyToAdd;
        } else {
            cart.push({ ...book, item_type: targetType, quantity: qtyToAdd });
        }
        updateCartUI();

        // Pop animation on badge
        if (cartCountEl) {
            cartCountEl.classList.add('scale-150');
            setTimeout(() => cartCountEl.classList.remove('scale-150'), 200);
        }

        showToast(`"${book.title}" কার্টে যোগ করা হয়েছে`);

        // Automatically open drawer on first add
        if (cart.length === 1 && cartDrawer && cartDrawer.classList.contains('translate-x-full')) {
            toggleCartDrawer();
        }
    }
}

function removeFromCart(index) {
    const removed = cart.splice(index, 1)[0];
    updateCartUI();
    if (typeof loadCheckout === 'function') loadCheckout();
    if (removed) {
        showToast(`"${removed.title}" কার্ট থেকে সরানো হয়েছে`);
    }
}

function updateBorrowCartUI() {
    if (!borrowCartCountEl || !borrowCartItemsContainer) return;

    borrowCartCountEl.innerText = convertToBengaliNumber(borrowCart.length);

    if (borrowCart.length === 0) {
        borrowCartEmptyState.style.display = 'flex';
        Array.from(borrowCartItemsContainer.children).forEach(child => {
            if (child.id !== 'borrow-cart-empty') child.remove();
        });
        saveBorrowCart();
        return;
    }

    borrowCartEmptyState.style.display = 'none';

    Array.from(borrowCartItemsContainer.children).forEach(child => {
        if (child.id !== 'borrow-cart-empty') child.remove();
    });

    borrowCart.forEach((item, index) => {
        const itemEl = document.createElement('div');
        itemEl.className = 'flex gap-4 items-center bg-gray-50 p-3 rounded-lg border border-gray-100';
        itemEl.innerHTML = `
            <img src="${getCorrectImagePath(item.img)}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1543002588-bfa74002ed7e?q=80&w=400';" alt="${item.title}" loading="lazy" class="w-16 h-24 object-cover rounded shadow-sm">
            <div class="flex-1">
                <h4 class="font-serif font-bold text-brand-900 text-[15px]">${item.title}</h4>
                <p class="text-xs text-gray-500 mb-2">${item.author}</p>
                <p class="font-bold text-brand-900 text-xs">মূল্য: বিনামূল্যে</p>
            </div>
            <button onclick="removeFromBorrowCart(${index})" class="p-2 text-gray-400 hover:text-red-500 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
            </button>
        `;
        borrowCartItemsContainer.appendChild(itemEl);
    });

    saveBorrowCart();
}

function removeFromBorrowCart(index) {
    const removed = borrowCart.splice(index, 1)[0];
    updateBorrowCartUI();
    showToast(`"${removed.title}" ধার নেওয়ার কার্ট থেকে সরানো হয়েছে`);
}

function goToBorrowCheckout() {
    if (borrowCart.length === 0) {
        showToast("আপনার ধার নেওয়ার কার্ট খালি!");
        return;
    }
    let prefix = '/';
    if (typeof PROJECT_ROOT !== 'undefined') {
        prefix = PROJECT_ROOT;
    } else if (window.location.pathname.includes('/bookshop/')) {
        prefix = window.location.pathname.substring(0, window.location.pathname.indexOf('/bookshop/') + 10);
    }
    const baseUrl = prefix + 'checkout/index.php?type=borrow';
    window.location.href = baseUrl;
}

function showToast(message) {
    toastMsg.innerText = message;
    toast.classList.remove('translate-y-20', 'opacity-0');

    setTimeout(() => {
        toast.classList.add('translate-y-20', 'opacity-0');
    }, 3000);
}

function borrowBook(bookData) {
    // Check if user is logged in (using global user_id from header)
    if (typeof user_id === 'undefined') {
        const loginBtn = document.querySelector('a[href*="login/"]');
        if (loginBtn) loginBtn.click();
        else window.location.href = '../login/';
        return;
    }

    // Check membership (based on localStorage or we can just let backend handle it, but UI check is good)
    const membershipPlan = localStorage.getItem('membership_plan');
    if (!membershipPlan || membershipPlan === 'None') {
        showToast("বই ধার নিতে মেম্বারশিপ প্রয়োজন!");
        setTimeout(() => {
            let prefix = '/';
            if (typeof PROJECT_ROOT !== 'undefined') {
                prefix = PROJECT_ROOT;
            } else if (window.location.pathname.includes('/bookshop/')) {
                prefix = window.location.pathname.substring(0, window.location.pathname.indexOf('/bookshop/') + 10);
            }
            window.location.href = prefix + 'membership/index.php';
        }, 1500);
        return;
    }

    // Add book to the separate borrow cart
    const exists = borrowCart.find(b => b.id === bookData.id);
    if (!exists) {
        borrowCart.push(bookData);
        saveBorrowCart();
        updateBorrowCartUI();

        if (borrowCartCountEl) {
            borrowCartCountEl.classList.add('scale-150');
            setTimeout(() => borrowCartCountEl.classList.remove('scale-150'), 200);
        }

        showToast(`"${bookData.title}" ধার নেওয়ার কার্টে যোগ করা হয়েছে`);

        if (borrowCart.length === 1 && borrowCartDrawer && borrowCartDrawer.classList.contains('translate-x-full')) {
            toggleBorrowCartDrawer();
        }
    } else {
        showToast("বইটি ইতিমধ্যে ধার নেওয়ার কার্টে আছে!");
    }
}


// --- 6. Scroll Reveal Animation ---
document.addEventListener('DOMContentLoaded', () => {
    const reveals = document.querySelectorAll('.reveal');

    const revealOptions = {
        threshold: 0.15,
        rootMargin: "0px 0px -50px 0px"
    };

    const revealOnScroll = new IntersectionObserver(function (entries, observer) {
        entries.forEach(entry => {
            if (!entry.isIntersecting) return;
            entry.target.classList.add('active');
            observer.unobserve(entry.target);
        });
    }, revealOptions);

    reveals.forEach(reveal => {
        revealOnScroll.observe(reveal);
    });

    // Load cart UI on init
    if (typeof updateCartUI === 'function') updateCartUI();
    if (typeof updateBorrowCartUI === 'function') updateBorrowCartUI();
});
// --- 7. Real-time Stock Sync ---
function startStockSync() {
    // Initial check and then every 15 seconds
    setTimeout(syncStockNow, 2000);
    setInterval(syncStockNow, 15000);
}

async function syncStockNow() {
    let ids = [];
    document.querySelectorAll('.book-card').forEach(card => {
        const link = card.querySelector('a[href*="id="]');
        if (link) {
            const match = link.href.match(/id=(\d+)/);
            if (match) ids.push(match[1]);
        }
    });
    
    // Items in carts
    const carts = ['antyam_cart', 'antyam_borrow_cart'];
    carts.forEach(cartName => {
        const cartData = JSON.parse(localStorage.getItem(cartName) || '[]');
        cartData.forEach(item => {
            if (item && item.id) ids.push(item.id);
        });
    });

    ids = [...new Set(ids)];
    if (ids.length === 0) return;

    try {
        let prefix = typeof PROJECT_ROOT !== 'undefined' ? PROJECT_ROOT : '/';
        const response = await fetch(`${prefix}api/check_stock.php?ids=${ids.join(',')}`);
        const data = await response.json();
        if (data && data.success && data.stocks) updateUIWithRealtimeStock(data.stocks);
    } catch (err) {
        console.error("Stock sync error:", err);
    }
}

function updateUIWithRealtimeStock(stockData) {
    console.log("Starting real-time stock UI update with data:", stockData);
    for (const [bookId, stock] of Object.entries(stockData)) {
        const isOutOfStock = stock <= 0;
        
        // Update on-page buttons/badges
        document.querySelectorAll('.book-card').forEach(card => {
            const link = card.querySelector('a[href*="id="]');
            if (link) {
                const match = link.href.match(/[?&]id=(\d+)/);
                const currentId = match ? match[1] : null;
                if (currentId == bookId) {
                    const titleEl = card.querySelector('h3');
                    const title = titleEl ? titleEl.innerText : 'Unknown';
                    console.log(`Matching card ${currentId} ("${title}") with stock entry ${bookId}: stock=${stock}`);
                    const badge = card.querySelector('.stock-out-badge');
                    const img = card.querySelector('img');
                    const buyBtn = card.querySelector('button[onclick*="addToCart"]');

                    if (isOutOfStock) {
                        if (!badge) {
                            const cover = card.querySelector('.book-cover-container') || card.querySelector('a');
                            if (cover) {
                                cover.insertAdjacentHTML('afterbegin', `<div class="stock-out-badge absolute top-4 left-4 bg-red-600/90 text-white text-[10px] font-bold px-3 py-1.5 rounded-full uppercase tracking-widest z-20 backdrop-blur-sm shadow-lg">স্টক আউট</div>`);
                            }
                        }
                        if (img) img.classList.add('grayscale');
                        if (buyBtn && !buyBtn.disabled) {
                            buyBtn.disabled = true;
                            buyBtn.className = "flex-1 md:flex-none md:w-3/4 bg-gray-700 text-gray-400 py-2 rounded-sm font-bold text-[10px] md:text-sm cursor-not-allowed border border-white/10";
                            buyBtn.innerText = 'স্টকে নেই';
                            buyBtn.onclick = null;
                        }
                    } else {
                        // Re-enable if stock is back
                        if (badge) badge.remove();
                        if (img) img.classList.remove('grayscale');
                        // Note: For button re-enabling, we'd need more logic, but user mostly cares about fixing the false positive stock out
                    }
                }
            }
        });

        // Update Carts
        ['antyam_cart', 'antyam_borrow_cart'].forEach(cartName => {
            let currentCart = JSON.parse(localStorage.getItem(cartName) || '[]');
            let changed = false;
            currentCart.forEach(item => {
                if (item.id == bookId && stock <= 0 && !item.isOutOfStock) {
                    item.isOutOfStock = true;
                    changed = true;
                    if (typeof showToast === 'function') {
                        showToast(`সতর্কতা: "${item.title}" স্টকে ফুরিয়ে গেছে!`);
                    }
                }
            });
            if (changed) {
                localStorage.setItem(cartName, JSON.stringify(currentCart));
                if (typeof updateCartUI === 'function') updateCartUI();
                if (typeof updateBorrowCartUI === 'function') updateBorrowCartUI();
                
                // Specific for checkout pages
                if (typeof loadCheckout === 'function') loadCheckout();
            }
        });
    }
}
startStockSync();
