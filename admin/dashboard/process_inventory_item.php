<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../includes/db_connect.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

function uploadItemCoverWebP(string $fileKey, string $targetDir): ?string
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

    $fileName = time() . '_item_' . bin2hex(random_bytes(5)) . '.webp';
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
            $max = 1600;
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
    $fallback = time() . '_item_' . bin2hex(random_bytes(5)) . '.' . $cleanExt;
    if (move_uploaded_file($tmp, $targetDir . $fallback)) {
        return $fallback;
    }
    return null;
}

$targetDir = __DIR__ . '/../assets/book-images/';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $id = (int)($_POST['id'] ?? 0);
    $itemName = trim($_POST['item_name'] ?? '');
    $itemType = !empty($_POST['item_type']) ? (int)$_POST['item_type'] : null;
    $sellPrice = isset($_POST['sell_price']) ? (float)$_POST['sell_price'] : 0;
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 0;
    $description = trim($_POST['description'] ?? '');
    $website = isset($_POST['website']) ? 1 : 0;

    if ($id <= 0) {
        throw new Exception('অবৈধ আইটেম আইডি।');
    }
    if ($itemName === '') {
        throw new Exception('প্রোডাক্টের নাম দেওয়া আবশ্যক।');
    }
    if ($sellPrice < 0 || $quantity < 0) {
        throw new Exception('মূল্য বা স্টক নেগেটিভ হতে পারবে না।');
    }

    $baseSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $itemName), '-'));
    if ($baseSlug === '') {
        $baseSlug = 'item-' . $id;
    }
    $slug = $baseSlug . '-' . $id;

    $coverImage = uploadItemCoverWebP('cover_image', $targetDir);

    $oldStmt = $pdo->prepare("SELECT cover_image FROM inventory_items WHERE id = ?");
    $oldStmt->execute([$id]);
    $old = $oldStmt->fetch(PDO::FETCH_ASSOC);

    if ($coverImage) {
        $stmt = $pdo->prepare("UPDATE inventory_items SET item_name=?, slug=?, description=?, item_type=?, sell_price=?, quantity=?, website=?, cover_image=? WHERE id=?");
        $stmt->execute([$itemName, $slug, $description ?: null, $itemType, $sellPrice, $quantity, $website, $coverImage, $id]);
        if (!empty($old['cover_image']) && $old['cover_image'] !== $coverImage && file_exists($targetDir . $old['cover_image'])) {
            @unlink($targetDir . $old['cover_image']);
        }
    } else {
        $stmt = $pdo->prepare("UPDATE inventory_items SET item_name=?, slug=?, description=?, item_type=?, sell_price=?, quantity=?, website=? WHERE id=?");
        $stmt->execute([$itemName, $slug, $description ?: null, $itemType, $sellPrice, $quantity, $website, $id]);
    }

    echo json_encode(['success' => true, 'message' => 'প্রোডাক্টের তথ্য সফলভাবে আপডেট করা হয়েছে।']);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
