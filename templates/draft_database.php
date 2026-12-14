<?php
declare(strict_types=1);

function draftDatabase(array $config): PDO
{
    $setting = static fn($key, $default = '') => getenv($key) !== false ? getenv($key) : ($config[$key] ?? $default);
    $url = $setting('DATABASE_URL') ?: $setting('POSTGRES_URL');
    if ($url !== '') {
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || !in_array($parts['scheme'] ?? '', ['postgres', 'postgresql'], true)) {
            throw new RuntimeException('DATABASE_URL PostgreSQL tidak valid.');
        }
        parse_str($parts['query'] ?? '', $query);
        $host = $parts['host'];
        $port = $parts['port'] ?? 5432;
        $database = rawurldecode(ltrim($parts['path'] ?? '', '/'));
        $username = rawurldecode($parts['user'] ?? '');
        $password = rawurldecode($parts['pass'] ?? '');
        $ssl = $query['sslmode'] ?? 'require';
    } else {
        $host = $setting('DB_HOST', '127.0.0.1');
        $port = $setting('DB_PORT', '5432');
        $database = $setting('DB_DATABASE', 'calibration_worksheets');
        $username = $setting('DB_USERNAME', 'postgres');
        $password = $setting('DB_PASSWORD');
        $ssl = $setting('DB_SSLMODE', 'prefer');
    }
    $dsn = "pgsql:host=$host;port=$port;dbname=$database" . ($ssl !== '' ? ";sslmode=$ssl" : '');
    return new PDO($dsn, $username, $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
}
