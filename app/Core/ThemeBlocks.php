<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\SettingModel;
use PDO;

/** Optional page-builder blocks and starter content supplied by the active theme. */
final class ThemeBlocks
{
    public static function load(): void
    {
        $slug = Theme::frontendTheme();
        if (!preg_match('/^[a-z0-9_-]+$/D', $slug)) return;
        $file = Theme::frontendPath('blocks.php');
        if (!is_file($file)) return;
        try {
            $types = require $file;
            if (!is_array($types)) throw new \RuntimeException('blocks.php must return an array');
            foreach ($types as $type => $config) {
                if (!is_string($type) || !str_starts_with($type, $slug . '_') || !preg_match('/^[a-z0-9_-]{1,60}$/D', $type)
                    || BlockRegistry::has($type) || !is_array($config)
                    || !is_callable($config['admin_form'] ?? null) || !is_callable($config['save_settings'] ?? null)
                    || !is_callable($config['render'] ?? null)) {
                    throw new \RuntimeException('Invalid or conflicting theme block: ' . $type);
                }
            }
            foreach ($types as $type => $config) BlockRegistry::register($type, $config);
        } catch (\Throwable $e) {
            error_log('ThemeBlocks: ' . $e->getMessage());
        }
    }

    /** Explicit admin action. Never replace existing blocks or run on frontend requests. */
    public static function importHome(PDO $pdo): int
    {
        $slug = Theme::frontendTheme();
        if (!preg_match('/^[a-z0-9_-]{1,100}$/D', $slug)) throw new \RuntimeException('Некоректна активна тема.');
        $manifest = json_decode((string) file_get_contents(Theme::frontendPath('theme.json')), true, 512, JSON_THROW_ON_ERROR);
        $preset = $manifest['home_blocks'] ?? [];
        if (!is_array($preset) || !array_is_list($preset) || !$preset) throw new \RuntimeException('Тема не має початкових блоків.');
        foreach ($preset as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null) || !BlockRegistry::has($block['type']) || !is_array($block['settings'] ?? [])) {
                throw new \RuntimeException('Невідомий або некоректний тип початкового блоку.');
            }
        }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT p.id,p.template FROM ' . \jura_table('pages') . ' p JOIN ' . \jura_table('routes') . ' r ON r.entity_id=p.id WHERE r.path=? AND r.entity_type=? AND r.status=? LIMIT 1 FOR UPDATE');
            $stmt->execute(['/', 'page', 'active']);
            $page = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$page || $page['template'] !== 'home') throw new \RuntimeException('Спочатку налаштуйте сторінку / з шаблоном «Головна».');
            $check = $pdo->prepare('SELECT COUNT(*) FROM ' . \jura_table('page_blocks') . ' WHERE page_id=?');
            $check->execute([$page['id']]);
            if ((int) $check->fetchColumn() !== 0) throw new \RuntimeException('Головна вже має блоки. Імпорт нічого не змінив.');
            $insert = $pdo->prepare('INSERT INTO ' . \jura_table('page_blocks') . ' (page_id,block_type,settings_json,status,sort_order) VALUES (?,?,?,?,?)');
            foreach ($preset as $i => $block) {
                $insert->execute([$page['id'], $block['type'], json_encode($block['settings'] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'active', $i + 1]);
            }
            SettingModel::set($pdo, 'theme_home_blocks_initialized_' . $slug, (string) $page['id'], 'system');
            $pdo->commit();
            return count($preset);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
