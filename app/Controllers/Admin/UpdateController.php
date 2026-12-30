<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use Core\Updater\Updater;
use PDO;
use Throwable;

final class UpdateController
{
    public static function index(PDO $pdo, string $method): never
    {
        $currentVersion = trim((string) @file_get_contents(BASE_PATH . '/VERSION')) ?: '0.1.0';
        $lockData = [];
        $lockFile = BASE_PATH . '/storage/installed.lock';
        if (is_file($lockFile)) {
            $lockData = json_decode((string) file_get_contents($lockFile), true) ?: [];
        }
        $gitRemote = trim(safe_shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' remote get-url origin 2>/dev/null'));
        $gitBranch = trim(safe_shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' rev-parse --abbrev-ref HEAD 2>/dev/null'));
        $gitLastCommit = trim(safe_shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' log -1 --format="%h %s (%cr)" 2>/dev/null'));

        if ($method === 'POST') {
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'git_pull') {
                if (!shell_available()) {
                    session_flash('upd_error', 'Функція shell_exec вимкнена на цьому хостингу — git pull через адмінку недоступний.');
                } else {
                    $output = safe_shell_exec('git -C ' . escapeshellarg(BASE_PATH) . ' pull 2>&1');
                    session_flash('upd_success', 'git pull: ' . ($output !== '' ? $output : 'виконано'));
                }
                redirect('/admin/updates');
            }
            if ($action === 'check_updates') {
                $_SESSION['update_check'] = Updater::checkForUpdates();
                redirect('/admin/updates');
            }
            if ($action === 'update_now') {
                $targetVersion = (string) ($_SESSION['update_check']['latest_version'] ?? $currentVersion);
                $updateResult = Updater::runAutomaticUpdate();
                if ($updateResult['ok']) {
                    session_flash('upd_success', $updateResult['message'] . self::autoSyncToGit($pdo, $targetVersion));
                    unset($_SESSION['update_check']);
                } else {
                    session_flash('upd_error', $updateResult['message']);
                }
                redirect('/admin/updates');
            }
            if ($action === 'restore_backup') {
                $restoreResult = Updater::restoreBackup((string) ($_POST['filename'] ?? ''));
                session_flash($restoreResult['ok'] ? 'upd_success' : 'upd_error', $restoreResult['message']);
                redirect('/admin/updates');
            }
        }

        $errorLogFile = BASE_PATH . '/logs/php-error.log';
        $errorLogTail = '';
        if (is_file($errorLogFile)) {
            $lines = file($errorLogFile, FILE_IGNORE_NEW_LINES) ?: [];
            $errorLogTail = implode("\n", array_slice($lines, -100));
        }
        view_admin('updates', [
            'title' => 'Оновлення',
            'current_version' => $currentVersion,
            'installed_at' => $lockData['installed_at'] ?? '',
            'git_remote' => $gitRemote,
            'git_branch' => $gitBranch,
            'git_last_commit' => $gitLastCommit,
            'error_log_tail' => $errorLogTail,
            'update_check' => $_SESSION['update_check'] ?? null,
            'backups' => Updater::listBackups(),
            'flash_success' => session_flash('upd_success'),
            'flash_error' => session_flash('upd_error'),
        ]);
        exit;
    }

    /** After the one-click updater writes files straight to disk, a
     * git-managed site (via Git Deploy) is left with uncommitted changes
     * that silently drift from what's in the repository until someone
     * notices and resolves it by hand. If this site has Git Deploy
     * configured, commit and push whatever the update just changed right
     * away, so the repository and the filesystem never disagree in the
     * first place. Soft dependency: if Git Deploy isn't installed/active,
     * its functions simply don't exist and this is a silent no-op. */
    private static function autoSyncToGit(PDO $pdo, string $version): string
    {
        if (!function_exists('git_deploy_is_repo')
            || !function_exists('git_deploy_get_status')
            || !function_exists('git_deploy_commit_and_push')
        ) {
            return '';
        }
        try {
            if (!git_deploy_is_repo($pdo)) {
                return '';
            }
            $status = git_deploy_get_status($pdo);
            $files = array_values(array_filter(array_map(
                static fn(array $row): string => (string) ($row['file'] ?? ''),
                $status
            )));
            if (!$files) {
                return '';
            }
            $result = git_deploy_commit_and_push($pdo, $files, 'Автооновлення Jura CMS до v' . $version);
            return $result['success']
                ? "\n\nЗміни автоматично відправлено в git-репозиторій."
                : "\n\nНе вдалося автоматично відправити зміни в git: " . ($result['error'] ?? 'невідома помилка') . ' Перевірте вкладку Git Deploy вручну.';
        } catch (Throwable $e) {
            return "\n\nНе вдалося автоматично синхронізувати з git: " . $e->getMessage();
        }
    }
}
