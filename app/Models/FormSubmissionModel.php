<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

/** Writes jura_form_submissions -- the raw lead rows behind /forms/{code}. */
final class FormSubmissionModel
{
    public static function deleteMany(PDO $pdo, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($id) => is_scalar($id) ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false,
            $ids
        ))));
        if (!$ids) return 0;
        $stmt = $pdo->prepare('DELETE FROM ' . jura_table('form_submissions') . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public static function insert(PDO $pdo, string $formCode, array $payload): void
    {
        $pdo->prepare('INSERT INTO ' . jura_table('form_submissions') . ' (form_code,locale,source_url,name,email,phone,message,payload_json,ip_address,user_agent) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $formCode,
                $payload['locale'] ?? null,
                $_SERVER['HTTP_REFERER'] ?? null,
                $payload['name'] ?? null,
                $payload['email'] ?? null,
                $payload['phone'] ?? null,
                $payload['message'] ?? null,
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                $_SERVER['REMOTE_ADDR'] ?? null,
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
    }
}
