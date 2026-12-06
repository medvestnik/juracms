<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use PDO;

final class FormSubmissionsController
{
    public static function delete(PDO $pdo): never
    {
        if (!is_string($_POST['_token'] ?? null) || !hash_equals(\csrf_token(), $_POST['_token'])) {
            http_response_code(403);
            exit;
        }
        $ids = (array) ($_POST['ids'] ?? []);
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $limit = self::perPage($_POST['per_page'] ?? 30);
        if (!$ids) {
            \session_flash('submissions_error', 'Виберіть хоча б одну заявку.');
        } else {
            $count = \App\Models\FormSubmissionModel::deleteMany($pdo, $ids);
            \session_flash('submissions_success', 'Видалено заявок: ' . $count);
        }
        \redirect('/admin/form-submissions?' . http_build_query(['page' => $page, 'per_page' => $limit]));
    }

    private static function perPage(mixed $value): int
    {
        $value = is_scalar($value) ? (int) $value : 30;
        return in_array($value, [10, 30, 50, 100], true) ? $value : 30;
    }

    public static function index(PDO $pdo): never
    {
        $table = \jura_table('form_submissions');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = self::perPage($_GET['per_page'] ?? 30);
        $total = (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        $pages = max(1, (int)ceil($total/$limit));
        $page = min($page,$pages);
        $offset = ($page-1)*$limit;
        $rows = $pdo->query('SELECT id,form_code,name,email,phone,message,source_url,payload_json,created_at FROM '.$table.' ORDER BY id DESC LIMIT '.$limit.' OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);
        \view_admin('form_submissions', ['title'=>'Заявки з сайту','submissions'=>$rows,'page'=>$page,'pages'=>$pages,'total'=>$total,'per_page'=>$limit,'flash_success'=>\session_flash('submissions_success'),'flash_error'=>\session_flash('submissions_error')]);
        exit;
    }
}
