<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/category_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'অননুমোদিত অ্যাক্সেস (Unauthorized)']);
    exit();
}

function generateUniqueCategorySlug(PDO $pdo, string $rawSlug, string $name, int $excludeId = 0): string
{
    $base = trim($rawSlug) !== '' ? trim($rawSlug) : trim($name);
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $base), '-'));
    if ($slug === '') {
        // Support Bengali/Unicode transliteration fallback or unique slug
        $slug = 'cat-' . substr(md5($name . microtime(true)), 0, 8);
    }

    $candidate = $slug;
    $counter = 1;
    while (true) {
        $stmt = $pdo->prepare("SELECT id FROM categories WHERE slug = ? AND id != ? LIMIT 1");
        $stmt->execute([$candidate, $excludeId]);
        if (!$stmt->fetch()) {
            return $candidate;
        }
        $counter++;
        $candidate = $slug . '-' . $counter;
    }
}

function uploadCategoryWebP(string $fileKey, string $targetDir): ?string
{
    if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$fileKey]['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        return null;
    }
    $info = @getimagesize($tmp);
    if (!$info) {
        return null;
    }
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0777, true);
    }

    $fileName = 'cat_' . time() . '_' . bin2hex(random_bytes(4)) . '.webp';
    $dest = $targetDir . $fileName;

    if (function_exists('imagewebp')) {
        $src = null;
        switch ($info['mime']) {
            case 'image/jpeg':
            case 'image/jpg':
                $src = @imagecreatefromjpeg($tmp);
                break;
            case 'image/png':
                $src = @imagecreatefrompng($tmp);
                break;
            case 'image/webp':
                $src = @imagecreatefromwebp($tmp);
                break;
            case 'image/gif':
                $src = @imagecreatefromgif($tmp);
                break;
        }
        if ($src) {
            $w = imagesx($src);
            $h = imagesy($src);
            $max = 1200;
            $nw = $w;
            $nh = $h;
            if ($w > $max || $h > $max) {
                $ratio = min($max / $w, $max / $h);
                $nw = max(1, (int)round($w * $ratio));
                $nh = max(1, (int)round($h * $ratio));
            }
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $trans = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $nw, $nh, $trans);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $ok = imagewebp($dst, $dest, 82);
            imagedestroy($src);
            imagedestroy($dst);
            if ($ok) {
                return $fileName;
            }
        }
    }

    $ext = strtolower(pathinfo($_FILES[$fileKey]['name'], PATHINFO_EXTENSION));
    $cleanExt = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $ext : 'jpg';
    $fallback = 'cat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $cleanExt;
    if (move_uploaded_file($tmp, $targetDir . $fallback)) {
        return $fallback;
    }
    return null;
}

$targetDir = __DIR__ . '/../assets/category-images/';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $action = trim($_POST['action'] ?? '');

    if ($action === 'toggle_website') {
        $id = (int)($_POST['id'] ?? 0);
        $website = isset($_POST['website']) ? ((int)$_POST['website'] ? 1 : 0) : 0;
        if ($id <= 0) {
            throw new Exception('অবৈধ ক্যাটাগরি আইডি');
        }
        $stmt = $pdo->prepare("UPDATE categories SET website = ? WHERE id = ?");
        $stmt->execute([$website, $id]);
        echo json_encode([
            'success' => true,
            'message' => $website ? 'ক্যাটাগরি ওয়েবসাইটে চালু করা হয়েছে।' : 'ক্যাটাগরি ওয়েবসাইট থেকে লুকানো হয়েছে।'
        ]);
        exit();
    }

    if ($action === 'reorder') {
        $orderJson = $_POST['order'] ?? '[]';
        $ids = json_decode($orderJson, true);
        if (!is_array($ids) || empty($ids)) {
            throw new Exception('অবৈধ অর্ডার ডেটা');
        }
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE categories SET sort_order = ? WHERE id = ?");
        foreach ($ids as $idx => $catId) {
            $cid = (int)$catId;
            if ($cid > 0) {
                $stmt->execute([(int)$idx, $cid]);
            }
        }
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'ক্যাটাগরির সিরিয়াল আপডেট করা হয়েছে।']);
        exit();
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new Exception('অবৈধ ক্যাটাগরি আইডি');
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT id, parent_id, image FROM categories WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $cat = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cat) {
            throw new Exception('ক্যাটাগরি খুঁজে পাওয়া যায়নি');
        }

        $parentId = !empty($cat['parent_id']) ? (int)$cat['parent_id'] : null;

        // Promote direct child categories up one level so tree remains intact
        $pdo->prepare("UPDATE categories SET parent_id = ? WHERE parent_id = ?")->execute([$parentId, $id]);

        // Unlink books and inventory items (or assign to parent if desired; NULL keeps safe)
        $pdo->prepare("UPDATE books SET category_id = ? WHERE category_id = ?")->execute([$parentId, $id]);
        $pdo->prepare("UPDATE inventory_items SET item_type = ? WHERE item_type = ?")->execute([$parentId, $id]);

        $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
        $pdo->commit();

        if (!empty($cat['image']) && file_exists($targetDir . $cat['image'])) {
            @unlink($targetDir . $cat['image']);
        }

        echo json_encode(['success' => true, 'message' => 'ক্যাটাগরি সফলভাবে মুছে ফেলা হয়েছে।']);
        exit();
    }

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $rawSlug = trim($_POST['slug'] ?? '');
        $parentId = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int)$_POST['parent_id'] : null;
        $description = trim($_POST['description'] ?? '');
        $sortOrder = isset($_POST['sort_order']) ? (int)$_POST['sort_order'] : 0;
        $website = isset($_POST['website']) ? 1 : 0;

        if ($name === '') {
            throw new Exception('ক্যাটাগরির নাম দেওয়া আবশ্যক।');
        }

        // Duplicate name check
        $dupStmt = $pdo->prepare("SELECT id FROM categories WHERE name = ? AND id != ? LIMIT 1");
        $dupStmt->execute([$name, $id]);
        if ($dupStmt->fetch()) {
            throw new Exception("'{$name}' নামে ইতোমধ্যে একটি ক্যাটাগরি রয়েছে।");
        }

        // Prevent circular parent assignment on edit
        if ($id > 0 && $parentId !== null) {
            if ($parentId === $id) {
                throw new Exception('একটি ক্যাটাগরি নিজের প্যারেন্ট হতে পারবে না।');
            }
            $descendants = getDescendantCategoryIds($pdo, $id, false);
            if (in_array($parentId, $descendants, true)) {
                throw new Exception('একটি ক্যাটাগরিকে তার নিজের সাব-ক্যাটাগরির অধীনে নেওয়া যাবে না।');
            }
        }

        $slug = generateUniqueCategorySlug($pdo, $rawSlug, $name, $id);
        $uploadedImage = uploadCategoryWebP('image', $targetDir);

        if ($id > 0) {
            $oldStmt = $pdo->prepare("SELECT image FROM categories WHERE id = ?");
            $oldStmt->execute([$id]);
            $old = $oldStmt->fetch(PDO::FETCH_ASSOC);

            if ($uploadedImage) {
                $stmt = $pdo->prepare("UPDATE categories SET name=?, slug=?, parent_id=?, description=?, sort_order=?, website=?, image=? WHERE id=?");
                $stmt->execute([$name, $slug, $parentId, $description ?: null, $sortOrder, $website, $uploadedImage, $id]);
                if (!empty($old['image']) && $old['image'] !== $uploadedImage && file_exists($targetDir . $old['image'])) {
                    @unlink($targetDir . $old['image']);
                }
            } else {
                $stmt = $pdo->prepare("UPDATE categories SET name=?, slug=?, parent_id=?, description=?, sort_order=?, website=? WHERE id=?");
                $stmt->execute([$name, $slug, $parentId, $description ?: null, $sortOrder, $website, $id]);
            }
            $msg = 'ক্যাটাগরি সফলভাবে আপডেট করা হয়েছে।';
        } else {
            $stmt = $pdo->prepare("INSERT INTO categories (name, slug, parent_id, description, sort_order, website, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $slug, $parentId, $description ?: null, $sortOrder, $website, $uploadedImage]);
            $msg = 'নতুন ক্যাটাগরি সফলভাবে তৈরি করা হয়েছে।';
        }

        echo json_encode(['success' => true, 'message' => $msg]);
        exit();
    }

    throw new Exception('অজানা অ্যাকশন।');
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
