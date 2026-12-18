<?php
/**
 * Ontomeel Product Core
 *
 * Shared rules for adding books and other products (non-book inventory items),
 * plus the CSV bulk import and CSV templates.
 *
 * IMPORTANT: An identical copy of this file lives in both projects:
 *   - ontomeel.com/includes/product_core.php        (website admin)
 *   - pos-ontomeel/api/shared/product_core.php       (POS)
 * Change both copies together so admin and POS keep the same fields and rules.
 *
 * Compatible with PHP 7.4+.
 */

if (defined('ONTOMEEL_PRODUCT_CORE')) {
    return;
}
define('ONTOMEEL_PRODUCT_CORE', '1.0.0');

/* -------------------------------------------------------------------------
 * Messages (bn = Bangla for website admin, en = English for POS)
 * ---------------------------------------------------------------------- */

function pc_msg($key, $lang = 'bn', array $p = [])
{
    static $m = [
        'title_required'      => ['bn' => 'বইয়ের নাম (বাংলা) আবশ্যক।', 'en' => 'Title (Bangla) is required.'],
        'title_en_required'   => ['bn' => 'বইয়ের ইংরেজি নাম আবশ্যক।', 'en' => 'Title (English) is required.'],
        'author_required'     => ['bn' => 'লেখকের নাম (বাংলা) আবশ্যক।', 'en' => 'Author (Bangla) is required.'],
        'author_en_required'  => ['bn' => 'লেখকের ইংরেজি নাম আবশ্যক।', 'en' => 'Author (English) is required.'],
        'isbn_required'       => ['bn' => 'বইয়ের আইএসবিএন (ISBN) নম্বর দেওয়া আবশ্যক।', 'en' => 'ISBN is required.'],
        'category_required'   => ['bn' => 'ক্যাটাগরি সিলেক্ট করুন।', 'en' => 'Please select a category.'],
        'book_category_wrong' => ['bn' => 'বইয়ের জন্য "Books" বা তার সাব-ক্যাটাগরি সিলেক্ট করুন।', 'en' => 'For a book, select "Books" or one of its sub-categories.'],
        'item_category_wrong' => ['bn' => 'অন্যান্য প্রোডাক্টের জন্য বই-ছাড়া অন্য ক্যাটাগরি সিলেক্ট করুন।', 'en' => 'For a non-book product, select a category outside "Books".'],
        'sell_price_required' => ['bn' => 'বিক্রয় মূল্য (MRP) অবশ্যই ০ এর চেয়ে বেশি হতে হবে।', 'en' => 'Sell price (MRP) must be greater than 0.'],
        'negative'            => ['bn' => 'কোনো মূল্য বা স্টকের মান ঋণাত্মক (নেগেটিভ) হতে পারবে না।', 'en' => 'Prices and stock cannot be negative.'],
        'discount_too_high'   => ['bn' => 'ছাড়ের পর বিক্রয় মূল্য (৳{discount}) মুদ্রিত দামের (৳{sell}) চেয়ে বেশি হতে পারবে না। ছাড় না দিতে চাইলে ঘরটি খালি রাখুন।', 'en' => 'Discount price (৳{discount}) cannot be higher than sell price (৳{sell}). Leave it empty for no discount.'],
        'isbn_dup'            => ['bn' => 'এই ISBN ({isbn}) ইতোমধ্যে অন্য বইয়ে আছে: \'{title}\' (#{id})।', 'en' => 'ISBN {isbn} is already used by \'{title}\' (#{id}).'],
        'title_dup'           => ['bn' => 'এই নাম ও লেখকের বই ইতোমধ্যে আছে: \'{title}\' - {author} (#{id})।', 'en' => 'A book with this title and author already exists: \'{title}\' - {author} (#{id}).'],
        'name_required'       => ['bn' => 'প্রোডাক্টের নাম দেওয়া আবশ্যক।', 'en' => 'Product name is required.'],
        'barcode_dup'         => ['bn' => 'এই বারকোড ({barcode}) ইতোমধ্যে অন্য প্রোডাক্টে আছে: \'{title}\' (#{id})।', 'en' => 'Barcode {barcode} is already used by \'{title}\' (#{id}).'],
        'not_found'           => ['bn' => 'প্রোডাক্টটি পাওয়া যায়নি।', 'en' => 'Item not found.'],
        'image_dir'           => ['bn' => 'ছবি সংরক্ষণের ফোল্ডারে লেখা যাচ্ছে না: {dir}', 'en' => 'Cannot write to the image folder: {dir}'],
        'book_added'          => ['bn' => 'বইটি সফলভাবে যোগ করা হয়েছে।', 'en' => 'Book added.'],
        'book_updated'        => ['bn' => 'বইটির তথ্য সফলভাবে আপডেট করা হয়েছে।', 'en' => 'Book updated.'],
        'item_added'          => ['bn' => 'নতুন প্রোডাক্ট সফলভাবে যোগ করা হয়েছে।', 'en' => 'Product added.'],
        'item_updated'        => ['bn' => 'প্রোডাক্টের তথ্য সফলভাবে আপডেট করা হয়েছে।', 'en' => 'Product updated.'],
        'supplier_not_found'  => ['bn' => 'নির্বাচিত সাপ্লায়ার পাওয়া যায়নি। তালিকা থেকে আবার বাছাই করুন।', 'en' => 'Selected supplier not found. Please pick again from the list.'],
        'supplier_name_req'   => ['bn' => 'সাপ্লায়ারের নাম দিন।', 'en' => 'Supplier name is required.'],
        'row_supplier_unlinked' => ['bn' => 'সাপ্লায়ার "{name}" তালিকায় নেই, শুধু নাম হিসেবে রাখা হয়েছে (লিংক হয়নি)।', 'en' => 'supplier "{name}" is not in the supplier list. Saved as text only (not linked).'],
        // CSV import
        'csv_open'            => ['bn' => 'CSV ফাইলটি পড়া সম্ভব হয়নি।', 'en' => 'Could not read the CSV file.'],
        'csv_empty'           => ['bn' => 'CSV ফাইলটিতে কোনো হেডার পাওয়া যায়নি।', 'en' => 'The CSV file has no header row.'],
        'csv_headers_books'   => ['bn' => 'এটি বইয়ের CSV নয়। "title" ও "author" কলাম আবশ্যক। "বই" টেমপ্লেট ডাউনলোড করে ব্যবহার করুন।', 'en' => 'This is not a books CSV. Columns "title" and "author" are required. Use the Books template.'],
        'csv_headers_items'   => ['bn' => 'এটি অন্যান্য প্রোডাক্টের CSV নয়। "name" কলাম আবশ্যক। "অন্যান্য প্রোডাক্ট" টেমপ্লেট ডাউনলোড করে ব্যবহার করুন।', 'en' => 'This is not a products CSV. Column "name" is required. Use the Other Products template.'],
        'row'                 => ['bn' => 'সারি #{row}', 'en' => 'Row {row}'],
        'row_skip_file_dup'   => ['bn' => 'একই ফাইলে আগের সারি #{prev} এর ডুপ্লিকেট। বাদ দেওয়া হয়েছে।', 'en' => 'duplicate of row {prev} in this file. Skipped.'],
        'row_db_error'        => ['bn' => 'ডাটাবেজ ত্রুটি - {err}', 'en' => 'database error - {err}'],
        'row_cat_fallback'    => ['bn' => 'ক্যাটাগরি "{cat}" বইয়ের ক্যাটাগরি নয় বা পাওয়া যায়নি, "Books" এ রাখা হয়েছে।', 'en' => 'category "{cat}" is not a book category or was not found. Saved under "Books".'],
        'row_item_cat_new'    => ['bn' => 'নতুন ক্যাটাগরি "{cat}" তৈরি করা হয়েছে।', 'en' => 'new category "{cat}" created.'],
        'import_done_books'   => ['bn' => '{n} টি বই সফলভাবে ইম্পোর্ট হয়েছে।', 'en' => '{n} books imported.'],
        'import_done_items'   => ['bn' => '{n} টি প্রোডাক্ট সফলভাবে ইম্পোর্ট হয়েছে।', 'en' => '{n} products imported.'],
        'import_skipped'      => ['bn' => ' ({n} টি সারি ডুপ্লিকেট/ত্রুটির কারণে বাদ পড়েছে)', 'en' => ' ({n} rows skipped: duplicate or error)'],
    ];
    $text = isset($m[$key][$lang]) ? $m[$key][$lang] : (isset($m[$key]['en']) ? $m[$key]['en'] : $key);
    foreach ($p as $k => $v) {
        $text = str_replace('{' . $k . '}', (string)$v, $text);
    }
    return $text;
}

/* -------------------------------------------------------------------------
 * Small helpers
 * ---------------------------------------------------------------------- */

/** Convert Bangla digits to English and strip currency symbols, commas and spaces. */
function pc_num($str)
{
    if ($str === null || $str === '') {
        return '';
    }
    $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return trim(str_replace(['৳', '$', ',', ' '], '', str_replace($bn, $en, (string)$str)));
}

/** Convert Bangla digits only (keeps dashes etc.). Used for ISBN / barcode. */
function pc_digits($str)
{
    $bn = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    return trim(str_replace($bn, $en, (string)$str));
}

function pc_bool($val, $default = 0)
{
    if ($val === null || $val === '') {
        return $default;
    }
    if (is_bool($val) || is_int($val)) {
        return $val ? 1 : 0;
    }
    $v = mb_strtolower(trim((string)$val));
    return in_array($v, ['1', 'yes', 'y', 'true', 'on', 'হ্যাঁ', 'হ্যা'], true) ? 1 : 0;
}

function pc_str($val)
{
    $v = trim((string)($val ?? ''));
    return $v === '' ? null : $v;
}

function pc_book_slug($pdo, $title_en, $title, $book_id = null)
{
    $base = trim((string)$title_en) !== '' ? trim((string)$title_en) : trim((string)$title);
    $base = preg_replace('/[^\p{L}\p{N}]+/u', '-', $base);
    $base = strtolower(trim(preg_replace('/-+/', '-', $base), '-'));
    if ($base === '') {
        $base = 'book-' . ($book_id ?: time());
    }
    $base = mb_substr($base, 0, 200);
    $slug = $base;
    $n = 1;
    while (true) {
        if ($book_id) {
            $st = $pdo->prepare('SELECT id FROM books WHERE slug = ? AND id != ? LIMIT 1');
            $st->execute([$slug, $book_id]);
        } else {
            $st = $pdo->prepare('SELECT id FROM books WHERE slug = ? LIMIT 1');
            $st->execute([$slug]);
        }
        if (!$st->fetch()) {
            return $slug;
        }
        $n++;
        $slug = $base . '-' . $n;
    }
}

function pc_item_base_slug($name)
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string)$name), '-'));
    return substr($s === '' ? 'item' : $s, 0, 200);
}

/* -------------------------------------------------------------------------
 * Categories
 * ---------------------------------------------------------------------- */

/**
 * All categories as a tree-ordered flat list. Each row gets:
 *   depth   (0 = root)
 *   is_book (1 when the category is "Books" or any descendant of it)
 */
function pc_categories($pdo, $refresh = false)
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $hasParent = true;
    try {
        $rows = $pdo->query('SELECT id, name, slug, parent_id FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $hasParent = false;
        $rows = $pdo->query('SELECT id, name, slug FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
    }

    $byId = [];
    $children = [];
    foreach ($rows as $r) {
        $r['id'] = (int)$r['id'];
        $r['parent_id'] = $hasParent && !empty($r['parent_id']) ? (int)$r['parent_id'] : null;
        $byId[$r['id']] = $r;
    }
    foreach ($byId as $id => $r) {
        $pid = ($r['parent_id'] && isset($byId[$r['parent_id']])) ? $r['parent_id'] : 0;
        $children[$pid][] = $id;
    }

    $out = [];
    $walk = function ($pid, $depth, $isBook) use (&$walk, &$out, $byId, $children) {
        if (empty($children[$pid])) {
            return;
        }
        foreach ($children[$pid] as $id) {
            $r = $byId[$id];
            $book = $isBook || pc_is_books_root($r);
            $r['depth'] = $depth;
            $r['is_book'] = $book ? 1 : 0;
            $out[] = $r;
            if ($depth < 10) {
                $walk($id, $depth + 1, $book);
            }
        }
    };
    $walk(0, 0, false);
    $cache = $out;
    return $out;
}

function pc_is_books_root(array $cat)
{
    $n = strtolower(trim((string)($cat['name'] ?? '')));
    $s = strtolower(trim((string)($cat['slug'] ?? '')));
    return in_array($n, ['books', 'book'], true) || in_array($s, ['books', 'book'], true);
}

/** Id of the "Books" root category (created when missing). */
function pc_books_category_id($pdo)
{
    foreach (pc_categories($pdo) as $c) {
        if (pc_is_books_root($c)) {
            return (int)$c['id'];
        }
    }
    $pdo->prepare('INSERT INTO categories (name, slug) VALUES (?, ?)')->execute(['Books', 'books']);
    $id = (int)$pdo->lastInsertId();
    pc_categories($pdo, true);
    return $id;
}

/** Look up a category by id, name or slug. Returns the row (with is_book) or null. */
function pc_find_category($pdo, $input)
{
    $input = trim((string)$input);
    if ($input === '') {
        return null;
    }
    $needle = mb_strtolower($input);
    foreach (pc_categories($pdo) as $c) {
        if ((string)$c['id'] === $input
            || mb_strtolower($c['name']) === $needle
            || mb_strtolower((string)$c['slug']) === $needle) {
            return $c;
        }
    }
    return null;
}

/** Create a category by name (root level). Returns its id. */
function pc_create_category($pdo, $name)
{
    $existing = pc_find_category($pdo, $name);
    if ($existing) {
        return (int)$existing['id'];
    }
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
    $slug = $slug === '' ? 'category-' . uniqid() : $slug . '-' . substr(uniqid(), -4);
    $pdo->prepare('INSERT INTO categories (name, slug) VALUES (?, ?)')->execute([$name, $slug]);
    $id = (int)$pdo->lastInsertId();
    pc_categories($pdo, true);
    return $id;
}

/* -------------------------------------------------------------------------
 * Suppliers
 *   suppliers.id is the link. books.supplier_id / inventory_items.supplier_id
 *   point to it; supplier_name is kept as a readable copy of suppliers.name.
 * ---------------------------------------------------------------------- */

/**
 * Make sure books.supplier_id exists. When it is first added, link existing
 * books and products whose supplier_name exactly matches a supplier name
 * (case and outer spaces ignored). Nothing else is changed.
 */
function pc_ensure_supplier_schema($pdo)
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $has = $pdo->query("SHOW COLUMNS FROM books LIKE 'supplier_id'")->fetch();
    if ($has) {
        return;
    }
    $pdo->exec('ALTER TABLE books ADD COLUMN supplier_id INT(11) NULL DEFAULT NULL AFTER supplier_name, ADD INDEX idx_books_supplier_id (supplier_id)');
    pc_link_suppliers_by_name($pdo);
}

/** Link rows that have no supplier_id but an exact supplier name match. Returns rows linked. */
function pc_link_suppliers_by_name($pdo)
{
    $n = 0;
    foreach (['books', 'inventory_items'] as $t) {
        $n += $pdo->exec("UPDATE {$t} x JOIN suppliers s
                ON LOWER(TRIM(s.name)) COLLATE utf8mb4_unicode_ci = LOWER(TRIM(x.supplier_name)) COLLATE utf8mb4_unicode_ci
            SET x.supplier_id = s.id
            WHERE x.supplier_id IS NULL AND x.supplier_name IS NOT NULL AND x.supplier_name <> ''");
    }
    return $n;
}

/** All suppliers for pickers: id, name, contact. */
function pc_suppliers($pdo)
{
    return $pdo->query('SELECT id, name, contact FROM suppliers ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
}

function pc_find_supplier_by_name($pdo, $name)
{
    $name = trim((string)$name);
    if ($name === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT id, name, contact FROM suppliers WHERE LOWER(TRIM(name)) = LOWER(?) ORDER BY id ASC LIMIT 1');
    $st->execute([$name]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Create a supplier, or return the existing one with the same name. */
function pc_supplier_create($pdo, $name, $contact = '', $lang = 'bn')
{
    $name = trim(preg_replace('/\s+/u', ' ', (string)$name));
    if ($name === '') {
        throw new Exception(pc_msg('supplier_name_req', $lang));
    }
    $existing = pc_find_supplier_by_name($pdo, $name);
    if ($existing) {
        return $existing;
    }
    $contact = trim((string)$contact);
    $pdo->prepare('INSERT INTO suppliers (name, contact) VALUES (?, ?)')->execute([$name, $contact !== '' ? $contact : null]);
    return ['id' => (int)$pdo->lastInsertId(), 'name' => $name, 'contact' => $contact];
}

/**
 * Resolve supplier input to [supplier_id|null, supplier_name|null, contact|null].
 * supplier_id wins (must exist). Otherwise the name is matched to the supplier list;
 * an unknown name is kept as text only (id null).
 */
function pc_supplier_resolve($pdo, $id, $name, $lang = 'bn')
{
    $id = (int)$id;
    if ($id > 0) {
        $st = $pdo->prepare('SELECT id, name, contact FROM suppliers WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new Exception(pc_msg('supplier_not_found', $lang));
        }
        return [(int)$row['id'], $row['name'], $row['contact']];
    }
    $name = pc_str($name);
    if ($name === null) {
        return [null, null, null];
    }
    $row = pc_find_supplier_by_name($pdo, $name);
    return $row ? [(int)$row['id'], $row['name'], $row['contact']] : [null, $name, null];
}

/* -------------------------------------------------------------------------
 * Images
 * ---------------------------------------------------------------------- */

function pc_ensure_dir($dir, $lang = 'bn')
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new Exception(pc_msg('image_dir', $lang, ['dir' => $dir]));
    }
}

/** Resize (max 1600px) and save image bytes as WebP. Falls back to original bytes. */
function pc_save_image_bytes($data, $target_dir, $prefix, $fallback_ext = 'jpg')
{
    $name = time() . '_' . $prefix . '_' . bin2hex(random_bytes(6));
    if (function_exists('imagewebp')) {
        $src = @imagecreatefromstring($data);
        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $nw = $w;
            $nh = $h;
            if ($w > 1600 || $h > 1600) {
                $r = min(1600 / $w, 1600 / $h);
                $nw = max(1, (int)round($w * $r));
                $nh = max(1, (int)round($h * $r));
            }
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 255, 255, 255, 127));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $ok = @imagewebp($dst, $target_dir . $name . '.webp', 82);
            if ($ok) {
                return $name . '.webp';
            }
        }
    }
    $ext = in_array($fallback_ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $fallback_ext : 'jpg';
    return @file_put_contents($target_dir . $name . '.' . $ext, $data) ? $name . '.' . $ext : null;
}

/** Save an uploaded file ($_FILES[$key]) as WebP. Returns file name or null. */
function pc_upload_image($key, $target_dir, $prefix)
{
    if (!isset($_FILES[$key]) || $_FILES[$key]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$key]['tmp_name'];
    if (!is_uploaded_file($tmp) || !@getimagesize($tmp)) {
        return null;
    }
    $data = file_get_contents($tmp);

    // Respect EXIF orientation for JPEG photos taken on phones
    if (function_exists('exif_read_data') && function_exists('imagewebp')) {
        $exif = @exif_read_data($tmp);
        $deg = ['3' => 180, '6' => -90, '8' => 90];
        if (!empty($exif['Orientation']) && isset($deg[(string)$exif['Orientation']])) {
            $img = @imagecreatefromstring($data);
            if ($img) {
                $img = imagerotate($img, $deg[(string)$exif['Orientation']], 0);
                ob_start();
                imagejpeg($img, null, 95);
                $data = ob_get_clean();
            }
        }
    }
    $ext = strtolower(pathinfo($_FILES[$key]['name'], PATHINFO_EXTENSION));
    return pc_save_image_bytes($data, $target_dir, $prefix, $ext);
}

/** Image column from CSV: an existing file name in the folder, or an http(s) URL to download. */
function pc_fetch_image($url_or_name, $target_dir, $prefix)
{
    $v = trim((string)$url_or_name);
    if ($v === '') {
        return null;
    }
    if (stripos($v, 'http://') !== 0 && stripos($v, 'https://') !== 0) {
        $base = basename($v);
        return file_exists($target_dir . $base) ? $base : null;
    }
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($v);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; OntomeelImporter/1.0)',
    ]);
    $data = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    if (!$data || $code < 200 || $code >= 300 || strlen($data) > 15 * 1024 * 1024 || !@getimagesizefromstring($data)) {
        return null;
    }
    $ext = strpos($type, 'png') !== false ? 'png' : (strpos($type, 'webp') !== false ? 'webp' : (strpos($type, 'gif') !== false ? 'gif' : 'jpg'));
    return pc_save_image_bytes($data, $target_dir, $prefix, $ext);
}

function pc_delete_image($target_dir, $name)
{
    if (!empty($name) && stripos($name, 'http') !== 0) {
        $path = $target_dir . basename($name);
        if (file_exists($path)) {
            @unlink($path);
        }
    }
}

/* -------------------------------------------------------------------------
 * Books
 * ---------------------------------------------------------------------- */

/**
 * Normalise and validate book input (same rules in admin, POS and CSV).
 * $in uses the form field names. Throws Exception with a user message.
 */
function pc_book_validate($pdo, array $in, $book_id = 0, $lang = 'bn')
{
    $b = [
        'title'            => trim((string)($in['title'] ?? '')),
        'title_en'         => trim((string)($in['title_en'] ?? '')),
        'subtitle'         => pc_str($in['subtitle'] ?? ''),
        'description'      => pc_str($in['description'] ?? ''),
        'genre'            => pc_str($in['genre'] ?? ''),
        'language'         => pc_str($in['language'] ?? '') ?: 'Bengali',
        'author'           => trim((string)($in['author'] ?? '')),
        'author_en'        => trim((string)($in['author_en'] ?? '')),
        'co_author'        => pc_str($in['co_author'] ?? ''),
        'publisher'        => pc_str($in['publisher'] ?? ''),
        'publish_year'     => pc_str(substr(pc_num($in['publish_year'] ?? ''), 0, 4)),
        'edition'          => pc_str($in['edition'] ?? ''),
        'isbn'             => pc_digits($in['isbn'] ?? ''),
        'format'           => ucfirst(strtolower(trim((string)($in['format'] ?? '')))),
        'page_count'       => (int)pc_num($in['page_count'] ?? 0),
        'book_condition'   => ucfirst(strtolower(trim((string)($in['book_condition'] ?? '')))),
        'shelf_location'   => pc_str($in['shelf_location'] ?? ''),
        'rack_number'      => pc_str($in['rack_number'] ?? ''),
        'stock_qty'        => (int)pc_num(($in['stock_qty'] ?? '') === '' ? 0 : $in['stock_qty']),
        'min_stock_level'  => ($in['min_stock_level'] ?? '') === '' ? 2 : (int)pc_num($in['min_stock_level']),
        'is_borrowable'    => pc_bool($in['is_borrowable'] ?? null, 0),
        'is_suggested'     => pc_bool($in['is_suggested'] ?? null, 0),
        'website'          => pc_bool($in['website'] ?? null, 0),
        'purchase_price'   => (float)(pc_num($in['purchase_price'] ?? '') ?: 0),
        'sell_price'       => (float)(pc_num($in['sell_price'] ?? '') ?: 0),
        'discount_price'   => (float)(pc_num($in['discount_price'] ?? '') ?: 0),
        'supplier_name'    => pc_str($in['supplier_name'] ?? ''),
        'supplier_contact' => pc_str($in['supplier_contact'] ?? ''),
    ];
    if ($b['format'] === 'E-book' || strtolower($b['format']) === 'ebook') {
        $b['format'] = 'E-book';
    }
    if (!in_array($b['format'], ['Paperback', 'Hardcover', 'E-book'], true)) {
        $b['format'] = 'Paperback';
    }
    if (!in_array($b['book_condition'], ['New', 'Used', 'Damaged'], true)) {
        $b['book_condition'] = 'New';
    }

    if ($b['title'] === '') throw new Exception(pc_msg('title_required', $lang));
    if ($b['title_en'] === '') throw new Exception(pc_msg('title_en_required', $lang));
    if ($b['author'] === '') throw new Exception(pc_msg('author_required', $lang));
    if ($b['author_en'] === '') throw new Exception(pc_msg('author_en_required', $lang));
    if ($b['isbn'] === '') throw new Exception(pc_msg('isbn_required', $lang));
    if ($b['sell_price'] <= 0) throw new Exception(pc_msg('sell_price_required', $lang));
    if ($b['discount_price'] < 0 || $b['purchase_price'] < 0 || $b['stock_qty'] < 0 || $b['min_stock_level'] < 0) {
        throw new Exception(pc_msg('negative', $lang));
    }
    if ($b['discount_price'] == $b['sell_price']) {
        $b['discount_price'] = 0;
    } elseif ($b['discount_price'] > $b['sell_price']) {
        throw new Exception(pc_msg('discount_too_high', $lang, ['discount' => $b['discount_price'], 'sell' => $b['sell_price']]));
    }

    // Category must be "Books" or a sub-category of it
    $cat = pc_find_category($pdo, $in['category_id'] ?? '');
    if (!$cat) throw new Exception(pc_msg('category_required', $lang));
    if (!$cat['is_book']) throw new Exception(pc_msg('book_category_wrong', $lang));
    $b['category_id'] = (int)$cat['id'];

    list($b['supplier_id'], $b['supplier_name'], $supContact) = pc_supplier_resolve($pdo, $in['supplier_id'] ?? 0, $in['supplier_name'] ?? '', $lang);
    if ($b['supplier_contact'] === null && $b['supplier_id'] && pc_str($supContact) !== null) {
        $b['supplier_contact'] = pc_str($supContact);
    }

    pc_book_check_duplicates($pdo, $b['isbn'], $b['title'], $b['author'], $book_id, $lang);
    return $b;
}

function pc_book_check_duplicates($pdo, $isbn, $title, $author, $book_id = 0, $lang = 'bn')
{
    $clean = preg_replace('/[^A-Za-z0-9]/', '', $isbn);
    $st = $pdo->prepare("SELECT id, title FROM books WHERE (isbn = ? OR REPLACE(REPLACE(REPLACE(isbn, '-', ''), ' ', ''), '_', '') = ?) AND id != ? AND is_active = 1 LIMIT 1");
    $st->execute([$isbn, $clean, (int)$book_id]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        throw new Exception(pc_msg('isbn_dup', $lang, ['isbn' => $isbn, 'title' => $row['title'], 'id' => $row['id']]));
    }
    $st = $pdo->prepare('SELECT id, title, author FROM books WHERE title = ? AND author = ? AND id != ? AND is_active = 1 LIMIT 1');
    $st->execute([$title, $author, (int)$book_id]);
    if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        throw new Exception(pc_msg('title_dup', $lang, ['title' => $row['title'], 'author' => $row['author'], 'id' => $row['id']]));
    }
}

/**
 * Insert or update a book. $images = ['cover_image' => name|null, 'photo_2' => ..., 'photo_3' => ...]
 * (only non-null images are written). Returns the book id.
 */
function pc_book_save($pdo, array $b, $book_id = 0, array $images = [])
{
    $cols = ['title', 'title_en', 'subtitle', 'description', 'category_id', 'genre', 'language',
        'author', 'author_en', 'co_author', 'publisher', 'publish_year', 'edition', 'isbn',
        'format', 'page_count', 'book_condition', 'shelf_location', 'rack_number',
        'stock_qty', 'min_stock_level', 'is_borrowable', 'is_suggested', 'website',
        'purchase_price', 'sell_price', 'discount_price', 'supplier_id', 'supplier_name', 'supplier_contact'];
    pc_ensure_supplier_schema($pdo);
    $vals = [];
    foreach ($cols as $c) {
        $vals[] = $b[$c];
    }
    $cols[] = 'slug';
    $vals[] = pc_book_slug($pdo, $b['title_en'], $b['title'], $book_id ?: null);
    foreach (['cover_image', 'photo_2', 'photo_3'] as $img) {
        if (!empty($images[$img])) {
            $cols[] = $img;
            $vals[] = $images[$img];
        }
    }

    if ($book_id > 0) {
        $sql = 'UPDATE books SET ' . implode('=?, ', $cols) . '=? WHERE id = ?';
        $vals[] = (int)$book_id;
        $pdo->prepare($sql)->execute($vals);
        return (int)$book_id;
    }
    $cols[] = 'item_type';
    $vals[] = 'Book';
    $sql = 'INSERT INTO books (' . implode(', ', $cols) . ', is_active, created_at) VALUES ('
        . rtrim(str_repeat('?, ', count($cols)), ', ') . ', 1, NOW())';
    $pdo->prepare($sql)->execute($vals);
    return (int)$pdo->lastInsertId();
}

/* -------------------------------------------------------------------------
 * Other products (inventory_items)
 * ---------------------------------------------------------------------- */

function pc_item_validate($pdo, array $in, $item_id = 0, $lang = 'bn')
{
    $i = [
        'item_name'     => trim((string)($in['item_name'] ?? $in['title'] ?? $in['name'] ?? '')),
        'description'   => pc_str($in['description'] ?? ''),
        'sell_price'    => (float)(pc_num($in['sell_price'] ?? '') ?: 0),
        'unit_cost'     => (float)(pc_num($in['unit_cost'] ?? $in['purchase_price'] ?? '') ?: 0),
        'quantity'      => (int)pc_num(($in['quantity'] ?? $in['stock_qty'] ?? '') ?: 0),
        'supplier_name' => pc_str($in['supplier_name'] ?? ''),
        'barcode'       => pc_str(pc_digits($in['barcode'] ?? $in['isbn'] ?? '')),
        'website'       => pc_bool($in['website'] ?? null, 0),
        'item_type'     => null,
        'supplier_id'   => null,
    ];
    if ($i['item_name'] === '') throw new Exception(pc_msg('name_required', $lang));
    if ($i['sell_price'] <= 0) throw new Exception(pc_msg('sell_price_required', $lang));
    if ($i['unit_cost'] < 0 || $i['quantity'] < 0) throw new Exception(pc_msg('negative', $lang));

    $catInput = $in['category_id'] ?? $in['item_type'] ?? '';
    if (trim((string)$catInput) !== '') {
        $cat = pc_find_category($pdo, $catInput);
        if (!$cat) throw new Exception(pc_msg('category_required', $lang));
        if ($cat['is_book']) throw new Exception(pc_msg('item_category_wrong', $lang));
        $i['item_type'] = (int)$cat['id'];
    }

    list($i['supplier_id'], $i['supplier_name']) = pc_supplier_resolve($pdo, $in['supplier_id'] ?? 0, $in['supplier_name'] ?? '', $lang);

    if ($i['barcode'] !== null) {
        $st = $pdo->prepare('SELECT id, item_name FROM inventory_items WHERE barcode = ? AND id != ? AND is_active = 1 LIMIT 1');
        $st->execute([$i['barcode'], (int)$item_id]);
        if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception(pc_msg('barcode_dup', $lang, ['barcode' => $i['barcode'], 'title' => $row['item_name'], 'id' => $row['id']]));
        }
    }
    return $i;
}

/** Insert or update an inventory item. Generates a barcode when empty. Returns the id. */
function pc_item_save($pdo, array $i, $item_id = 0, $cover_image = null)
{
    if ($i['barcode'] === null) {
        do {
            $code = date('ymd') . str_pad((string)mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
            $st = $pdo->prepare('SELECT id FROM inventory_items WHERE barcode = ? LIMIT 1');
            $st->execute([$code]);
        } while ($st->fetch());
        $i['barcode'] = $code;
    }
    $base = pc_item_base_slug($i['item_name']);
    $cols = ['item_name', 'description', 'item_type', 'sell_price', 'unit_cost', 'quantity', 'supplier_id', 'supplier_name', 'barcode', 'website'];
    $vals = [];
    foreach ($cols as $c) {
        $vals[] = $i[$c];
    }
    if ($cover_image) {
        $cols[] = 'cover_image';
        $vals[] = $cover_image;
    }

    if ($item_id > 0) {
        $cols[] = 'slug';
        $vals[] = $base . '-' . (int)$item_id;
        $vals[] = (int)$item_id;
        $pdo->prepare('UPDATE inventory_items SET ' . implode('=?, ', $cols) . '=? WHERE id = ?')->execute($vals);
        return (int)$item_id;
    }
    $cols[] = 'slug';
    $vals[] = $base . '-' . substr(uniqid(), -6);
    $pdo->prepare('INSERT INTO inventory_items (' . implode(', ', $cols) . ', is_active) VALUES ('
        . rtrim(str_repeat('?, ', count($cols)), ', ') . ', 1)')->execute($vals);
    $id = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE inventory_items SET slug = ? WHERE id = ?')->execute([$base . '-' . $id, $id]);
    return $id;
}

/* -------------------------------------------------------------------------
 * CSV templates (one template per product type, used by admin AND POS)
 * ---------------------------------------------------------------------- */

function pc_csv_headers($type)
{
    if ($type === 'items') {
        return ['name', 'category', 'barcode', 'sell_price', 'purchase_price', 'stock_qty',
            'supplier_name', 'description', 'website', 'cover_image_url'];
    }
    return ['title', 'title_en', 'subtitle', 'author', 'author_en', 'co_author', 'category', 'genre',
        'publisher', 'publish_year', 'edition', 'language', 'format', 'book_condition', 'isbn', 'page_count',
        'sell_price', 'discount_price', 'purchase_price', 'stock_qty', 'min_stock_level',
        'is_borrowable', 'is_suggested', 'website', 'shelf_location', 'rack_number',
        'supplier_name', 'supplier_contact', 'description', 'cover_image_url', 'photo_2_url', 'photo_3_url'];
}

function pc_csv_samples($type)
{
    if ($type === 'items') {
        return [
            ['ক্লাসিক নোটবুক A5', 'Stationery', '', '150', '90', '25', 'রহমান স্টেশনারি', '২০০ পৃষ্ঠার রুলড নোটবুক', '1', ''],
            ['কাঠের বুকমার্ক', 'Stationery', '8801234500012', '60', '30', '40', 'Craft House', 'হাতে তৈরি কাঠের বুকমার্ক', '0', ''],
        ];
    }
    return [
        ['চাঁদের পাহাড়', 'Chander Pahar', 'রোমাঞ্চকর আফ্রিকার অরণ্য অভিযান', 'বিভূতিভূষণ বন্দ্যোপাধ্যায়', 'Bibhutibhushan Bandyopadhyay', '',
            'Books', 'উপন্যাস ও অ্যাডভেঞ্চার', 'মিত্র ও ঘোষ পাবলিশার্স', '2024', 'বিশেষ সংস্করণ', 'Bengali', 'Hardcover', 'New',
            '9789849128456', '184', '480', '450', '340', '15', '2', '1', '0', '1', 'Shelf-A3', 'Rack-02',
            'মিত্র ও ঘোষ ডিস্ট্রিবিউশন', '01711000000', 'শঙ্কর নামক এক দুঃসাহসী বাঙালি তরুণের আফ্রিকার অরণ্যে অভিযানের কাহিনী।', '', '', ''],
        ['গীতাঞ্জলি', 'Gitanjali', 'নোবেল বিজয়ী কাব্যগ্রন্থ', 'রবীন্দ্রনাথ ঠাকুর', 'Rabindranath Tagore', '',
            'Books', 'কবিতা', 'বিশ্বভারতী গ্রন্থন বিভাগ', '2023', '১ম প্রকাশ', 'Bengali', 'Paperback', 'New',
            '9788172152437', '160', '400', '', '280', '20', '3', '1', '1', '1', 'Shelf-B1', 'Rack-01',
            'বিশ্বভারতী প্রেস', '01811000000', 'রবীন্দ্রনাথ ঠাকুরের নোবেল পুরস্কার বিজয়ী কাব্য সংকলন।', '', '', ''],
    ];
}

/** Stream a CSV template download (UTF-8 BOM so Excel shows Bangla) and exit. */
function pc_csv_template_download($type)
{
    $type = $type === 'items' ? 'items' : 'books';
    $file = 'ontomeel_' . ($type === 'items' ? 'products' : 'books') . '_template_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, pc_csv_headers($type), ',', '"', '\\');
    foreach (pc_csv_samples($type) as $row) {
        fputcsv($out, $row, ',', '"', '\\');
    }
    fclose($out);
    exit();
}

/* -------------------------------------------------------------------------
 * CSV import
 * ---------------------------------------------------------------------- */

/**
 * Import a CSV file of books ($type = 'books') or other products ($type = 'items').
 * Old column names are still accepted (see aliases below).
 * Returns ['success', 'message', 'imported_count', 'skipped_count', 'total_processed', 'errors', 'notes', 'imported_titles'].
 */
function pc_csv_import($pdo, $path, $type, $image_dir, $lang = 'bn')
{
    $type = $type === 'items' ? 'items' : 'books';
    @set_time_limit(600);

    $fh = @fopen($path, 'r');
    if (!$fh) {
        return ['success' => false, 'message' => pc_msg('csv_open', $lang)];
    }
    $header = fgetcsv($fh, 0, ',', '"', '\\');
    if (!$header) {
        fclose($fh);
        return ['success' => false, 'message' => pc_msg('csv_empty', $lang)];
    }
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
    $map = [];
    foreach ($header as $idx => $col) {
        $map[strtolower(trim((string)$col))] = $idx;
    }

    // Accepted aliases: new template name first, then older admin/POS names.
    $aliases = [
        'title'           => ['title', 'book_title', 'name'],
        'author'          => ['author', 'author_name', 'writer'],
        'name'            => ['name', 'item_name', 'product_name', 'title'],
        'isbn'            => ['isbn', 'isbn_no', 'isbn_number', 'barcode'],
        'barcode'         => ['barcode', 'sku', 'isbn'],
        'sell_price'      => ['sell_price', 'selling_price', 'price', 'mrp'],
        'discount_price'  => ['discount_price', 'offer_price'],
        'stock_qty'       => ['stock_qty', 'stock', 'quantity', 'opening_stock_qty'],
        'min_stock_level' => ['min_stock_level', 'alert_quantity'],
        'genre'           => ['genre', 'subcategory'],
        'cover_image_url' => ['cover_image_url', 'cover_image', 'image_url', 'image'],
        'photo_2_url'     => ['photo_2_url', 'photo_2'],
        'photo_3_url'     => ['photo_3_url', 'photo_3'],
    ];
    $col = function ($key) use ($map, $aliases) {
        foreach (isset($aliases[$key]) ? $aliases[$key] : [$key] as $a) {
            if (isset($map[$a])) {
                return $map[$a];
            }
        }
        return null;
    };

    if ($type === 'books' && ($col('title') === null || $col('author') === null)) {
        fclose($fh);
        return ['success' => false, 'message' => pc_msg('csv_headers_books', $lang)];
    }
    if ($type === 'items' && ($col('name') === null || isset($map['author']))) {
        fclose($fh);
        return ['success' => false, 'message' => pc_msg('csv_headers_items', $lang)];
    }

    pc_ensure_supplier_schema($pdo);
    $booksCatId = $type === 'books' ? pc_books_category_id($pdo) : 0;
    $imported = 0;
    $skipped = 0;
    $errors = [];
    $notes = [];
    $titles = [];
    $seen = [];
    $rowNo = 1;

    while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
        $rowNo++;
        if (!array_filter($row, function ($v) { return trim((string)$v) !== ''; })) {
            continue;
        }
        $get = function ($key, $default = '') use ($row, $col) {
            $i = $col($key);
            return ($i !== null && isset($row[$i])) ? trim((string)$row[$i]) : $default;
        };
        $label = pc_msg('row', $lang, ['row' => $rowNo]);

        try {
            if ($type === 'books') {
                $title = $get('title');
                $in = [
                    'title' => $title, 'title_en' => $get('title_en'), 'subtitle' => $get('subtitle'),
                    'author' => $get('author'), 'author_en' => $get('author_en'), 'co_author' => $get('co_author'),
                    'genre' => $get('genre'), 'publisher' => $get('publisher'), 'publish_year' => $get('publish_year'),
                    'edition' => $get('edition'), 'language' => $get('language'), 'format' => $get('format'),
                    'book_condition' => $get('book_condition'), 'isbn' => $get('isbn'), 'page_count' => $get('page_count'),
                    'purchase_price' => $get('purchase_price'), 'stock_qty' => $get('stock_qty', '1'),
                    'min_stock_level' => $get('min_stock_level'), 'is_borrowable' => $get('is_borrowable', '1'),
                    'is_suggested' => $get('is_suggested', '0'), 'website' => $get('website', '1'),
                    'shelf_location' => $get('shelf_location'), 'rack_number' => $get('rack_number'),
                    'supplier_name' => $get('supplier_name'), 'supplier_contact' => $get('supplier_contact'),
                    'description' => $get('description'),
                ];
                // Price: sell_price = MRP, discount_price = offer price.
                // Old admin template used original_price (MRP) + sell_price (offer); still accepted.
                $sell = (float)(pc_num($get('sell_price')) ?: 0);
                $orig = (float)(pc_num($get('original_price')) ?: 0);
                $disc = (float)(pc_num($get('discount_price')) ?: 0);
                if ($orig > $sell && $sell > 0) {
                    $disc = $sell;
                    $sell = $orig;
                }
                $in['sell_price'] = $sell;
                $in['discount_price'] = $disc;
                // Old files had no English title/author: fall back to the main value.
                if ($in['title_en'] === '') $in['title_en'] = $title;
                if ($in['author_en'] === '') $in['author_en'] = $in['author'];

                $catRaw = $get('category');
                $cat = pc_find_category($pdo, $catRaw);
                if ($cat && $cat['is_book']) {
                    $in['category_id'] = $cat['id'];
                } else {
                    $in['category_id'] = $booksCatId;
                    if ($catRaw !== '' && !pc_is_books_root(['name' => $catRaw])) {
                        $notes[] = $label . ' (' . $title . '): ' . pc_msg('row_cat_fallback', $lang, ['cat' => $catRaw]);
                    }
                }

                $key = 'isbn:' . preg_replace('/[^A-Za-z0-9]/', '', pc_digits($in['isbn']));
                $key2 = 'ta:' . mb_strtolower($title) . '||' . mb_strtolower($in['author']);
                foreach ([$key, $key2] as $k) {
                    if ($k !== 'isbn:' && isset($seen[$k])) {
                        throw new Exception(pc_msg('row_skip_file_dup', $lang, ['prev' => $seen[$k]]));
                    }
                }
                $b = pc_book_validate($pdo, $in, 0, $lang);
                if ($b['supplier_name'] !== null && !$b['supplier_id']) {
                    $notes[] = $label . ' (' . $title . '): ' . pc_msg('row_supplier_unlinked', $lang, ['name' => $b['supplier_name']]);
                }
                $seen[$key] = $rowNo;
                $seen[$key2] = $rowNo;

                $images = [
                    'cover_image' => pc_fetch_image($get('cover_image_url'), $image_dir, 'cover'),
                    'photo_2'     => pc_fetch_image($get('photo_2_url'), $image_dir, 'photo2'),
                    'photo_3'     => pc_fetch_image($get('photo_3_url'), $image_dir, 'photo3'),
                ];
                try {
                    pc_book_save($pdo, $b, 0, $images);
                } catch (Exception $e) {
                    foreach ($images as $img) pc_delete_image($image_dir, $img);
                    throw new Exception(pc_msg('row_db_error', $lang, ['err' => $e->getMessage()]));
                }
                $titles[] = $title;
            } else {
                $name = $get('name');
                $in = [
                    'item_name' => $name, 'barcode' => $get('barcode'), 'sell_price' => $get('sell_price'),
                    'unit_cost' => $get('purchase_price', $get('unit_cost')), 'quantity' => $get('stock_qty', '0'),
                    'supplier_name' => $get('supplier_name'), 'description' => $get('description'),
                    'website' => $get('website', '0'),
                ];
                $catRaw = $get('category');
                if ($catRaw !== '') {
                    $cat = pc_find_category($pdo, $catRaw);
                    if (!$cat) {
                        $in['category_id'] = pc_create_category($pdo, $catRaw);
                        $notes[] = $label . ' (' . $name . '): ' . pc_msg('row_item_cat_new', $lang, ['cat' => $catRaw]);
                    } else {
                        $in['category_id'] = $cat['id'];
                    }
                }
                $bc = pc_digits($in['barcode']);
                if ($bc !== '' && isset($seen['bc:' . $bc])) {
                    throw new Exception(pc_msg('row_skip_file_dup', $lang, ['prev' => $seen['bc:' . $bc]]));
                }
                $it = pc_item_validate($pdo, $in, 0, $lang);
                if ($it['supplier_name'] !== null && !$it['supplier_id']) {
                    $notes[] = $label . ' (' . $name . '): ' . pc_msg('row_supplier_unlinked', $lang, ['name' => $it['supplier_name']]);
                }
                if ($bc !== '') $seen['bc:' . $bc] = $rowNo;

                $cover = pc_fetch_image($get('cover_image_url'), $image_dir, 'item');
                try {
                    pc_item_save($pdo, $it, 0, $cover);
                } catch (Exception $e) {
                    pc_delete_image($image_dir, $cover);
                    throw new Exception(pc_msg('row_db_error', $lang, ['err' => $e->getMessage()]));
                }
                $titles[] = $name;
            }
            $imported++;
        } catch (Exception $e) {
            $skipped++;
            $who = $type === 'books' ? $get('title') : $get('name');
            $errors[] = $label . ($who !== '' ? ' (' . $who . ')' : '') . ': ' . $e->getMessage();
        }
    }
    fclose($fh);

    $msg = pc_msg($type === 'books' ? 'import_done_books' : 'import_done_items', $lang, ['n' => $imported]);
    if ($skipped > 0) {
        $msg .= pc_msg('import_skipped', $lang, ['n' => $skipped]);
    }
    return [
        'success' => true,
        'message' => $msg,
        'imported_count' => $imported,
        'skipped_count' => $skipped,
        'total_processed' => $imported + $skipped,
        'errors' => $errors,
        'notes' => $notes,
        'imported_titles' => array_slice($titles, 0, 10),
    ];
}
