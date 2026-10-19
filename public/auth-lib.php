<?php
/**
 * 관리자 계정·권한 (admin-api.php · quote-thread.php 공통)
 *
 * DB 가 설정돼 있으면: 아이디(또는 이메일) + 비밀번호 로그인, 역할 → 권한으로 기능을 나눔.
 *   세션에는 계정 id 와 비밀번호 지문만 두고 요청마다 상태·권한을 다시 읽습니다
 *   (비활성화·비밀번호 변경·역할 변경이 다음 요청부터 바로 반영).
 * DB 가 없으면: 예전처럼 비밀번호 하나(admin_password_hash 또는 ADMIN_PASSWORD)로 로그인, 모든 권한.
 *
 * 권한 키는 migrations 의 permissions 표와 같은 이름을 씁니다. 최고관리자 역할(is_system)은 항상 모든 권한.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/db.php';

const PASSWORD_MIN = 10;
const LOGIN_ID_PATTERN = '/^[a-z0-9._-]{3,30}$/';
const INVITE_HOURS = 72;
const RESET_HOURS = 1;

/** 예전 방식 비밀번호가 설정돼 있는지 (DB 없을 때 로그인 · DB 첫 최고관리자 만들 때 확인용) */
function legacy_password_set(array $config): bool
{
    return !empty($config['admin_password_hash']) || (string) getenv('ADMIN_PASSWORD') !== '';
}

function legacy_password_ok(array $config, string $password): bool
{
    if ($password === '') {
        return false;
    }
    if (!empty($config['admin_password_hash'])) {
        return password_verify($password, $config['admin_password_hash']);
    }
    $dev = (string) getenv('ADMIN_PASSWORD');
    return $dev !== '' && hash_equals($dev, $password);
}

/** 세션에 넣는 비밀번호 지문: 비밀번호가 바뀌면 다른 기기의 로그인도 풀림 */
function password_fingerprint(?string $hash): string
{
    return substr(hash('sha256', (string) $hash), 0, 16);
}

/** 로그인한 관리자 (없으면 null). ['id','login_id','name','email','roles'[],'perms'[],'is_owner'] */
function current_admin(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    start_admin_session();
    if (!db()) {
        return $cached = !empty($_SESSION['admin'])
            ? ['id' => null, 'login_id' => '', 'name' => '관리자', 'email' => '', 'roles' => [], 'perms' => ['*'], 'is_owner' => true, 'legacy' => true]
            : null;
    }
    $id = (int) ($_SESSION['admin_id'] ?? 0);
    if (!$id) {
        return $cached = null;
    }
    $a = db_one("SELECT id, login_id, email, name, password_hash, status FROM accounts WHERE id = ? AND kind = 'admin'", [$id]);
    if (!$a || $a['status'] !== 'active' || !hash_equals((string) ($_SESSION['pw'] ?? ''), password_fingerprint($a['password_hash']))) {
        $_SESSION = [];
        return $cached = null;
    }
    $roles = db_all('SELECT r.id, r.name, r.is_system FROM account_roles ar JOIN admin_roles r ON r.id = ar.role_id WHERE ar.account_id = ? ORDER BY r.id', [$id]);
    $isOwner = (bool) array_filter($roles, function ($r) {
        return $r['is_system'];
    });
    $perms = $isOwner
        ? db()->query('SELECT perm_key FROM permissions')->fetchAll(PDO::FETCH_COLUMN)
        : array_column(db_all('SELECT DISTINCT rp.permission_key FROM account_roles ar JOIN admin_role_permissions rp ON rp.role_id = ar.role_id WHERE ar.account_id = ?', [$id]), 'permission_key');
    sort($perms);
    unset($a['password_hash'], $a['status']);
    return $cached = $a + [
        'roles' => array_map(function ($r) {
            return ['id' => (int) $r['id'], 'name' => $r['name']];
        }, $roles),
        'perms' => $perms,
        'is_owner' => $isOwner,
        'legacy' => false,
    ];
}

function can(string $perm): bool
{
    $a = current_admin();
    return $a !== null && (in_array('*', $a['perms'], true) || in_array($perm, $a['perms'], true));
}

/** 로그인 + 권한 확인. 없으면 401(로그인 필요) / 403(권한 없음)으로 끝냄 */
function require_admin(?string $perm = null): array
{
    $a = current_admin();
    if (!$a) {
        respond(401, ['success' => false, 'error' => 'Login required']);
    }
    if ($perm !== null && !can($perm)) {
        respond(403, ['success' => false, 'error' => 'Forbidden', 'permission' => $perm]);
    }
    return $a;
}

/** 파일 기록(thread 등)에 남길 처리자. DB 계정이 없으면 null */
function actor_tag(): ?array
{
    $a = current_admin();
    return $a && $a['id'] ? ['id' => (int) $a['id'], 'name' => $a['name']] : null;
}

/** $record 에 처리자(by)를 붙임. 처리자를 알 수 없으면 그대로 */
function with_actor(array $record): array
{
    $by = actor_tag();
    return $by ? $record + ['by' => $by] : $record;
}

/** 작업 기록 (DB 가 없으면 아무것도 안 함) */
function audit(string $action, ?string $target = null, ?array $detail = null, ?int $accountId = null): void
{
    if (!db()) {
        return;
    }
    $a = current_admin();
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    db_exec('INSERT INTO audit_log (account_id, action, target, detail, ip) VALUES (?, ?, ?, ?, ?)', [
        $accountId ?? ($a['id'] ?? null),
        $action,
        $target,
        $detail === null ? null : json_encode($detail, JSON_UNESCAPED_UNICODE),
        filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
    ]);
}

/** 로그인 처리: 성공하면 계정 행, 실패하면 null */
function admin_login(string $login, string $password): ?array
{
    $login = strtolower(trim($login));
    if ($login === '' || $password === '') {
        return null;
    }
    $a = db_one("SELECT id, name, password_hash, status FROM accounts WHERE kind = 'admin' AND (login_id = ? OR email = ?)", [$login, $login]);
    // 계정이 없거나 비밀번호 설정 전이어도 해시 계산은 한 번 (아이디 존재 여부가 응답 시간으로 드러나지 않게)
    $ok = !empty($a['password_hash']) ? password_verify($password, $a['password_hash']) : (password_hash($password, PASSWORD_DEFAULT) && false);
    if (!$a || !$ok || $a['status'] !== 'active') {
        audit('login_failed', 'login:' . mb_substr($login, 0, 50), null, $a['id'] ?? null);
        return null;
    }
    if (password_needs_rehash($a['password_hash'], PASSWORD_DEFAULT)) {
        $a['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        db_exec('UPDATE accounts SET password_hash = ? WHERE id = ?', [$a['password_hash'], $a['id']]);
    }
    db_exec('UPDATE accounts SET last_login_at = now() WHERE id = ?', [$a['id']]);
    admin_session_login((int) $a['id'], $a['password_hash']);
    audit('login', null, null, (int) $a['id']);
    return $a;
}

function admin_session_login(int $id, string $passwordHash): void
{
    start_admin_session();
    session_regenerate_id(true);
    $_SESSION = ['admin_id' => $id, 'pw' => password_fingerprint($passwordHash)];
}

function valid_password(string $password): bool
{
    return mb_strlen($password) >= PASSWORD_MIN && mb_strlen($password) <= 200;
}

// ---------- 메일 토큰 (초대 · 비밀번호 재설정) ----------

/** 토큰을 만들고 원문을 돌려줌 (DB 에는 sha256 만). 같은 계정·목적의 이전 토큰은 무효 */
function create_auth_token(string $purpose, int $accountId, string $email, int $hours): string
{
    db_exec('UPDATE auth_tokens SET used_at = now() WHERE account_id = ? AND purpose = ? AND used_at IS NULL', [$accountId, $purpose]);
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    db_exec('INSERT INTO auth_tokens (purpose, account_id, email, token_hash, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR))',
        [$purpose, $accountId, $email, hash('sha256', $token), $hours]);
    return $token;
}

/** 쓸 수 있는 토큰이면 토큰 + 계정 정보 */
function find_auth_token(string $token): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) {
        return null;
    }
    return db_one("SELECT t.id AS token_id, t.purpose, a.id, a.login_id, a.name, a.email, a.status
        FROM auth_tokens t JOIN accounts a ON a.id = t.account_id
        WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > now() AND a.kind = 'admin' AND a.status <> 'disabled'",
        [hash('sha256', $token)]);
}

/** 초대·재설정 메일. 결과: sent / failed / off */
function send_account_mail(array $config, array $account, string $purpose, string $token): string
{
    $link = rtrim($config['site_url'], '/') . '/admin.html#' . ($purpose === 'invite' ? 'invite' : 'reset') . '=' . $token;
    if ($purpose === 'invite') {
        $subject = '[Korea Bus Charter] 관리센터 계정이 만들어졌습니다';
        $body = $account['name'] . "님, Korea Bus Charter 관리센터 계정이 만들어졌습니다.\n\n"
            . '아이디: ' . $account['login_id'] . "\n\n"
            . '아래 링크에서 비밀번호를 정하면 바로 로그인됩니다 (' . INVITE_HOURS . "시간 안에).\n" . $link . "\n\n"
            . '요청한 적이 없는 메일이면 무시해 주세요.';
    } else {
        $subject = '[Korea Bus Charter] 관리센터 비밀번호 재설정';
        $body = $account['name'] . "님, 관리센터 비밀번호 재설정 링크입니다.\n\n"
            . '아이디: ' . $account['login_id'] . "\n\n"
            . '아래 링크에서 새 비밀번호를 정해 주세요 (' . RESET_HOURS . "시간 안에, 한 번만 쓸 수 있음).\n" . $link . "\n\n"
            . '요청한 적이 없으면 무시해 주세요. 비밀번호는 바뀌지 않습니다.';
    }
    return send_mail($config, $account['email'], $subject, $body);
}

/** 활성 최고관리자 수 (마지막 한 명을 비활성화하거나 역할을 빼지 못하게) */
function active_owner_count(?int $exceptAccountId = null): int
{
    return (int) db_one("SELECT count(DISTINCT a.id) AS n FROM accounts a
        JOIN account_roles ar ON ar.account_id = a.id JOIN admin_roles r ON r.id = ar.role_id
        WHERE a.kind = 'admin' AND a.status = 'active' AND r.is_system = 1 AND a.id <> ?", [$exceptAccountId ?? 0])['n'];
}

/** 연락처 가리기 (quote.contact 권한이 없을 때): ab***@gmail.com · +82 10****78 */
function mask_email(string $email): string
{
    $at = strpos($email, '@');
    return $at === false ? ($email === '' ? '' : '***') : mb_substr($email, 0, min(2, $at)) . '***' . substr($email, $at);
}

function mask_phone(string $phone): string
{
    $digits = preg_replace('/\D/', '', $phone);
    return $digits === '' ? '' : (strpos($phone, '+') === 0 ? explode(' ', $phone)[0] . ' ' : '') . '****' . substr($digits, -2);
}
