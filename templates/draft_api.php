<?php
declare(strict_types=1);

function handleDraftApi(): never
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $local = dirname(__DIR__) . '/database.local.php';
    $config = is_file($local) ? require $local : [];
    $setting = static function (string $key, string $default = '') use ($config): string {
        $val = getenv($key);
        if ($val !== false && $val !== '') return trim($val);
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') return trim((string) $_ENV[$key]);
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') return trim((string) $_SERVER[$key]);
        return trim((string) ($config[$key] ?? $default));
    };
    $secret = $setting('DRAFT_ACCESS_KEY');
    $providedKey = $_SERVER['HTTP_X_DRAFT_KEY'] ?? '';
    if ($providedKey === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $hName => $hVal) {
            if (strcasecmp((string) $hName, 'X-Draft-Key') === 0) {
                $providedKey = (string) $hVal;
                break;
            }
        }
    }
    $localRequest = !getenv('VERCEL') && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (!$localRequest) {
        if ($secret === '') {
            http_response_code(401);
            echo json_encode(['error' => 'DRAFT_ACCESS_KEY belum terbaca di server Vercel.']);
            exit;
        }
        if (!hash_equals($secret, trim($providedKey))) {
            http_response_code(401);
            echo json_encode(['error' => 'Masukkan kunci akses draf yang benar.']);
            exit;
        }
    }
    try {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false];
        if ($setting('DB_SSL_CA') !== '') $options[PDO::MYSQL_ATTR_SSL_CA] = $setting('DB_SSL_CA');
        $db = new PDO(
            'mysql:host=' . $setting('DB_HOST', '127.0.0.1') . ';port=' . $setting('DB_PORT', '3306') . ';dbname=' . $setting('DB_DATABASE', 'calibration_worksheets') . ';charset=utf8mb4',
            $setting('DB_USERNAME', 'root'),
            $setting('DB_PASSWORD'),
            $options
        );
        $db->exec('CREATE TABLE IF NOT EXISTS worksheet_drafts (id VARCHAR(36) PRIMARY KEY, revision INT NOT NULL, payload MEDIUMTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) CHARACTER SET utf8mb4');
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $rows = $db->query('SELECT payload FROM worksheet_drafts ORDER BY updated_at DESC')->fetchAll(PDO::FETCH_COLUMN);
            echo json_encode(array_map(static fn($row) => json_decode($row, true, 512, JSON_THROW_ON_ERROR), $rows));
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 7000000) throw new InvalidArgumentException('Ukuran draf terlalu besar.');
        $record = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($record) || !preg_match('/^[a-f0-9-]{36}$/i', $record['id'] ?? '') || !is_array($record['entries'] ?? null)
            || !is_string($record['name'] ?? null) || !is_string($record['group'] ?? null) || !is_int($record['revision'] ?? null) || $record['revision'] < 1) {
            throw new InvalidArgumentException('Data draf tidak valid.');
        }
        $payload = json_encode($record, JSON_THROW_ON_ERROR);
        if ($record['revision'] === 1) {
            $query = $db->prepare('INSERT IGNORE INTO worksheet_drafts (id, revision, payload) VALUES (?, ?, ?)');
            $query->execute([$record['id'], 1, $payload]);
        } else {
            $query = $db->prepare('UPDATE worksheet_drafts SET revision = ?, payload = ? WHERE id = ? AND revision = ?');
            $query->execute([$record['revision'], $payload, $record['id'], $record['revision'] - 1]);
        }
        if ($query->rowCount() !== 1) {
            http_response_code(409);
            echo json_encode(['error' => 'Draf sudah diubah di perangkat lain. Buka ulang sebelum menyimpan.']);
            exit;
        }
        echo json_encode(['ok' => true]);
    } catch (InvalidArgumentException | JsonException $error) {
        http_response_code(422);
        echo json_encode(['error' => $error->getMessage()]);
    } catch (Throwable $error) {
        error_log('Draft storage: ' . $error->getMessage());
        http_response_code(503);
        echo json_encode(['error' => 'Database draf belum bisa diakses. Periksa konfigurasi MySQL.']);
    }
    exit;
}
