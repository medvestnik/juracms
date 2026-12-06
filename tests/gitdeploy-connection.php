<?php
declare(strict_types=1);

define('BASE_PATH', sys_get_temp_dir() . '/jura-gitdeploy-' . bin2hex(random_bytes(6)));
mkdir(BASE_PATH, 0700, true);
$GLOBALS['test_settings'] = [];
function cms_settings(PDO $pdo): array { return $GLOBALS['test_settings']; }
function save_setting(PDO $pdo, string $key, string $value, string $group): void { $GLOBALS['test_settings'][$key] = $value; }
function safe_shell_exec(string $cmd): string { return (string) shell_exec($cmd); }
function jura_table(string $name): string { return $name; }
require __DIR__ . '/../modules/GitDeploy/GitDeployModule.php';

function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function run(string $cmd): string {
    $result = git_deploy_checked($cmd);
    check($result['success'], $cmd . ': ' . $result['output']);
    return $result['output'];
}
function repo(string $dir): void { $GLOBALS['test_settings']['gitdeploy_repo_dir'] = $dir; }

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
$pdo->exec('CREATE TABLE gitdeploy_log (type TEXT,name TEXT,executed_at TEXT,success INTEGER,output TEXT,changed_files TEXT)');
check(git_deploy_checked('true')['success'], 'Silent success');
check(!git_deploy_checked('false')['success'], 'Silent failure');
check(git_deploy_checked('printf hello')['output'] === 'hello', 'Output parsing');

$normal = BASE_PATH . '/normal';
$separate = BASE_PATH . '/separate';
$metadata = BASE_PATH . '/metadata';
$remote = BASE_PATH . '/remote.git';
foreach ([$normal, $separate] as $dir) mkdir($dir);
run('git init ' . escapeshellarg($normal));
repo($normal);
check(git_deploy_is_repo($pdo), 'Normal repo not detected');
mkdir($normal . '/child');
repo($normal . '/child');
check(!git_deploy_is_repo($pdo), 'Parent repo incorrectly detected');

run('git init --separate-git-dir=' . escapeshellarg($metadata) . ' ' . escapeshellarg($separate));
repo($separate);
check(is_file($separate . '/.git') && git_deploy_is_repo($pdo), 'Separate git directory not detected');
run(git_deploy_cmd($pdo) . ' symbolic-ref HEAD refs/heads/main');
run(git_deploy_cmd($pdo) . ' commit --allow-empty -m initial');
$head = run(git_deploy_cmd($pdo) . ' rev-parse HEAD');
run('git init --bare ' . escapeshellarg($remote));
run(git_deploy_cmd($pdo) . ' push ' . escapeshellarg($remote) . ' main');
$result = git_deploy_init_repo($pdo, ['remote_url'=>$remote,'branch'=>'main','auth_type'=>'none']);
check($result['success'], $result['output']);
check(!str_contains($result['output'], 'git init:'), 'Existing separate repo reinitialized');
check(run(git_deploy_cmd($pdo) . ' rev-parse HEAD') === $head, 'Existing HEAD changed');
$result = git_deploy_init_repo($pdo, ['remote_url'=>BASE_PATH . '/missing.git','branch'=>'main','auth_type'=>'none']);
check(!$result['success'], 'Failed fetch reported as success');
check((int)$pdo->query('SELECT success FROM gitdeploy_log ORDER BY rowid DESC LIMIT 1')->fetchColumn() === 0, 'Failed fetch logged as success');

$broken = BASE_PATH . '/broken';
mkdir($broken);
file_put_contents($broken . '/.git', 'gitdir: /nonexistent/jura');
repo($broken);
check(!git_deploy_is_repo($pdo), 'Invalid gitfile detected as repo');
$result = git_deploy_init_repo($pdo, ['remote_url'=>$remote,'branch'=>'main','auth_type'=>'none']);
check(!$result['success'], 'Broken gitfile reinitialized');
echo "Git Deploy separate Git directory tests passed.\n";
