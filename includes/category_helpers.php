<?php
/**
 * Category Tree & Hierarchy Helpers
 * Supports unlimited-depth parent/child category trees across Admin, /category, and /library.
 */

if (!function_exists('getAllCategoriesFlat')) {
    /**
     * Fetch all categories ordered by sort_order, name.
     */
    function getAllCategoriesFlat(PDO $pdo, bool $onlyWebsite = false): array
    {
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM books b WHERE b.category_id = c.id AND b.is_active = 1) AS direct_book_count,
                       (SELECT COUNT(*) FROM inventory_items i WHERE i.item_type = c.id AND i.is_active = 1) AS direct_item_count,
                       (SELECT COUNT(*) FROM books b WHERE b.category_id = c.id AND b.is_active = 1 AND b.website = 1) AS web_book_count,
                       (SELECT COUNT(*) FROM inventory_items i WHERE i.item_type = c.id AND i.is_active = 1 AND i.website = 1) AS web_item_count
                FROM categories c";
        if ($onlyWebsite) {
            $sql .= " WHERE c.website = 1";
        }
        $sql .= " ORDER BY c.sort_order ASC, c.name ASC, c.id ASC";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['parent_id'] = !empty($row['parent_id']) ? (int)$row['parent_id'] : null;
            $row['id'] = (int)$row['id'];
            $row['website'] = (int)$row['website'];
            $row['sort_order'] = (int)($row['sort_order'] ?? 0);
            $row['direct_total_count'] = (int)$row['direct_book_count'] + (int)$row['direct_item_count'];
            $row['direct_web_count'] = (int)$row['web_book_count'] + (int)$row['web_item_count'];
        }
        return $rows;
    }
}

if (!function_exists('buildCategoryTree')) {
    /**
     * Build a recursive tree from flat category rows and compute aggregated product counts.
     */
    function buildCategoryTree(array $flatCategories, ?int $parentId = null, int $depth = 0): array
    {
        $branch = [];
        foreach ($flatCategories as $cat) {
            $catParent = !empty($cat['parent_id']) ? (int)$cat['parent_id'] : null;
            if ($catParent === $parentId) {
                $children = buildCategoryTree($flatCategories, (int)$cat['id'], $depth + 1);
                $cat['depth'] = $depth;
                $cat['children'] = $children;

                $aggTotal = (int)($cat['direct_total_count'] ?? 0);
                $aggWeb = (int)($cat['direct_web_count'] ?? 0);
                foreach ($children as $child) {
                    $aggTotal += (int)($child['total_count'] ?? 0);
                    $aggWeb += (int)($child['web_count'] ?? 0);
                }
                $cat['total_count'] = $aggTotal;
                $cat['web_count'] = $aggWeb;
                $branch[] = $cat;
            }
        }
        return $branch;
    }
}

if (!function_exists('getCategoryTree')) {
    function getCategoryTree(PDO $pdo, bool $onlyWebsite = false): array
    {
        $flat = getAllCategoriesFlat($pdo, $onlyWebsite);
        if (!$onlyWebsite) {
            return buildCategoryTree($flat, null, 0);
        }
        // When filtering website=1, a child whose parent is hidden (website=0) is promoted to root
        $visibleIds = array_flip(array_column($flat, 'id'));
        foreach ($flat as &$cat) {
            if ($cat['parent_id'] !== null && !isset($visibleIds[$cat['parent_id']])) {
                $cat['parent_id'] = null;
            }
        }
        return buildCategoryTree($flat, null, 0);
    }
}

if (!function_exists('flattenCategoryTree')) {
    /**
     * Flatten a recursive tree into ordered rows with depth and breadcrumb path for <select> inputs.
     */
    function flattenCategoryTree(array $tree, string $prefixPath = ''): array
    {
        $result = [];
        foreach ($tree as $node) {
            $path = $prefixPath !== '' ? ($prefixPath . ' > ' . $node['name']) : $node['name'];
            $node['path'] = $path;
            $copy = $node;
            unset($copy['children']);
            $result[] = $copy;
            if (!empty($node['children'])) {
                $result = array_merge($result, flattenCategoryTree($node['children'], $path));
            }
        }
        return $result;
    }
}

if (!function_exists('getFlatCategoryTreeOptions')) {
    function getFlatCategoryTreeOptions(PDO $pdo, bool $onlyWebsite = false): array
    {
        return flattenCategoryTree(getCategoryTree($pdo, $onlyWebsite));
    }
}

if (!function_exists('getDescendantCategoryIds')) {
    /**
     * Return [$categoryId, ...all descendant IDs] safely (cycle-guarded).
     */
    function getDescendantCategoryIds(PDO $pdo, int $categoryId, bool $onlyWebsite = false): array
    {
        $sql = "SELECT id, parent_id FROM categories" . ($onlyWebsite ? " WHERE website = 1" : "");
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $childrenMap = [];
        foreach ($rows as $r) {
            $pid = !empty($r['parent_id']) ? (int)$r['parent_id'] : 0;
            $childrenMap[$pid][] = (int)$r['id'];
        }

        $ids = [];
        $queue = [$categoryId];
        $visited = [];
        while (!empty($queue)) {
            $curr = array_shift($queue);
            if (isset($visited[$curr])) {
                continue;
            }
            $visited[$curr] = true;
            $ids[] = $curr;
            if (!empty($childrenMap[$curr])) {
                foreach ($childrenMap[$curr] as $cid) {
                    if (!isset($visited[$cid])) {
                        $queue[] = $cid;
                    }
                }
            }
        }
        return $ids;
    }
}

if (!function_exists('resolveCategoryByParam')) {
    /**
     * Resolve a category row by numeric ID, slug, or exact name.
     */
    function resolveCategoryByParam(PDO $pdo, string $param): ?array
    {
        $param = trim($param);
        if ($param === '' || $param === 'all') {
            return null;
        }
        if (is_numeric($param)) {
            $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$param]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) return $row;
        }
        $stmt = $pdo->prepare("SELECT * FROM categories WHERE slug = ? OR name = ? LIMIT 1");
        $stmt->execute([$param, $param]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('findCategoryNodeInTree')) {
    /**
     * Find a category node (with its children subtree and aggregated counts) inside a built tree.
     */
    function findCategoryNodeInTree(array $tree, int $targetId): ?array
    {
        foreach ($tree as $node) {
            if ((int)$node['id'] === $targetId) {
                return $node;
            }
            if (!empty($node['children'])) {
                $found = findCategoryNodeInTree($node['children'], $targetId);
                if ($found !== null) {
                    return $found;
                }
            }
        }
        return null;
    }
}

if (!function_exists('getCategoryBreadcrumb')) {
    /**
     * Return ordered breadcrumb array from root down to $categoryId.
     */
    function getCategoryBreadcrumb(PDO $pdo, int $categoryId, bool $onlyWebsite = true): array
    {
        $sql = "SELECT id, name, slug, parent_id, website FROM categories";
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['id']] = $r;
        }

        $trail = [];
        $currId = $categoryId;
        $visited = [];
        while ($currId > 0 && isset($map[$currId]) && !isset($visited[$currId])) {
            $visited[$currId] = true;
            $node = $map[$currId];
            if (!$onlyWebsite || (int)$node['website'] === 1) {
                array_unshift($trail, $node);
            }
            $currId = !empty($node['parent_id']) ? (int)$node['parent_id'] : 0;
        }
        return $trail;
    }
}
