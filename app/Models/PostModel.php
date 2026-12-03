<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/** Reads/writes jura_posts and its category relation table. */
final class PostModel
{
    public static function count(PDO $pdo, string $locale = '', string $search = '', ?int $categoryId = null): int
    {
        [$where, $params] = self::filterClause($locale, $search, $categoryId);
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM ' . jura_table('posts') . ' p '
            . 'LEFT JOIN ' . jura_table('post_category_relations') . ' r ON r.post_id=p.id '
            . $where
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function paginate(PDO $pdo, string $orderCol, string $dir, int $perPage, int $offset, string $locale = '', string $search = '', ?int $categoryId = null): array
    {
        [$where, $params] = self::filterClause($locale, $search, $categoryId);
        $stmt = $pdo->prepare(
            "SELECT p.*,c.id category_filter_id,c.title category_title FROM " . jura_table('posts') . " p "
            . "LEFT JOIN " . jura_table('post_category_relations') . " r ON r.post_id=p.id "
            . "LEFT JOIN " . jura_table('post_categories') . " c ON c.id=r.category_id "
            . "{$where} ORDER BY {$orderCol} {$dir}, p.id DESC LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** [WHERE clause, bound params] for the admin list's language/category filter + title search.
     * Both count() and paginate() already LEFT JOIN post_category_relations r, so the category
     * filter here just adds a condition on it rather than joining again. */
    private static function filterClause(string $locale, string $search, ?int $categoryId = null): array
    {
        $clauses = [];
        $params = [];
        if ($locale !== '') {
            $clauses[] = 'p.locale=:locale';
            $params['locale'] = $locale;
        }
        if ($search !== '') {
            $clauses[] = 'p.title LIKE :search';
            $params['search'] = '%' . $search . '%';
        }
        if ($categoryId) {
            $clauses[] = 'r.category_id=:cat';
            $params['cat'] = $categoryId;
        }
        return [$clauses ? 'WHERE ' . implode(' AND ', $clauses) : '', $params];
    }

    public static function reorder(PDO $pdo, array $ids): void
    {
        foreach ($ids as $i => $id) {
            $pdo->prepare('UPDATE ' . jura_table('posts') . ' SET sort_order=? WHERE id=?')->execute([$i + 1, (int) $id]);
        }
    }

    public static function find(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . jura_table('posts') . ' WHERE id=?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function findPublished(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . jura_table('posts') . ' WHERE id=? AND status="published" LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    // ── Frontend blog listing ────────────────────────────────────────────

    /** Posts inserted directly (old migrations, manual SQL) can predate the
     * locale column and sit at '' — treat those as belonging to every locale
     * rather than vanishing from the blog until someone explicitly assigns
     * them one. $categoryId optionally restricts to one category (for the
     * blog listing's category filter). */
    public static function countPublishedForLocale(PDO $pdo, string $locale, ?int $categoryId = null): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM ' . jura_table('posts') . ' p '
            . 'LEFT JOIN ' . jura_table('post_category_relations') . ' r ON r.post_id=p.id '
            . "WHERE p.status='published' AND (p.locale=:locale OR p.locale='')"
            . ($categoryId ? ' AND r.category_id=:cat' : '')
        );
        $params = ['locale' => $locale];
        if ($categoryId) {
            $params['cat'] = $categoryId;
        }
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function paginatePublishedForLocale(PDO $pdo, string $locale, int $perPage, int $offset, ?int $categoryId = null): array
    {
        $stmt = $pdo->prepare(
            'SELECT p.*,c.title category_title FROM ' . jura_table('posts') . ' p '
            . 'LEFT JOIN ' . jura_table('post_category_relations') . ' r ON r.post_id=p.id '
            . 'LEFT JOIN ' . jura_table('post_categories') . ' c ON c.id=r.category_id '
            . "WHERE p.status='published' AND (p.locale=:locale OR p.locale='')"
            . ($categoryId ? ' AND r.category_id=:cat' : '')
            . " ORDER BY p.published_at DESC, p.id DESC LIMIT {$perPage} OFFSET {$offset}"
        );
        $params = ['locale' => $locale];
        if ($categoryId) {
            $params['cat'] = $categoryId;
        }
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function create(PDO $pdo, array $data): int
    {
        $stmt = $pdo->prepare('INSERT INTO ' . jura_table('posts') . ' (slug,title,excerpt,content,status,meta_title,meta_description,published_at,locale) VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $data['slug'], $data['title'], $data['excerpt'], $data['content'], $data['status'],
            $data['meta_title'], $data['meta_description'], $data['published_at'], $data['locale'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(PDO $pdo, int $id, array $data): void
    {
        $pdo->prepare('UPDATE ' . jura_table('posts') . ' SET slug=?,title=?,excerpt=?,content=?,status=?,meta_title=?,meta_description=?,published_at=?,featured_image=?,updated_at=NOW() WHERE id=?')
            ->execute([
                $data['slug'], $data['title'], $data['excerpt'], $data['content'], $data['status'],
                $data['meta_title'], $data['meta_description'], $data['published_at'], $data['featured_image'], $id,
            ]);
    }

    public static function updateFeaturedImage(PDO $pdo, int $id, ?string $filename): void
    {
        $pdo->prepare('UPDATE ' . jura_table('posts') . ' SET featured_image=? WHERE id=?')->execute([$filename, $id]);
    }

    public static function delete(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM ' . jura_table('posts') . ' WHERE id=?')->execute([$id]);
    }

    public static function toggleStatus(PDO $pdo, int $id): void
    {
        $row = $pdo->prepare('SELECT status FROM ' . jura_table('posts') . ' WHERE id=?');
        $row->execute([$id]);
        $cur = (string) ($row->fetchColumn() ?: 'draft');
        $next = $cur === 'published' ? 'draft' : 'published';
        $pdo->prepare('UPDATE ' . jura_table('posts') . ' SET status=?,updated_at=NOW() WHERE id=?')->execute([$next, $id]);
    }

    // ── Bulk actions (admin posts list) ──────────────────────────────────

    /** @param int[] $ids */
    public static function deleteMany(PDO $pdo, array $ids): void
    {
        if (!$ids) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare('DELETE FROM ' . jura_table('post_category_relations') . " WHERE post_id IN ({$placeholders})")->execute($ids);
        $pdo->prepare('DELETE FROM ' . jura_table('posts') . " WHERE id IN ({$placeholders})")->execute($ids);
    }

    /** @param int[] $ids */
    public static function setStatusMany(PDO $pdo, array $ids, string $status): void
    {
        if (!$ids) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare('UPDATE ' . jura_table('posts') . " SET status=?,updated_at=NOW() WHERE id IN ({$placeholders})")
            ->execute([$status, ...$ids]);
    }

    /** Replaces each post's single category relation with $categoryId (0 clears it). @param int[] $ids */
    public static function setCategoryMany(PDO $pdo, array $ids, int $categoryId): void
    {
        if (!$ids) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare('DELETE FROM ' . jura_table('post_category_relations') . " WHERE post_id IN ({$placeholders})")->execute($ids);
        if ($categoryId) {
            $ins = $pdo->prepare('INSERT INTO ' . jura_table('post_category_relations') . ' (post_id,category_id) VALUES (?,?)');
            foreach ($ids as $id) {
                $ins->execute([$id, $categoryId]);
            }
        }
    }

    public static function findTranslationId(PDO $pdo, int $rootId, string $locale): int
    {
        $existing = $pdo->prepare('SELECT id FROM ' . jura_table('posts') . ' WHERE (id=? OR translation_of=?) AND locale=?');
        $existing->execute([$rootId, $rootId, $locale]);
        return (int) $existing->fetchColumn();
    }

    public static function createTranslation(PDO $pdo, array $source, string $locale, int $rootId): int
    {
        $ins = $pdo->prepare('INSERT INTO ' . jura_table('posts') . ' (slug,title,excerpt,content,status,meta_title,meta_description,locale,translation_of) VALUES (?,?,?,?,?,?,?,?,?)');
        $ins->execute([$source['slug'], $source['title'], $source['excerpt'], '', 'draft', '', '', $locale, $rootId]);
        return (int) $pdo->lastInsertId();
    }

    // ── Category relation ───────────────────────────────────────────────

    public static function categoryIdFor(PDO $pdo, int $postId): int
    {
        $catStmt = $pdo->prepare('SELECT category_id FROM ' . jura_table('post_category_relations') . ' WHERE post_id=? LIMIT 1');
        $catStmt->execute([$postId]);
        return (int) $catStmt->fetchColumn();
    }

    public static function setCategory(PDO $pdo, int $postId, int $categoryId): void
    {
        $pdo->prepare('DELETE FROM ' . jura_table('post_category_relations') . ' WHERE post_id=?')->execute([$postId]);
        if ($categoryId) {
            $pdo->prepare('INSERT INTO ' . jura_table('post_category_relations') . ' (post_id,category_id) VALUES (?,?)')->execute([$postId, $categoryId]);
        }
    }

    /** For a brand-new post: no prior relation to delete. */
    public static function addCategory(PDO $pdo, int $postId, int $categoryId): void
    {
        if ($categoryId) {
            $pdo->prepare('INSERT INTO ' . jura_table('post_category_relations') . ' (post_id,category_id) VALUES (?,?)')->execute([$postId, $categoryId]);
        }
    }
}
