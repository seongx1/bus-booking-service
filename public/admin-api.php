<?php
/**
 * 내부 관리자 페이지(admin.html) API
 *
 * 로그인
 *   GET  ?action=me                              → 로그인 여부 · 내 계정·권한 · 모드(db|legacy|off) · 첫 설정 필요 여부
 *   POST {action: login, login, password}       → 로그인 (DB: 아이디 또는 이메일 / 예전 방식: 비밀번호만)
 *   POST {action: logout}
 *   POST {action: setup, legacy_password, login_id, name, email, password}  → DB 에 관리자가 없을 때 첫 최고관리자 만들기
 *   GET  ?action=token_info&token=               → 초대·재설정 링크 확인 (이름·아이디)
 *   POST {action: token_accept, token, password} → 초대 수락·비밀번호 재설정 → 로그인
 *   POST {action: forgot, login}                 → 비밀번호 재설정 메일 (계정이 있든 없든 같은 응답)
 *   POST {action: password_change, current, password}
 *
 * 견적·요금 (권한별)
 *   GET  ?action=list                            → 견적 목록 + 요약 지표 (quote.view_all 없으면 내 담당 건만, 연락처는 quote.contact)
 *   GET  ?action=pricing / POST pricing_save     → 표준 요금표 (저장은 pricing.edit)
 *
 * 관리자·역할 (admin.manage) · 작업 기록 (audit.view)
 *   GET  ?action=admins / POST admin_invite {login_id, name, email, role_ids[]}
 *   POST admin_update {id, name, email, role_ids[], status} / admin_send_link {id}
 *   GET  ?action=roles / POST role_save {id?, name, description, permissions[]} / role_delete {id}
 *   GET  ?action=audit&page=&account_id=&q=
 *
 * DB 가 없으면 예전처럼 quote_config.php 의 admin_password_hash (또는 로컬 ADMIN_PASSWORD) 하나로 로그인합니다.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';
require_once __DIR__ . '/auth-lib.php';

function main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');

    $config = load_config();
    start_admin_session();

    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    $input = $isPost ? (json_decode((string) file_get_contents('php://input'), true) ?: []) : $_GET;
    $action = (string) ($input['action'] ?? '');

    // JSON 요청만 받음 (다른 사이트 폼으로 위조된 요청 차단)
    if ($isPost && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }

    // ---------- 로그인 전에도 되는 동작 ----------
    switch ($isPost ? $action : 'get:' . $action) {
        case 'get:me':
            respond(200, me_payload($config));
        case 'login':
            do_login($config, $input);
        case 'logout':
            if ($a = current_admin()) {
                audit('logout', null, null, $a['id']);
            }
            $_SESSION = [];
            session_destroy();
            respond(200, ['success' => true]);
        case 'setup':
            do_setup($config, $input);
        case 'get:token_info':
            need_db();
            $t = find_auth_token((string) ($input['token'] ?? ''));
            if (!$t) {
                respond(404, ['success' => false, 'error' => 'Invalid token']);
            }
            respond(200, ['success' => true, 'purpose' => $t['purpose'], 'name' => $t['name'], 'login_id' => $t['login_id']]);
        case 'token_accept':
            do_token_accept($config, $input);
        case 'forgot':
            do_forgot($config, $input);
    }

    // ---------- 로그인 필요 ----------
    $me = require_admin();
    switch ($isPost ? $action : 'get:' . $action) {
        case 'password_change':
            need_db();
            $row = db_one('SELECT password_hash FROM accounts WHERE id = ?', [$me['id']]);
            if (!password_verify((string) ($input['current'] ?? ''), (string) $row['password_hash'])) {
                respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['current']]);
            }
            $password = (string) ($input['password'] ?? '');
            if (!valid_password($password)) {
                respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['password']]);
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            db_exec('UPDATE accounts SET password_hash = ? WHERE id = ?', [$hash, $me['id']]);
            admin_session_login($me['id'], $hash); // 다른 기기의 로그인은 풀리고 지금 화면은 유지
            audit('account.password_change', 'account:' . $me['id']);
            respond(200, ['success' => true]);

        case 'get:list':
            // 모든 견적 보기 권한이 없으면 내게 배정된 건만
            respond(200, ['success' => true, 'view_all' => can('quote.view_all')] + list_quotes($config));

        case 'get:pricing':
            $saved = isset((json_decode((string) @file_get_contents(data_dir($config) . '/pricing.json'), true) ?: [])['rates']);
            $p = load_pricing();
            unset($p['zones'], $p['airports']);
            $names = [];
            foreach ($p['vehicles_order'] ?? array_keys(VEHICLE_TYPES) as $v) {
                $names[$v] = vehicle_name($v);
            }
            $today = date('Y-m-d');
            $until = date('Y-m-d', strtotime('+12 months'));
            $upcoming = array_filter(korea_holidays(), function ($d) use ($today, $until) {
                return $d >= $today && $d <= $until;
            }, ARRAY_FILTER_USE_KEY);
            respond(200, ['success' => true, 'pricing' => $p, 'saved' => $saved, 'vehicle_names' => $names, 'holidays' => $upcoming,
                'saved_at' => $saved ? date('Y-m-d H:i', filemtime(data_dir($config) . '/pricing.json')) : null, 'can_edit' => can('pricing.edit')]);

        case 'pricing_save':
            require_admin('pricing.edit');
            list($p, $errors) = clean_pricing(is_array($input['pricing'] ?? null) ? $input['pricing'] : []);
            if ($errors) {
                respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $errors]);
            }
            $dir = data_dir($config);
            if (is_file($dir . '/pricing.json')) {
                @mkdir($dir . '/pricing-history', 0750, true);
                copy($dir . '/pricing.json', $dir . '/pricing-history/' . date('Ymd-His') . '.json');
            }
            file_put_contents($dir . '/pricing.json', json_encode($p, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
            audit('pricing.save', 'pricing');
            respond(200, ['success' => true]);
    }

    // ---------- 관리자·역할·작업 기록 (DB 필요) ----------
    need_db();
    switch ($isPost ? $action : 'get:' . $action) {
        case 'get:admins':
            require_admin('admin.manage');
            respond(200, ['success' => true, 'admins' => list_admins(), 'roles' => list_roles()]);
        case 'admin_invite':
            require_admin('admin.manage');
            admin_invite($config, $input);
        case 'admin_update':
            require_admin('admin.manage');
            admin_update($input);
        case 'admin_send_link':
            require_admin('admin.manage');
            admin_send_link($config, (int) ($input['id'] ?? 0));
        case 'get:roles':
            require_admin('admin.manage');
            respond(200, ['success' => true, 'roles' => list_roles(),
                'permissions' => db_all('SELECT perm_key AS `key`, grp, label FROM permissions ORDER BY sort, perm_key')]);
        case 'role_save':
            require_admin('admin.manage');
            role_save($input);
        case 'role_delete':
            require_admin('admin.manage');
            role_delete((int) ($input['id'] ?? 0));
        case 'get:audit':
            require_admin('audit.view');
            respond(200, ['success' => true] + list_audit($input));
    }
    respond(400, ['success' => false, 'error' => 'Unknown action']);
}

function need_db(): void
{
    if (!db()) {
        respond(409, ['success' => false, 'error' => 'Database not configured']);
    }
}

/** 화면 시작 정보: 모드 · 로그인 여부 · 내 계정 */
function me_payload(array $config): array
{
    $mode = db() ? 'db' : (legacy_password_set($config) ? 'legacy' : 'off');
    $setup = $mode === 'db' && !db_one("SELECT 1 FROM accounts WHERE kind = 'admin' LIMIT 1");
    $a = current_admin();
    return [
        'success' => true,
        'mode' => $mode,
        'enabled' => $mode !== 'off',
        'setup_needed' => $setup,
        'setup_possible' => $setup && legacy_password_set($config),
        'logged_in' => $a !== null,
        'account' => $a ? ['id' => $a['id'], 'login_id' => $a['login_id'], 'name' => $a['name'], 'email' => $a['email'],
            'roles' => array_column($a['roles'], 'name'), 'perms' => $a['perms'], 'is_owner' => $a['is_owner'],
            'perm_labels' => $mode === 'db' ? array_column(db_all('SELECT perm_key, label FROM permissions ORDER BY sort'), 'label', 'perm_key') : []] : null,
    ];
}

function do_login(array $config, array $input): void
{
    if (!rate_limit_ok($config, 'login', 10)) {
        respond(429, ['success' => false, 'error' => 'Too many attempts']);
    }
    $password = (string) ($input['password'] ?? '');
    if (!db()) {
        if (!legacy_password_set($config)) {
            respond(403, ['success' => false, 'error' => 'Admin disabled']);
        }
        if (!legacy_password_ok($config, $password)) {
            respond(401, ['success' => false, 'error' => 'Wrong password']);
        }
        session_regenerate_id(true);
        $_SESSION = ['admin' => true];
    } elseif (!admin_login(clean_text($input['login'] ?? '', 200), $password)) {
        respond(401, ['success' => false, 'error' => 'Wrong password']);
    }
    rate_limit_reset($config, 'login'); // 성공한 로그인은 시도 횟수에서 빼기
    respond(200, ['success' => true]);
}

/** DB 에 관리자가 하나도 없을 때: 예전 비밀번호로 확인하고 첫 최고관리자를 만듦 */
function do_setup(array $config, array $input): void
{
    need_db();
    if (!rate_limit_ok($config, 'login', 10)) {
        respond(429, ['success' => false, 'error' => 'Too many attempts']);
    }
    if (db_one("SELECT 1 FROM accounts WHERE kind = 'admin' LIMIT 1")) {
        respond(409, ['success' => false, 'error' => 'Already set up']);
    }
    if (!legacy_password_ok($config, (string) ($input['legacy_password'] ?? ''))) {
        respond(401, ['success' => false, 'error' => 'Wrong password']);
    }
    $f = clean_account_input($input, true);
    $password = (string) ($input['password'] ?? '');
    if (!valid_password($password)) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['password']]);
    }
    $pdo = db();
    // 두 사람이 동시에 첫 설정을 해도 한 명만
    if (!(int) $pdo->query("SELECT GET_LOCK('kbc_setup', 10)")->fetchColumn()) {
        respond(409, ['success' => false, 'error' => 'Already set up']);
    }
    if (db_one("SELECT 1 FROM accounts WHERE kind = 'admin' LIMIT 1")) {
        $pdo->query("SELECT RELEASE_LOCK('kbc_setup')");
        respond(409, ['success' => false, 'error' => 'Already set up']);
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    $id = db_insert("INSERT INTO accounts (kind, login_id, email, password_hash, name, status, email_verified_at, last_login_at)
        VALUES ('admin', ?, ?, ?, ?, 'active', NOW(), NOW())", [$f['login_id'], $f['email'], $hash, $f['name']]);
    db_exec('INSERT INTO account_roles (account_id, role_id) SELECT ?, id FROM admin_roles WHERE is_system = 1', [$id]);
    $pdo->commit();
    $pdo->query("SELECT RELEASE_LOCK('kbc_setup')");
    admin_session_login($id, $hash);
    audit('account.setup', 'account:' . $id, ['login_id' => $f['login_id']]);
    rate_limit_reset($config, 'login');
    respond(200, ['success' => true]);
}

function do_token_accept(array $config, array $input): void
{
    need_db();
    if (!rate_limit_ok($config, 'login', 10)) {
        respond(429, ['success' => false, 'error' => 'Too many attempts']);
    }
    $t = find_auth_token((string) ($input['token'] ?? ''));
    if (!$t) {
        respond(404, ['success' => false, 'error' => 'Invalid token']);
    }
    $password = (string) ($input['password'] ?? '');
    if (!valid_password($password)) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['password']]);
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $pdo = db();
    $pdo->beginTransaction();
    // 동시에 두 번 눌러도 토큰은 한 번만
    if (!db_exec('UPDATE auth_tokens SET used_at = now() WHERE id = ? AND used_at IS NULL', [$t['token_id']])) {
        $pdo->rollBack();
        respond(404, ['success' => false, 'error' => 'Invalid token']);
    }
    db_exec("UPDATE accounts SET password_hash = ?, status = 'active', email_verified_at = COALESCE(email_verified_at, now()), last_login_at = now() WHERE id = ?", [$hash, $t['id']]);
    $pdo->commit();
    admin_session_login((int) $t['id'], $hash);
    audit($t['purpose'] === 'invite' ? 'account.invite_accept' : 'account.password_reset', 'account:' . $t['id'], null, (int) $t['id']);
    respond(200, ['success' => true]);
}

/** 비밀번호 찾기: 계정 유무와 관계없이 같은 응답 (아이디가 있는지 알려주지 않음) */
function do_forgot(array $config, array $input): void
{
    need_db();
    if (!rate_limit_ok($config, 'forgot', 5)) {
        respond(429, ['success' => false, 'error' => 'Too many attempts']);
    }
    $login = strtolower(clean_text($input['login'] ?? '', 200));
    $a = $login === '' ? null : db_one("SELECT id, login_id, name, email FROM accounts WHERE kind = 'admin' AND status = 'active' AND (login_id = ? OR email = ?)", [$login, $login]);
    if ($a) {
        $token = create_auth_token('password_reset', (int) $a['id'], $a['email'], RESET_HOURS);
        send_account_mail($config, $a, 'password_reset', $token);
        audit('account.password_reset_request', 'account:' . $a['id'], null, (int) $a['id']);
    }
    respond(200, ['success' => true]);
}

// ---------- 관리자 계정 ----------

/** 이름·이메일·아이디 정리. 틀리면 422 */
function clean_account_input(array $input, bool $withLoginId): array
{
    $f = [
        'name' => clean_text($input['name'] ?? '', 50),
        'email' => strtolower((string) filter_var(clean_text($input['email'] ?? '', 200), FILTER_VALIDATE_EMAIL)),
    ];
    $bad = array_keys(array_filter(['name' => $f['name'] === '', 'email' => $f['email'] === '']));
    if ($withLoginId) {
        $f['login_id'] = strtolower(clean_text($input['login_id'] ?? '', 30));
        if (!preg_match(LOGIN_ID_PATTERN, $f['login_id'])) {
            $bad[] = 'login_id';
        }
    }
    if ($bad) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $bad]);
    }
    return $f;
}

/** 아이디·이메일 중복이면 409 */
function assert_account_unique(string $email, ?string $loginId, int $exceptId = 0): void
{
    $dup = [];
    if ($loginId !== null && db_one('SELECT 1 FROM accounts WHERE login_id = ? AND id <> ?', [$loginId, $exceptId])) {
        $dup[] = 'login_id';
    }
    if (db_one("SELECT 1 FROM accounts WHERE kind = 'admin' AND email = ? AND id <> ?", [$email, $exceptId])) {
        $dup[] = 'email';
    }
    if ($dup) {
        respond(409, ['success' => false, 'error' => 'Duplicate', 'fields' => $dup]);
    }
}

/** 요청의 role_ids 중 실제 있는 역할만 */
function clean_role_ids($raw): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : []))));
    if (!$ids) {
        return [];
    }
    return array_map('intval', array_column(db_all('SELECT id FROM admin_roles WHERE id IN (' . db_in($ids) . ')', $ids), 'id'));
}

/** 작업 기록용 역할 이름 (번호 순) */
function role_names(array $ids): array
{
    if (!$ids) {
        return [];
    }
    return array_column(db_all('SELECT name FROM admin_roles WHERE id IN (' . db_in($ids) . ') ORDER BY id', array_values($ids)), 'name');
}

function system_role_ids(): array
{
    return array_map('intval', array_column(db_all('SELECT id FROM admin_roles WHERE is_system = 1'), 'id'));
}

function list_admins(): array
{
    $rows = db_all("SELECT a.id, a.login_id, a.name, a.email, a.status, DATE_FORMAT(a.last_login_at, '%Y-%m-%d %H:%i') AS last_login_at,
            DATE_FORMAT(a.created_at, '%Y-%m-%d') AS created_at, c.name AS created_by,
            GROUP_CONCAT(ar.role_id ORDER BY ar.role_id) AS role_ids
        FROM accounts a
        LEFT JOIN account_roles ar ON ar.account_id = a.id
        LEFT JOIN accounts c ON c.id = a.created_by
        WHERE a.kind = 'admin'
        GROUP BY a.id, c.name
        ORDER BY a.status = 'disabled', a.created_at");
    foreach ($rows as &$r) {
        $r['role_ids'] = $r['role_ids'] === null ? [] : array_map('intval', explode(',', $r['role_ids']));
    }
    return $rows;
}

function admin_invite(array $config, array $input): void
{
    $f = clean_account_input($input, true);
    $roleIds = clean_role_ids($input['role_ids'] ?? []);
    if (!$roleIds) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['role_ids']]);
    }
    assert_account_unique($f['email'], $f['login_id']);
    $me = current_admin();
    $pdo = db();
    $pdo->beginTransaction();
    $id = db_insert("INSERT INTO accounts (kind, login_id, email, name, status, created_by)
        VALUES ('admin', ?, ?, ?, 'invited', ?)", [$f['login_id'], $f['email'], $f['name'], $me['id']]);
    foreach ($roleIds as $rid) {
        db_exec('INSERT INTO account_roles (account_id, role_id, granted_by) VALUES (?, ?, ?)', [$id, $rid, $me['id']]);
    }
    $token = create_auth_token('invite', $id, $f['email'], INVITE_HOURS);
    $pdo->commit();
    $mail = send_account_mail($config, $f + ['id' => $id], 'invite', $token);
    audit('account.invite', 'account:' . $id, ['login_id' => $f['login_id'], 'email' => $f['email'], 'roles' => role_names($roleIds), 'mail' => $mail]);
    // 메일이 안 가면 화면에서 링크를 복사해 직접 전달할 수 있게
    respond(200, ['success' => true, 'id' => $id, 'mail' => $mail,
        'link' => $mail === 'sent' ? null : rtrim($config['site_url'], '/') . '/admin.html#invite=' . $token]);
}

function admin_update(array $input): void
{
    $id = (int) ($input['id'] ?? 0);
    $me = current_admin();
    $before = db_one("SELECT id, login_id, name, email, status FROM accounts WHERE id = ? AND kind = 'admin'", [$id]);
    if (!$before) {
        respond(404, ['success' => false, 'error' => 'Not found']);
    }
    $f = clean_account_input($input, false);
    $roleIds = clean_role_ids($input['role_ids'] ?? []);
    $status = in_array($input['status'] ?? '', ['active', 'disabled'], true) ? $input['status'] : $before['status'];
    if ($before['status'] === 'invited' && $status === 'active') {
        $status = 'invited'; // 초대 수락 전 계정은 본인이 비밀번호를 정해야 활성
    }
    if (!$roleIds) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['role_ids']]);
    }
    if ($id === (int) $me['id'] && $status === 'disabled') {
        respond(409, ['success' => false, 'error' => 'Cannot disable yourself']);
    }
    assert_account_unique($f['email'], null, $id);
    $beforeRoles = array_map('intval', array_column(db_all('SELECT role_id FROM account_roles WHERE account_id = ? ORDER BY role_id', [$id]), 'role_id'));
    // 최고관리자 역할을 빼거나 비활성화하면 남는 활성 최고관리자가 있어야 함
    $wasOwner = (bool) array_intersect($beforeRoles, system_role_ids()) && $before['status'] === 'active';
    $staysOwner = (bool) array_intersect($roleIds, system_role_ids()) && $status === 'active';
    if ($wasOwner && !$staysOwner && active_owner_count($id) === 0) {
        respond(409, ['success' => false, 'error' => 'Last owner']);
    }
    $pdo = db();
    $pdo->beginTransaction();
    db_exec('UPDATE accounts SET name = ?, email = ?, status = ? WHERE id = ?', [$f['name'], $f['email'], $status, $id]);
    db_exec('DELETE FROM account_roles WHERE account_id = ? AND role_id NOT IN (' . db_in($roleIds) . ')', array_merge([$id], $roleIds));
    foreach (array_diff($roleIds, $beforeRoles) as $rid) {
        db_exec('INSERT INTO account_roles (account_id, role_id, granted_by) VALUES (?, ?, ?)', [$id, $rid, $me['id']]);
    }
    $pdo->commit();
    sort($roleIds);
    $changes = [];
    foreach (['name' => $f['name'], 'email' => $f['email'], 'status' => $status] as $k => $v) {
        if ($before[$k] !== $v) {
            $changes[$k] = [$before[$k], $v];
        }
    }
    if ($beforeRoles !== $roleIds) {
        $changes['roles'] = [role_names($beforeRoles), role_names($roleIds)];
    }
    if ($changes) {
        audit('account.update', 'account:' . $id, $changes);
    }
    respond(200, ['success' => true]);
}

/** 초대 메일 다시 보내기 (초대 상태) 또는 비밀번호 재설정 메일 (활성 상태) */
function admin_send_link(array $config, int $id): void
{
    $a = db_one("SELECT id, login_id, name, email, status FROM accounts WHERE id = ? AND kind = 'admin'", [$id]);
    if (!$a || $a['status'] === 'disabled') {
        respond(404, ['success' => false, 'error' => 'Not found']);
    }
    $purpose = $a['status'] === 'invited' ? 'invite' : 'password_reset';
    $token = create_auth_token($purpose, $id, $a['email'], $purpose === 'invite' ? INVITE_HOURS : RESET_HOURS);
    $mail = send_account_mail($config, $a, $purpose, $token);
    audit($purpose === 'invite' ? 'account.invite_resend' : 'account.password_reset_send', 'account:' . $id, ['mail' => $mail]);
    respond(200, ['success' => true, 'purpose' => $purpose, 'mail' => $mail,
        'link' => $mail === 'sent' ? null : rtrim($config['site_url'], '/') . '/admin.html#' . ($purpose === 'invite' ? 'invite' : 'reset') . '=' . $token]);
}

// ---------- 역할 ----------

function list_roles(): array
{
    $rows = db_all("SELECT r.id, r.name, r.description, r.is_system,
            (SELECT GROUP_CONCAT(permission_key ORDER BY permission_key) FROM admin_role_permissions WHERE role_id = r.id) AS permissions,
            (SELECT count(*) FROM account_roles ar JOIN accounts a ON a.id = ar.account_id WHERE ar.role_id = r.id AND a.status <> 'disabled') AS members
        FROM admin_roles r ORDER BY r.is_system DESC, r.id");
    foreach ($rows as &$r) {
        $r['permissions'] = $r['permissions'] === null ? [] : explode(',', $r['permissions']);
        $r['members'] = (int) $r['members'];
        $r['is_system'] = (bool) $r['is_system'];
    }
    return $rows;
}

function role_save(array $input): void
{
    $id = (int) ($input['id'] ?? 0);
    $name = clean_text($input['name'] ?? '', 40);
    $desc = clean_text($input['description'] ?? '', 200);
    $all = db()->query('SELECT perm_key FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
    $perms = array_values(array_intersect($all, is_array($input['permissions'] ?? null) ? $input['permissions'] : []));
    sort($perms);
    if ($name === '') {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['name']]);
    }
    $before = $id ? db_one('SELECT id, name, description, is_system FROM admin_roles WHERE id = ?', [$id]) : null;
    if ($id && !$before) {
        respond(404, ['success' => false, 'error' => 'Not found']);
    }
    if ($before && $before['is_system']) {
        respond(409, ['success' => false, 'error' => 'System role']);
    }
    if (db_one('SELECT 1 FROM admin_roles WHERE name = ? AND id <> ?', [$name, $id])) {
        respond(409, ['success' => false, 'error' => 'Duplicate', 'fields' => ['name']]);
    }
    $pdo = db();
    $pdo->beginTransaction();
    if ($before) {
        $beforePerms = array_column(db_all('SELECT permission_key FROM admin_role_permissions WHERE role_id = ? ORDER BY permission_key', [$id]), 'permission_key');
        db_exec('UPDATE admin_roles SET name = ?, description = ? WHERE id = ?', [$name, $desc ?: null, $id]);
        db_exec('DELETE FROM admin_role_permissions WHERE role_id = ?', [$id]);
    } else {
        $beforePerms = [];
        $id = db_insert('INSERT INTO admin_roles (name, description) VALUES (?, ?)', [$name, $desc ?: null]);
    }
    foreach ($perms as $p) {
        db_exec('INSERT INTO admin_role_permissions (role_id, permission_key) VALUES (?, ?)', [$id, $p]);
    }
    $pdo->commit();
    $changes = ['added' => array_values(array_diff($perms, $beforePerms)), 'removed' => array_values(array_diff($beforePerms, $perms))];
    if ($before && $before['name'] !== $name) {
        $changes['name'] = [$before['name'], $name];
    }
    audit($before ? 'role.update' : 'role.create', 'role:' . $id, $changes + ['role' => $name]);
    respond(200, ['success' => true, 'id' => $id]);
}

function role_delete(int $id): void
{
    $r = db_one('SELECT id, name, is_system FROM admin_roles WHERE id = ?', [$id]);
    if (!$r) {
        respond(404, ['success' => false, 'error' => 'Not found']);
    }
    if ($r['is_system']) {
        respond(409, ['success' => false, 'error' => 'System role']);
    }
    if (db_one('SELECT 1 FROM account_roles WHERE role_id = ? LIMIT 1', [$id])) {
        respond(409, ['success' => false, 'error' => 'Role in use']);
    }
    db_exec('DELETE FROM admin_roles WHERE id = ?', [$id]);
    audit('role.delete', 'role:' . $id, ['role' => $r['name']]);
    respond(200, ['success' => true]);
}

// ---------- 작업 기록 ----------

function list_audit(array $input): array
{
    $per = 50;
    $page = max(1, (int) ($input['page'] ?? 1));
    $where = [];
    $params = [];
    if (!empty($input['account_id'])) {
        $where[] = 'l.account_id = ?';
        $params[] = (int) $input['account_id'];
    }
    $q = clean_text($input['q'] ?? '', 100);
    if ($q !== '') {
        $where[] = '(l.action LIKE ? OR l.target LIKE ? OR CAST(l.detail AS CHAR) LIKE ?)';
        array_push($params, "%$q%", "%$q%", "%$q%");
    }
    $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = (int) db_one("SELECT count(*) AS n FROM audit_log l $sqlWhere", $params)['n'];
    $rows = db_all("SELECT l.id, DATE_FORMAT(l.created_at, '%Y-%m-%d %H:%i:%s') AS at, l.action, l.target, l.detail, l.ip,
            a.name AS account_name, a.login_id
        FROM audit_log l LEFT JOIN accounts a ON a.id = l.account_id
        $sqlWhere ORDER BY l.id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
    foreach ($rows as &$r) {
        $r['detail'] = $r['detail'] === null ? null : json_decode($r['detail'], true);
    }
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per))];
}

/** 견적 요청 + 업체 회신 + 고객 대화를 합쳐 목록과 지표를 만듦 */
function list_quotes(array $config): array
{
    $dir = data_dir($config);
    $quotes = load_all_quotes($config);
    $operatorSet = [];
    foreach (glob($dir . '/operator-quotes-*.jsonl') ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $o = json_decode($line, true);
            if (is_array($o) && ($o['fields']['availability'] ?? '') !== 'unavailable') {
                // 같은 업체의 수정 회신은 한 곳으로
                $operatorSet[$o['ref']][company_key($o['fields']['company'] ?? '')] = true;
            }
        }
    }

    $rows = [];
    $month = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m');
    $stats = ['month' => 0, 'new' => 0, 'replied' => 0, 'quoted' => 0, 'accepted' => 0, 'booked' => 0, 'closed' => 0, 'needs_reply' => 0];
    $byEmail = [];
    foreach ($quotes as $q) {
        $e = strtolower($q['fields']['email'] ?? '');
        $byEmail[$e] = ($byEmail[$e] ?? 0) + 1;
    }
    $me = current_admin();
    $viewAll = can('quote.view_all');
    foreach ($quotes as $ref => $q) {
        $f = $q['fields'];
        $thread = load_thread($config, $ref);
        if (!$viewAll && ($thread['assigned_to']['id'] ?? null) !== $me['id']) {
            continue;
        }
        $ops = count($operatorSet[$ref] ?? []);
        // 단계: new(업체 회신 대기) → replied(업체 회신 도착, 고객 견적 전) → quoted → accepted → booked / closed
        $stage = $thread['status'] === 'requested' ? ($ops ? 'replied' : 'new') : $thread['status'];
        $lastMsg = $thread['messages'] ? end($thread['messages']) : null;
        $lastOffer = $thread['offers'] ? end($thread['offers']) : null;
        // 답장 필요: 마지막 고객 메시지 뒤에 우리 답장이나 새 견적이 없고, 종료된 건이 아닐 때
        $lastCustomer = null;
        foreach (array_reverse($thread['messages']) as $msg) {
            if ($msg['from'] === 'customer') {
                $lastCustomer = $msg['at'];
                break;
            }
            if ($msg['from'] === 'staff') {
                break;
            }
        }
        // 종료된 건이라도 고객이 다시 메시지를 보내면 답장 필요 (새 견적 요청일 수 있음)
        $needsReply = $lastCustomer !== null && !($lastOffer && $lastOffer['created_at'] >= $lastCustomer);

        $stats[$stage]++;
        $stats['needs_reply'] += $needsReply ? 1 : 0;
        $stats['month'] += strpos($q['received_at'], $month) === 0 ? 1 : 0;

        $rows[] = [
            'ref' => $ref,
            'received_at' => substr($q['received_at'], 0, 16),
            'type' => $q['type'],
            'type_label' => KO['type'][$q['type']] ?? $q['type'],
            'name' => $f['name'] ?? '',
            'org' => $f['org_name'] ?? '',
            'email' => $f['email'] ?? '',
            'lang' => strtoupper($q['lang']),
            'trip_date' => trip_date($q) ?? '',
            'pax' => $f['pax'] ?? ($q['pax_estimate'] ?? null),
            'vehicle' => vehicle_summary($q['vehicle']),
            'large' => !empty($q['large']),
            'missing' => array_map(function ($k) {
                return KO['missing'][$k];
            }, $q['missing'] ?? []),
            'operators' => $ops,
            'operator_requests' => count($thread['operator_requests'] ?? []),
            'paid' => payment_status($thread)['paid'],
            'offer' => $lastOffer ? krw((int) $lastOffer['price']) : '',
            'stage' => $stage,
            'needs_reply' => $needsReply,
            'assigned_id' => $thread['assigned_to']['id'] ?? null,
            'assigned_name' => $thread['assigned_to']['name'] ?? '',
            'last_activity' => $lastMsg['at'] ?? ($lastOffer['created_at'] ?? substr($q['received_at'], 0, 16)),
            'admin_link' => admin_link($config, $ref),
            'admin_token' => quote_token($config, $ref, 'admin'),
            'customer_link' => customer_link($config, $ref),
            'operator_link' => operator_link($config, $ref),
            'same_customer' => $byEmail[strtolower($f['email'] ?? '')] ?? 1,
            'phone' => trim(($f['phone_cc'] ?? '') . ' ' . ($f['phone'] ?? '')),
            'offer_expired' => $lastOffer && !empty($lastOffer['valid_until']) && $lastOffer['valid_until'] < (new DateTime('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d'),
        ];
    }
    // 고객 연락처 보기 권한이 없으면 이메일·전화는 가려서 (같은 고객 묶음은 그대로)
    if (!can('quote.contact')) {
        foreach ($rows as &$r) {
            $r['email'] = mask_email($r['email']);
            $r['phone'] = mask_phone($r['phone']);
        }
        unset($r);
    }
    usort($rows, function ($a, $b) {
        return strcmp($b['received_at'], $a['received_at']);
    });
    return ['stats' => $stats, 'rows' => $rows];
}

main();
