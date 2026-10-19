<?php
/**
 * 서비스 DB 연결 (PDO, MariaDB/MySQL — Cloudways 앱 DB) + 마이그레이션 자동 적용
 *
 * 설정 (둘 중 하나):
 *   - quote_config.php: 'db' => ['host' => 'localhost', 'name' => 'DB이름', 'user' => '…', 'password' => '…']
 *     (Cloudways: 앱 → Access Details → MySQL Access 의 DB Name · Username · Password, host 는 localhost)
 *   - 환경 변수 DATABASE_URL=mysql://user:pass@host:3306/dbname
 * DB 설정이 없으면 db() 는 null → 관리센터는 예전 방식(비밀번호 하나)으로 동작합니다.
 *
 * 마이그레이션: migrations/NNNN_이름.php (SQL 문자열을 return). 처음 연결할 때 안 된 것만 순서대로 적용하고
 * schema_migrations 에 기록합니다. 여러 요청이 동시에 와도 GET_LOCK 으로 한 번만 실행됩니다.
 * (MySQL 계열은 CREATE/ALTER 가 트랜잭션에 묶이지 않으므로, 실패하면 그 파일을 고쳐 다시 실행할 수 있게 문장마다 실행)
 */

require_once __DIR__ . '/quote-lib.php';

/** 접속 정보. 설정이 없으면 null */
function db_settings(array $config): ?array
{
    $c = $config['db'] ?? [];
    if (!empty($c['name'])) {
        return ['host' => $c['host'] ?? 'localhost', 'port' => (int) ($c['port'] ?? 3306), 'name' => $c['name'],
            'user' => $c['user'] ?? '', 'password' => $c['password'] ?? ''];
    }
    $url = (string) getenv('DATABASE_URL');
    if ($url === '') {
        return null;
    }
    $p = parse_url($url);
    if (!$p || !in_array($p['scheme'] ?? '', ['mysql', 'mariadb'], true) || empty($p['host'])) {
        error_log('[db] DATABASE_URL 형식이 올바르지 않습니다 (mysql://user:pass@host:3306/db)');
        return null;
    }
    return ['host' => $p['host'], 'port' => (int) ($p['port'] ?? 3306), 'name' => ltrim($p['path'] ?? '', '/'),
        'user' => urldecode($p['user'] ?? ''), 'password' => urldecode($p['pass'] ?? '')];
}

/** 요청당 연결 하나. DB 를 쓰지 않는 설정이면 null, 설정했는데 연결이 안 되면 503 */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $s = db_settings(load_config());
    if (!$s) {
        return $pdo = null;
    }
    try {
        $pdo = new PDO('mysql:host=' . $s['host'] . ';port=' . $s['port'] . ';dbname=' . $s['name'] . ';charset=utf8mb4', $s['user'], $s['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // 시각은 한국 시간으로 저장·표시, 잘린 값·잘못된 값은 오류로
        $pdo->exec("SET time_zone = '+09:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        db_migrate($pdo);
    } catch (Throwable $e) {
        error_log('[db] ' . $e->getMessage());
        respond(503, ['success' => false, 'error' => 'Database unavailable']);
    }
    return $pdo;
}

function db_migrate(PDO $pdo): void
{
    $files = glob(__DIR__ . '/migrations/*.php') ?: [];
    sort($files);
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(100) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $done = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    if (count($done) >= count($files)) {
        return;
    }
    if (!(int) $pdo->query("SELECT GET_LOCK('kbc_migrate', 30)")->fetchColumn()) {
        throw new RuntimeException('migration lock timeout');
    }
    try {
        // 잠금을 기다리는 동안 다른 요청이 적용했을 수 있어 다시 확인
        $done = $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        if (!defined('KBC_MIGRATION')) {
            define('KBC_MIGRATION', true);
        }
        foreach ($files as $file) {
            $version = basename($file, '.php');
            if (in_array($version, $done, true)) {
                continue;
            }
            foreach (sql_statements(include $file) as $i => $sql) {
                try {
                    $pdo->exec($sql);
                } catch (Throwable $e) {
                    throw new RuntimeException('migration ' . $version . ' #' . ($i + 1) . ' failed: ' . $e->getMessage(), 0, $e);
                }
            }
            $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('kbc_migrate')");
    }
}

/** 마이그레이션 SQL 을 문장 단위로 (줄 주석 제거, 줄 끝 ; 기준) */
function sql_statements(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $sql = preg_replace('/\s+--\s.*$/m', '', $sql); // 줄 끝 주석
    return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)), 'strlen'));
}

/** 한 줄 조회 */
function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

/** INSERT 후 새 id */
function db_insert(string $sql, array $params = []): int
{
    db_exec($sql, $params);
    return (int) db()->lastInsertId();
}

/** IN (?, ?, …) 자리표시자 */
function db_in(array $values): string
{
    return implode(',', array_fill(0, max(1, count($values)), '?'));
}
