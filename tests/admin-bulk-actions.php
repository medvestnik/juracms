<?php
declare(strict_types=1);
require __DIR__ . '/../modules/GitDeploy/GitDeployModule.php';
require __DIR__ . '/../app/Models/FormSubmissionModel.php';
function jura_table(string $name): string { return $name; }
function check(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
$root = sys_get_temp_dir() . '/jura-file-test-' . bin2hex(random_bytes(6));
mkdir($root);
mkdir($root . '/dir');
file_put_contents($root . '/changed.txt', 'x');
file_put_contents($root . '/keep.txt', 'x');
file_put_contents($root . '/dir/keep.txt', 'x');
symlink($root . '/keep.txt', $root . '/link');
$status = [['file'=>'changed.txt','status'=>'M'],['file'=>'dir/','status'=>'??'],['file'=>'link','status'=>'??'],['file'=>'../outside','status'=>'??']];
check(str_contains(git_deploy_status_text($status), "M\tchanged.txt\n"), 'export');
$r = git_deploy_delete_changed_files($root, $status, ['changed.txt','keep.txt','dir/','link','../outside']);
check($r['deleted'] === ['changed.txt'] && count($r['errors']) === 4, 'selection validation');
check(!file_exists($root.'/changed.txt') && file_exists($root.'/keep.txt') && file_exists($root.'/dir/keep.txt') && is_link($root.'/link'), 'filesystem isolation');
unlink($root.'/link'); unlink($root.'/keep.txt'); unlink($root.'/dir/keep.txt'); rmdir($root.'/dir'); rmdir($root);
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE form_submissions (id INTEGER PRIMARY KEY)');
$pdo->exec('INSERT INTO form_submissions VALUES (1),(2),(3),(4)');
check(App\Models\FormSubmissionModel::deleteMany($pdo, ['1','3','3','0','-1','2 OR 1=1',[]]) === 2, 'delete selected IDs');
check($pdo->query('SELECT id FROM form_submissions ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === [2,4], 'unselected rows retained');
check(App\Models\FormSubmissionModel::deleteMany($pdo, []) === 0, 'empty selection');
echo "Admin bulk action tests passed.\n";
