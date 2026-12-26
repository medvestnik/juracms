<?php

declare(strict_types=1);

require_once __DIR__ . '/GitDeployModule.php';

use App\Core\ModuleLoader;
use App\Core\Theme;
use App\Core\Asset;

$gitDeployRender = static function (string $view, array $data): void {
    $viewFile = __DIR__ . '/views/' . $view . '.php';
    $layoutFile = Theme::resolveAdminLayout('app');
    $data['assets'] = Asset::adminAssets();
    extract($data, EXTR_SKIP);
    include $layoutFile;
};

function git_deploy_handle_admin(string $path, string $method, PDO $pdo, callable $render): bool
{
    if ($path === '/admin/gitdeploy') {
        $manifest = json_decode((string) file_get_contents(__DIR__ . '/module.json'), true);
        $title = 'Git Deploy v' . ($manifest['version'] ?? '—');
        if (!shell_available()) {
            $render('main', ['title' => $title, 'shell_disabled' => true]);
            return true;
        }
        $isRepo = git_deploy_is_repo($pdo);
        $logsPerPage = 20;
        $logsTotal = git_deploy_count_logs($pdo);
        $logsTotalPages = max(1, (int) ceil($logsTotal / $logsPerPage));
        $logsPage = max(1, min($logsTotalPages, (int) ($_GET['log_page'] ?? 1)));
        $render('main', [
            'title' => $title,
            'shell_disabled' => false,
            'is_repo' => $isRepo,
            'settings' => git_deploy_settings($pdo),
            'info' => $isRepo ? git_deploy_get_info($pdo) : null,
            'auth_status' => $isRepo ? git_deploy_auth_status($pdo) : null,
            'all_files' => ($_GET['files'] ?? '') === 'all',
            'status' => $isRepo ? git_deploy_get_status($pdo, ($_GET['files'] ?? '') === 'all') : [],
            'logs' => git_deploy_get_logs($pdo, $logsPerPage, ($logsPage - 1) * $logsPerPage),
            'logs_total' => $logsTotal,
            'logs_page' => $logsPage,
            'logs_total_pages' => $logsTotalPages,
            'config_info' => git_deploy_config_info($pdo),
            'migrations' => $isRepo ? git_deploy_get_migrations($pdo) : [],
            'flash_success' => session_flash('gd_success'),
            'flash_error' => session_flash('gd_error'),
            'flash_output' => session_flash('gd_output'),
            'flash_ssh_key' => session_flash('gd_ssh_key'),
        ]);
        return true;
    }

    if (!shell_available()) {
        return false;
    }

    if ($path === '/admin/gitdeploy/export-changes' && $method === 'GET') {
        if (!git_deploy_is_repo($pdo)) {
            http_response_code(409);
            exit;
        }
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="git-changes.txt"');
        header('Cache-Control: no-store');
        echo git_deploy_status_text(git_deploy_get_status($pdo, true));
        exit;
    }

    if ($path === '/admin/gitdeploy/delete-files' && $method === 'POST') {
        if (!is_string($_POST['_token'] ?? null) || !hash_equals(csrf_token(), $_POST['_token'])) {
            http_response_code(403);
            exit;
        }
        if (!git_deploy_is_repo($pdo)) {
            session_flash('gd_error', 'Репозиторій не підключено.');
            redirect('/admin/gitdeploy');
        }
        $result = git_deploy_delete_changed_files(git_deploy_repo_dir($pdo), git_deploy_get_status($pdo, true), (array) ($_POST['files'] ?? []));
        $count = count($result['deleted']);
        $output = implode("\n", array_merge($result['deleted'], $result['errors']));
        if ($count) session_flash('gd_success', 'Видалено файлів: ' . $count . '. Зміни не відправлено до GitHub.');
        if ($result['errors']) session_flash('gd_error', implode("\n", $result['errors']));
        git_deploy_write_log($pdo, 'delete', 'Видалення файлів', !$result['errors'], $output, implode("\n", $result['deleted']));
        redirect('/admin/gitdeploy' . (($_POST['all_files'] ?? '') === '1' ? '?files=all' : '') . '#gd-changes');
    }

    if ($path === '/admin/gitdeploy/init' && $method === 'POST') {
        git_deploy_save_settings($pdo, $_POST);
        $result = git_deploy_init_repo($pdo, $_POST);
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Репозиторій підключено.' : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ($result['error'] ?? '')));
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/pull' && $method === 'POST') {
        $result = git_deploy_pull($pdo);
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'git pull виконано.' : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ''));
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/push' && $method === 'POST') {
        $result = git_deploy_push($pdo);
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Push виконано.' : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ''));
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/commit' && $method === 'POST') {
        $files = (array) ($_POST['files'] ?? []);
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($message === '') {
            $message = git_deploy_auto_commit_message($files);
        }
        if (!$files) {
            session_flash('gd_error', 'Виберіть хоча б один файл.');
        } elseif ($message === '') {
            session_flash('gd_error', 'Введіть повідомлення коміту.');
        } else {
            $result = git_deploy_commit_and_push($pdo, $files, $message);
            session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Зміни закомічено й запушено.' : ($result['error'] ?? 'Помилка'));
            session_flash('gd_output', (string) ($result['output'] ?? ''));
        }
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/gitignore' && $method === 'POST') {
        $files = (array) ($_POST['files'] ?? []);
        if ($files) {
            $result = git_deploy_add_to_gitignore($pdo, $files);
            session_flash('gd_success', $result['output']);
        }
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/reset' && $method === 'POST') {
        $result = git_deploy_reset_repo($pdo);
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Репозиторій скинуто.' : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ($result['error'] ?? '')));
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/generate-ssh-key' && $method === 'POST') {
        $result = git_deploy_generate_ssh_key();
        if ($result['success']) {
            // Without this, the auth_type radio the user just picked
            // (ssh_key) is never actually saved -- only /admin/gitdeploy/init
            // saves it. On the next page load the form falls back to
            // whatever auth type was saved before (often "https_token" or
            // "none"), so the SSH panel visually collapses and the radio
            // reverts, even though the key itself generated fine. Persist
            // it immediately so the reload shows "SSH-ключ" selected with
            // the key ready, matching what the user just did.
            save_setting($pdo, 'gitdeploy_auth_type', 'ssh_key', 'gitdeploy');
            session_flash('gd_ssh_key', (string) ($result['public_key']));
            session_flash('gd_success', 'SSH-ключ згенеровано. Скопіюйте публічний ключ нижче і додайте його в GitHub → Settings → Deploy keys (з правом запису, якщо плануєте робити push). Тип автентифікації нижче вже перемкнено на «SSH-ключ» — натисніть «Зберегти», щоб підтвердити.');
        } else {
            session_flash('gd_error', $result['error']);
        }
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/save-schema' && $method === 'POST') {
        $result = git_deploy_save_schema_to_repo($pdo);
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? "Схему БД збережено у db_schema.md ({$result['tables']} таблиць)." : 'Не вдалося записати файл.');
        redirect('/admin/gitdeploy');
        return true;
    }

    if ($path === '/admin/gitdeploy/migrations/run' && $method === 'POST') {
        $result = git_deploy_run_migration($pdo, (string) ($_POST['migration'] ?? ''));
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Міграцію виконано.' . (!empty($result['is_query']) ? ' Це запит до БД — перейдіть на Commit & push і закомітьте файл(и) результату, щоб AI зміг їх побачити.' : '') : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ($result['error'] ?? '')));
        redirect('/admin/gitdeploy#gd-migrations');
        return true;
    }

    if ($path === '/admin/gitdeploy/migrations/rerun' && $method === 'POST') {
        $result = git_deploy_rerun_migration($pdo, (string) ($_POST['migration'] ?? ''));
        session_flash($result['success'] ? 'gd_success' : 'gd_error', $result['success'] ? 'Міграцію повторно виконано.' : ($result['error'] ?? 'Помилка'));
        session_flash('gd_output', (string) ($result['output'] ?? ($result['error'] ?? '')));
        redirect('/admin/gitdeploy#gd-migrations');
        return true;
    }

    if ($path === '/admin/gitdeploy/migrations/run-all' && $method === 'POST') {
        $results = git_deploy_run_pending_migrations($pdo);
        if (empty($results)) {
            session_flash('gd_success', 'Немає невиконаних міграцій.');
        } else {
            $allOk = true;
            $hasQuery = false;
            $lines = [];
            foreach ($results as $r) {
                $allOk = $allOk && $r['success'];
                $hasQuery = $hasQuery || (!empty($r['is_query']) && $r['success']);
                $lines[] = ($r['success'] ? '✓' : '✗') . ' ' . $r['migration'] . ":\n" . $r['output'];
            }
            session_flash($allOk ? 'gd_success' : 'gd_error', ($allOk ? 'Виконано міграцій: ' : 'Виконано з помилками: ') . count($results) . ($hasQuery ? '. Серед них є запит до БД — перейдіть на Commit & push і закомітьте файл(и) результату, щоб AI зміг їх побачити.' : '.'));
            session_flash('gd_output', implode("\n---\n", $lines));
        }
        redirect('/admin/gitdeploy#gd-migrations');
        return true;
    }

    if ($path === '/admin/gitdeploy/diff' && $method === 'GET') {
        header('Content-Type: application/json');
        echo json_encode(['diff' => git_deploy_get_diff($pdo, (string) ($_GET['file'] ?? ''))]);
        exit;
    }

    if ($path === '/admin/gitdeploy/status' && $method === 'GET') {
        header('Content-Type: application/json');
        echo json_encode(['files' => git_deploy_get_status($pdo), 'info' => git_deploy_is_repo($pdo) ? git_deploy_get_info($pdo, true) : null]);
        exit;
    }

    return false;
}

ModuleLoader::register('gitdeploy', [
    'name' => 'Git Deploy',
    'ensure_schema' => 'git_deploy_ensure_schema',
    'install' => 'git_deploy_ensure_schema',
    'handle_admin' => static function (string $path, string $method, PDO $pdo) use ($gitDeployRender): bool {
        return git_deploy_handle_admin($path, $method, $pdo, $gitDeployRender);
    },
    'admin_nav_group' => 'Git Deploy',
    'admin_nav' => [
        '/admin/gitdeploy' => 'Git Deploy',
    ],
]);
