<?php
declare(strict_types=1);

$root = sys_get_temp_dir() . '/jura-theme-block-test-' . bin2hex(random_bytes(5));
define('BASE_PATH', $root);
mkdir($root . '/themes/frontend/testtheme', 0777, true);
function config_value(string $key, mixed $default = null): mixed { return $key === 'ui.frontend_theme' ? 'testtheme' : $default; }
function jura_table(string $name): string { return 'test_' . $name; }
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
require __DIR__ . '/../app/Core/Theme.php';
require __DIR__ . '/../app/Core/BlockRegistry.php';
require __DIR__ . '/../app/Core/ThemeBlocks.php';
require __DIR__ . '/../app/Models/SettingModel.php';
use App\Core\ThemeBlocks;
use App\Core\BlockRegistry;
use App\Models\SettingModel;

file_put_contents($root . '/themes/frontend/testtheme/blocks.php', <<<'PHP'
<?php
return ['testtheme_hero' => [
    'label' => 'Theme Hero',
    'admin_form' => fn(array $s): string => e($s['title'] ?? ''),
    'save_settings' => fn(array $p): array => ['title' => (string)($p['title'] ?? '')],
    'render' => fn(array $s, PDO $pdo): string => '<h1>' . e($s['title'] ?? '') . '</h1>',
]];
PHP);
file_put_contents($root . '/themes/frontend/testtheme/theme.json', json_encode(['home_blocks'=>[['type'=>'testtheme_hero','settings'=>['title'=>'Original']]]], JSON_THROW_ON_ERROR));
ThemeBlocks::load();
if (BlockRegistry::label('testtheme_hero') !== 'Theme Hero') throw new RuntimeException('Theme registration failed');
$pdo = new PDO((string)getenv('TEST_DSN'), 'root', 'test', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE test_pages (id INT PRIMARY KEY, template VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE test_routes (path VARCHAR(50), entity_type VARCHAR(20), entity_id INT, status VARCHAR(20)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE test_page_blocks (id INT AUTO_INCREMENT PRIMARY KEY, page_id INT, block_type VARCHAR(60), settings_json JSON, status VARCHAR(20), sort_order INT) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE test_settings (setting_key VARCHAR(191) PRIMARY KEY, setting_value TEXT, setting_type VARCHAR(40), group_name VARCHAR(80)) ENGINE=InnoDB');
$pdo->exec("INSERT INTO test_pages VALUES (1,'home')");
$pdo->exec("INSERT INTO test_routes VALUES ('/','page',1,'active')");
if (ThemeBlocks::importHome($pdo) !== 1) throw new RuntimeException('Import failed');
if (SettingModel::get($pdo, 'theme_home_blocks_initialized_testtheme') !== '1') throw new RuntimeException('Marker missing');
$row = $pdo->query('SELECT * FROM test_page_blocks')->fetch(PDO::FETCH_ASSOC);
if (BlockRegistry::render($row['block_type'], json_decode($row['settings_json'], true), $pdo) !== '<h1>Original</h1>') throw new RuntimeException('Render failed');
$pdo->exec("UPDATE test_page_blocks SET settings_json=JSON_OBJECT('title','Edited')");
$rejected = false;
try { ThemeBlocks::importHome($pdo); } catch (RuntimeException $e) { $rejected = true; }
if (!$rejected || $pdo->query('SELECT COUNT(*) FROM test_page_blocks')->fetchColumn() != 1 || !str_contains($pdo->query('SELECT settings_json FROM test_page_blocks')->fetchColumn(), 'Edited')) throw new RuntimeException('Import overwrote existing content');
echo "Theme block integration test passed.\n";
