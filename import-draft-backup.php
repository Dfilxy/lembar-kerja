<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$file = $argv[1] ?? '';
if (!is_file($file)) exit("Tentukan file cadangan JSON.\n");
$records = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($records) || !array_is_list($records)) throw new RuntimeException('Format cadangan tidak valid.');
$config = require __DIR__ . '/database.local.php';
$port = $config['DB_PORT'] ?? '3306';
$db = new PDO('mysql:host=' . $config['DB_HOST'] . ';port=' . $port . ';dbname=' . $config['DB_DATABASE'] . ';charset=utf8mb4', $config['DB_USERNAME'], $config['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE IF NOT EXISTS worksheet_drafts (id VARCHAR(36) PRIMARY KEY, revision INT NOT NULL, payload MEDIUMTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) CHARACTER SET utf8mb4');
$db->beginTransaction();
try {
    $insert = $db->prepare('INSERT IGNORE INTO worksheet_drafts (id, revision, payload) VALUES (?, ?, ?)');
    $count = 0;
    foreach ($records as $record) {
        if (!preg_match('/^[a-f0-9-]{36}$/i', $record['id'] ?? '') || !is_array($record['entries'] ?? null)
            || !is_string($record['group'] ?? null) || !is_string($record['name'] ?? null)) throw new RuntimeException('Data draf tidak valid.');
        $record['revision'] = 1;
        $insert->execute([$record['id'], 1, json_encode($record, JSON_THROW_ON_ERROR)]);
        $count += $insert->rowCount();
    }
    $db->commit();
    echo "$count draf baru disalin. Draf dengan ID yang sama tetap dipertahankan.\n";
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}
