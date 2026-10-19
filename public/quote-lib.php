<?php
/**
 * quote-submit.php · operator-submit.php 공통 코드
 * 설정·보관·Slack 전송·업체 링크 토큰·견적 정책(quote-policy.json)
 */

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// PHP 경고가 JSON 응답 앞에 섞여 화면이 깨지지 않게 (오류는 서버 로그로만)
ini_set('display_errors', '0');

function respond(int $status, array $body): void
{
    // JS 없는 기본 폼처럼 HTML 로 답해야 하는 경우 (quote-submit.php 가 지정)
    if (isset($GLOBALS['kbc_render_html']) && is_callable($GLOBALS['kbc_render_html'])) {
        ($GLOBALS['kbc_render_html'])($status, $body);
        exit;
    }
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function clean_text($value, int $max): string
{
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $value) ?? '';
    return mb_substr(trim($value), 0, $max);
}

/** $max 를 주면 설정값 대신 사용 (견적 대화처럼 여러 번 주고받는 곳) */
function rate_limit_ok(array $config, string $bucket = 'quote', ?int $max = null): bool
{
    $dir = data_dir($config) . '/ratelimit';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        return true; // 기록할 곳이 없으면 막지 않음
    }
    $file = $dir . '/' . $bucket . '-' . sha1($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.json';
    $now = time();
    $window = (int) $config['rate_limit']['window'];
    $hits = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $hits = array_values(array_filter($hits, function ($ts) use ($now, $window) {
        return $ts > $now - $window;
    }));
    if (count($hits) >= ($max ?? (int) $config['rate_limit']['max'])) {
        return false;
    }
    $hits[] = $now;
    file_put_contents($file, json_encode($hits), LOCK_EX);
    return true;
}

function data_dir(array $config): string
{
    $dir = $config['data_dir'];
    if (!is_dir($dir) && @mkdir($dir, 0750, true)) {
        // 웹에서 직접 열람 차단 (Apache 2.2 / 2.4 모두)
        file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
    }
    return $dir;
}

/** 월별 JSONL 파일에 한 줄 추가. $prefix: quotes / operator-quotes */
function append_jsonl(array $config, string $prefix, array $record): void
{
    $month = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m');
    $file = data_dir($config) . '/' . $prefix . '-' . $month . '.jsonl';
    @file_put_contents($file, json_encode($record, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

/** 접수번호로 고객 견적 요청 찾기 (최신 월부터) */
function find_quote(array $config, string $ref): ?array
{
    $files = glob(data_dir($config) . '/quotes-*.jsonl') ?: [];
    rsort($files);
    foreach ($files as $file) {
        foreach (array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
            if (strpos($line, '"' . $ref . '"') === false) {
                continue;
            }
            $row = json_decode($line, true);
            if (is_array($row) && ($row['ref'] ?? '') === $ref) {
                return $row;
            }
        }
    }
    return null;
}

/** 업체 회신 링크용 비밀키: 설정값이 없으면 quote-data/secret.key 를 만들어 사용 */
function quote_secret(array $config): string
{
    if (!empty($config['secret'])) {
        return (string) $config['secret'];
    }
    $file = data_dir($config) . '/secret.key';
    if (!is_file($file)) {
        @file_put_contents($file, bin2hex(random_bytes(32)), LOCK_EX);
    }
    return trim((string) @file_get_contents($file));
}

/** 링크 종류(role)마다 다른 토큰: operator(업체) / customer(고객) / admin(담당자) */
function quote_token(array $config, string $ref, string $role = 'operator'): string
{
    return substr(hash_hmac('sha256', $role . '|' . $ref, quote_secret($config)), 0, 20);
}

function role_link(array $config, string $page, string $ref, string $role): string
{
    return rtrim($config['site_url'], '/') . '/' . $page . '?ref=' . rawurlencode($ref) . '&t=' . quote_token($config, $ref, $role);
}

function operator_link(array $config, string $ref): string
{
    return role_link($config, 'operator-quote.html', $ref, 'operator');
}

function customer_link(array $config, string $ref): string
{
    return role_link($config, 'quote-view.html', $ref, 'customer');
}

/** 담당자 링크: 관리센터 안의 상세 (로그인 세션으로 보호, 링크 자체에는 권한 없음) */
function admin_link(array $config, string $ref): string
{
    return rtrim($config['site_url'], '/') . '/admin.html#ref=' . rawurlencode($ref);
}

/** 관리센터 로그인 세션 시작 (로그인 여부는 auth-lib.php 의 current_admin()). Slack 링크로 들어와도 유지되게 Lax */
function start_admin_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_name('kbc_admin');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

/** 같은 접수번호 처리를 한 번에 하나씩 (동시 저장으로 내용이 사라지지 않게). 요청이 끝나면 자동 해제 */
function lock_thread(array $config, string $ref)
{
    $dir = data_dir($config) . '/threads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $fp = @fopen($dir . '/' . $ref . '.lock', 'c');
    if ($fp) {
        flock($fp, LOCK_EX);
    }
    return $fp;
}

function rate_limit_reset(array $config, string $bucket): void
{
    @unlink(data_dir($config) . '/ratelimit/' . $bucket . '-' . sha1($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.json');
}

function valid_ref_token(array $config, string $ref, string $token, string $role): bool
{
    return (bool) preg_match('/^KBC-\d{6}-[0-9A-F]{4}$/', $ref) && hash_equals(quote_token($config, $ref, $role), $token);
}

/** 업체 페이지(partner.html) 링크: 업체 메일 주소마다 하나. 가입·비밀번호 없이 이 링크로만 열림 */
function partner_token(array $config, string $email): string
{
    return quote_token($config, 'partner:' . strtolower(trim($email)), 'partner');
}

function partner_link(array $config, string $email): string
{
    $email = strtolower(trim($email));
    return rtrim($config['site_url'], '/') . '/partner.html?e=' . rawurlencode($email) . '&t=' . partner_token($config, $email);
}

function valid_partner_token(array $config, string $email, string $token): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL) && hash_equals(partner_token($config, $email), $token);
}

/** 업체 페이지에서 연 회신 폼: 회신 메일칸을 채워두고, 보낸 뒤 업체 페이지로 돌아갈 수 있게 */
function operator_link_for(array $config, string $ref, string $email): string
{
    $email = strtolower(trim($email));
    return operator_link($config, $ref) . '&e=' . rawurlencode($email) . '&pt=' . partner_token($config, $email);
}

/** 전체 고객 견적 요청 (접수번호 => 요청). 같은 접수번호가 여러 줄이면 마지막 줄 */
function load_all_quotes(array $config): array
{
    $quotes = [];
    foreach (glob(data_dir($config) . '/quotes-*.jsonl') ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $q = json_decode($line, true);
            if (is_array($q) && isset($q['ref'])) {
                $quotes[$q['ref']] = $q;
            }
        }
    }
    return $quotes;
}

/**
 * 업체 메일 주소 하나에 관련된 접수번호들: 요청 메일을 받은 건 + 그 주소로 회신한 건 + 확정 메일을 받은 건
 * 결과: 접수번호 => ['requested_at' => 첫 요청 시각|null, 'confirmed' => 확정 메일 받음, 'quote' => 최신 회신|null, 'quotes' => 회신 전체(오래된 순), 'thread' => 대화]
 */
function partner_refs(array $config, string $email): array
{
    $email = strtolower(trim($email));
    $out = [];
    foreach (glob(data_dir($config) . '/threads/*.json') ?: [] as $file) {
        $thread = json_decode((string) file_get_contents($file), true);
        if (!is_array($thread) || empty($thread['ref'])) {
            continue;
        }
        $requestedAt = null;
        foreach ($thread['operator_requests'] ?? [] as $r) {
            if (strtolower($r['email']) === $email) {
                $requestedAt = $r['at'];
                break;
            }
        }
        $confirmed = in_array($email, array_column($thread['operator_confirms'] ?? [], 'email'), true);
        if ($requestedAt || $confirmed) {
            $out[$thread['ref']] = ['requested_at' => $requestedAt, 'confirmed' => $confirmed, 'quote' => null, 'quotes' => [], 'thread' => $thread];
        }
    }
    foreach (glob(data_dir($config) . '/operator-quotes-*.jsonl') ?: [] as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $row = json_decode($line, true);
            if (!is_array($row) || strtolower($row['fields']['contact_email'] ?? '') !== $email) {
                continue;
            }
            $ref = $row['ref'];
            if (!isset($out[$ref])) {
                $out[$ref] = ['requested_at' => null, 'confirmed' => false, 'quote' => null, 'quotes' => [], 'thread' => load_thread($config, $ref)];
            }
            $out[$ref]['quote'] = $row; // 파일·줄 순서가 시간순이라 마지막이 최신
            $out[$ref]['quotes'][] = $row;
        }
    }
    return $out;
}

/**
 * 업체 입장에서 본 진행 상태
 * waiting(회신 필요) / replied(검토 중) / declined(불가 회신) / selected(선정, 확정 처리 중) /
 * booked(확정 운행) / done(운행 완료) / cancelled(확정 후 취소) / closed(마감: 다른 업체·종료·날짜 지남)
 *
 * 확정 운행(고객 연락처·배차 입력)은 담당자가 이 메일로 확정 메일을 보낸 건($confirmed)만.
 * 회신 폼의 업체명은 업체가 직접 적는 값이라, 이름이 같다는 것만으로는 선정 표시까지만 함
 */
function partner_stage(array $thread, ?array $mine, ?string $tripDate, bool $confirmed = false): string
{
    $offer = $thread['offers'] ? end($thread['offers']) : null;
    $named = $mine && $offer && !empty($offer['operator'])
        && company_key($offer['operator']) === company_key($mine['fields']['company'] ?? '');
    $status = $thread['status'];
    if ($confirmed && in_array($status, ['accepted', 'booked'], true)) {
        return 'booked';
    }
    if ($confirmed && $status === 'closed' && in_array($thread['closed_from'] ?? '', ['booked', 'accepted'], true)) {
        return ($thread['closed_reason'] ?? '') === '운행 완료' ? 'done' : 'cancelled';
    }
    if ($named && in_array($status, ['accepted', 'booked'], true)) {
        return 'selected';
    }
    $passed = $tripDate && $tripDate < (new DateTime('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    if (in_array($status, ['accepted', 'booked', 'closed'], true) || $passed) {
        return 'closed';
    }
    if (!$mine) {
        return 'waiting';
    }
    return ($mine['fields']['availability'] ?? '') === 'unavailable' ? 'declined' : 'replied';
}

/** 배차 정보 (업체 페이지 · 담당자 대신 입력 공통). 차량번호·기사 이름·연락처는 필수 */
function clean_dispatch(array $raw): array
{
    $out = [];
    foreach (['vehicles' => 300, 'driver_name' => 100, 'driver_phone' => 100, 'notes' => 1000] as $k => $max) {
        $v = clean_text($raw[$k] ?? '', $max);
        if ($v !== '') {
            $out[$k] = $v;
        }
    }
    $missing = array_values(array_diff(['vehicles', 'driver_name', 'driver_phone'], array_keys($out)));
    if ($missing) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $missing]);
    }
    return $out;
}

/** 확정 업체의 최신 회신 (고객 견적에 고른 업체 이름 기준) */
function chosen_operator_quote(array $config, array $thread): ?array
{
    $offer = $thread['offers'] ? end($thread['offers']) : null;
    if (!$offer || empty($offer['operator'])) {
        return null;
    }
    $key = company_key($offer['operator']);
    $found = null;
    foreach (find_operator_quotes($config, $thread['ref']) as $row) {
        if (company_key($row['fields']['company'] ?? '') === $key) {
            $found = $row;
        }
    }
    return $found;
}

/**
 * 배차 정보 저장 + Slack 알림. 이력은 dispatches[] 에 쌓고(DB dispatches 테이블과 같음), dispatch 는 최신본
 * $by: 업체 페이지에서 보낸 메일 주소 (담당자 기록이면 빈 값)
 */
function save_dispatch(array $config, array $quote, array $thread, array $dispatch, string $via, string $by = ''): void
{
    $revised = !empty($thread['dispatch']);
    $thread['dispatch'] = $dispatch + ['at' => (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i'), 'via' => $via] + ($by !== '' ? ['by' => $by] : []);
    $thread['dispatches'][] = $thread['dispatch'];
    save_thread($config, $thread);
    $d = $thread['dispatch'];
    $date = trip_date($quote);
    post_slack_blocks($config, '🚌 배차 정보' . ($revised ? ' 수정' : '') . ' ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '🚌 *배차 정보' . ($revised ? ' 수정' : ' 도착') . '*' . ($via === 'staff' ? ' (담당자 기록)' : '') . ' · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name'])
            . ($date ? ' · ' . ko_date($date) : '') . "\n"
            . '*차량*: ' . slack_escape($d['vehicles']) . "\n*기사*: " . slack_escape($d['driver_name'] . ' ' . $d['driver_phone'])
            . (isset($d['notes']) ? "\n*메모*: " . slack_escape($d['notes']) : '') . "\n"
            . '→ 출발 전 고객에게 기사·차량 안내를 보내주세요.']],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . admin_link($config, $quote['ref']) . '|담당자 화면>']]],
    ]);
}

/** 같은 업체 판별용: 공백·(주)·주식회사 무시 */
function company_key(string $name): string
{
    return mb_strtolower(preg_replace('/\s+|\(주\)|㈜|주식회사/u', '', $name));
}

/** 고객과 주고받는 견적·메시지 (접수번호당 파일 하나) */
function load_thread(array $config, string $ref): array
{
    $file = data_dir($config) . '/threads/' . $ref . '.json';
    $thread = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($thread) ? $thread : ['ref' => $ref, 'status' => 'requested', 'offers' => [], 'messages' => []];
}

function save_thread(array $config, array $thread): void
{
    $dir = data_dir($config) . '/threads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    file_put_contents($dir . '/' . $thread['ref'] . '.json', json_encode($thread, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

/** 접수번호에 대한 업체 회신 전체 (오래된 순) */
function find_operator_quotes(array $config, string $ref): array
{
    $files = glob(data_dir($config) . '/operator-quotes-*.jsonl') ?: [];
    sort($files);
    $out = [];
    foreach ($files as $file) {
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (strpos($line, '"' . $ref . '"') === false) {
                continue;
            }
            $row = json_decode($line, true);
            if (is_array($row) && ($row['ref'] ?? '') === $ref) {
                $out[] = $row;
            }
        }
    }
    return $out;
}

/** 메일 발송. 결과: sent / failed / off  (log: 실제로 보내지 않고 서버 로그에 출력, 로컬 확인용) */
function send_mail(array $config, string $to, string $subject, string $body): string
{
    $mc = $config['mail'];
    if ($mc['driver'] === 'log') {
        error_log("\n━━━━━━━━ 메일 (로컬, 실제 발송 안 함) ━━━━━━━━\nTo: {$to}\nSubject: {$subject}\n\n{$body}\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        return 'sent';
    }
    if ($mc['driver'] === 'resend') {
        $payload = ['from' => $mc['from'], 'to' => [$to], 'subject' => $subject, 'text' => $body, 'reply_to' => $mc['reply_to']];
        if (!empty($mc['bcc'])) {
            $payload['bcc'] = [$mc['bcc']];
        }
        $res = http_post('https://api.resend.com/emails', json_encode($payload, JSON_UNESCAPED_UNICODE), [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $mc['resend_api_key'],
        ]);
        return $res['status'] >= 200 && $res['status'] < 300 ? 'sent' : 'failed';
    }
    if ($mc['driver'] === 'mail') {
        $headers = [
            'From: ' . $mc['from'],
            'Reply-To: ' . $mc['reply_to'],
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        if (!empty($mc['bcc'])) {
            $headers[] = 'Bcc: ' . $mc['bcc'];
        }
        return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers)) ? 'sent' : 'failed';
    }
    return 'off';
}

/** 고객에게 보이는 견적 정책 (폼·확인 메일 공통). 파일이 없으면 빈 정책 */
function load_policy(): array
{
    $file = __DIR__ . '/quote-policy.json';
    $policy = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($policy) ? $policy : [];
}

// 차종 목록 (고객 선택·자동 추천·업체 회신 공통, quote-form.js VEHICLES 와 같은 값)
// seats = 표기 좌석(기사석 포함) → 승객은 seats - 1. bags = 대형 캐리어 기준 적재 참고값.
// auto = 자동 추천 대상. 프리미엄 차종은 고객이 직접 고를 때만 씀
const VEHICLE_TYPES = [
    'sedan' => ['seats' => 4, 'bags' => 2, 'auto' => true,
        'name' => ['en' => 'Sedan with driver', 'ko' => '기사 포함 세단', 'ja' => 'ドライバー付きセダン', 'zh' => '带司机轿车']],
    'van7' => ['seats' => 7, 'bags' => 4, 'auto' => true,
        'name' => ['en' => '7-seat minivan', 'ko' => '7인승 미니밴', 'ja' => '7人乗りミニバン', 'zh' => '7座商务车']],
    'van9' => ['seats' => 9, 'bags' => 6, 'auto' => true,
        'name' => ['en' => '9-seat premium van', 'ko' => '9인승 프리미엄 밴', 'ja' => '9人乗りプレミアムバン', 'zh' => '9座豪华商务车']],
    'mini15' => ['seats' => 15, 'bags' => 10, 'auto' => true,
        'name' => ['en' => '15-seat minibus', 'ko' => '15인승 미니버스', 'ja' => '15人乗りマイクロバス', 'zh' => '15座中巴']],
    'prem20' => ['seats' => 20, 'bags' => 15, 'auto' => false,
        'name' => ['en' => '20-seat premium bus', 'ko' => '20인승 프리미엄 버스', 'ja' => '20人乗りプレミアムバス', 'zh' => '20座豪华巴士']],
    'mini25' => ['seats' => 25, 'bags' => 12, 'auto' => true,
        'name' => ['en' => '25-seat minibus', 'ko' => '25인승 미니버스', 'ja' => '25人乗りマイクロバス', 'zh' => '25座中巴']],
    'limo28' => ['seats' => 28, 'bags' => 20, 'auto' => true,
        'name' => ['en' => '28-seat luxury (limousine) coach', 'ko' => '28인승 우등·리무진 버스', 'ja' => '28人乗りデラックス（リムジン）バス', 'zh' => '28座豪华大巴']],
    'bus45' => ['seats' => 45, 'bags' => 45, 'auto' => true,
        'name' => ['en' => '45-seat coach', 'ko' => '44·45인승 대형버스', 'ja' => '45人乗り大型バス', 'zh' => '45座大巴']],
];

/** 차종 이름. 키('limo28') 또는 예전 기록의 좌석 수('28') 모두 받음 */
function vehicle_name($key, string $lang = 'ko'): string
{
    $key = (string) $key;
    if (!isset(VEHICLE_TYPES[$key]) && ctype_digit($key)) {
        foreach (VEHICLE_TYPES as $k => $v) {
            if ($v['seats'] === (int) $key) {
                $key = $k;
                break;
            }
        }
    }
    if (isset(VEHICLE_TYPES[$key])) {
        return VEHICLE_TYPES[$key]['name'][$lang] ?? VEHICLE_TYPES[$key]['name']['en'];
    }
    if (!ctype_digit($key)) {
        return ['en' => 'Bus', 'ko' => '버스', 'ja' => 'バス', 'zh' => '巴士'][$lang] ?? 'Bus';
    }
    return ['en' => $key . '-seat bus', 'ko' => $key . '인승', 'ja' => $key . '人乗りバス', 'zh' => $key . '座巴士'][$lang] ?? $key;
}

/** 고객에게 보이는 차량 문구 (고객 언어): "25-seat minibus × 1" / "25인승 미니버스 1대" */
function vehicle_label(string $key, int $count, string $lang): string
{
    $name = vehicle_name($key, $lang);
    return $name . (['en' => ' × ' . $count, 'ko' => ' ' . $count . '대', 'ja' => ' ' . $count . '台', 'zh' => ' ' . $count . '辆'][$lang] ?? ' × ' . $count);
}

/** 견적 요청의 추천/선택 차량 한 줄 (한국어, 목록·슬랙용) */
function vehicle_summary(?array $v): string
{
    if (!$v) {
        return '';
    }
    return vehicle_name($v['key'] ?? $v['seats']) . ' × ' . $v['count'] . (!empty($v['chosen']) ? ' (고객 선택)' : '');
}

const KO = [
    'type' => ['airport' => '공항 픽업·샌딩', 'transfer' => '1회 이동', 'day' => '하루 대절', 'multi' => '여러 날 대절', 'other' => '기타·미정 문의'],
    'airport' => ['icn1' => '인천공항 T1', 'icn2' => '인천공항 T2', 'gmp' => '김포공항', 'pus' => '김해공항', 'cju' => '제주공항', 'port' => '인천 크루즈터미널', 'other' => '공항 미정'],
    'missing' => ['airport' => '공항', 'flight' => '편명', 'luggage' => '짐 개수', 'places' => '방문지', 'date' => '날짜', 'pax' => '인원', 'stay' => '숙소·지역', 'time' => '시간'],
    // 예전 접수 건 표시용 (지금 폼은 옵션 없이 기타 요청사항으로 받음)
    'opt' => ['opt_en_driver' => '영어 가능 기사', 'opt_guide' => '영어 가이드/코디네이터', 'opt_child_seat' => '유아 카시트', 'opt_wheelchair' => '휠체어 이용자', 'opt_invoice' => '세금계산서·인보이스'],
    'special' => ['sp_sports' => '스포츠 장비', 'sp_ski' => '스키/스노보드', 'sp_stroller' => '유모차'],
    'lang' => ['en' => '영어', 'ko' => '한국어', 'ja' => '일본어', 'zh' => '중국어'],
    'cost' => ['vehicle' => '차량', 'driver' => '기사', 'fuel' => '유류비', 'tolls' => '톨비', 'parking' => '주차비', 'insurance' => '보험',
        'vat' => '부가세', 'driver_meals' => '기사 식대', 'driver_lodging' => '기사 숙박', 'overtime' => '초과 시간', 'entrance_fees' => '입장료', 'guide' => '가이드'],
];

/**
 * 업체에 그대로 전달할 요청서 (고객 이름·연락처는 넣지 않음)
 * 맨 위에 견적 가능 상태(🟢/🟡)와 확인 필요 항목, 날짜에는 요일과 D-day,
 * 차량 추천에는 근거(인원·짐)를 붙여 업체가 원문을 읽지 않아도 견적을 낼 수 있게 함.
 * 머리·운행 내용·차종·회신 요청을 빈 줄로 나누고, 긴 설명은 한 줄에 하나씩 · 목록으로.
 * $forQuote = false 이면 운행 내용만 (업체 확정 메일용)
 */
function operator_sheet(array $q, bool $forQuote = true): string
{
    $f = $q['fields'];
    $lines = [];
    switch ($q['type']) {
        case 'airport':
            $ap = ($f['ap_airport'] ?? '') === 'other' && isset($f['ap_airport_other']) ? $f['ap_airport_other'] . ' (고객 입력)' : KO['airport'][$f['ap_airport'] ?? 'other'];
            $dir = $f['ap_direction'] ?? 'pickup';
            $flight = isset($f['ap_flight']) ? ' · 편명 ' . $f['ap_flight'] : '';
            if ($dir === 'dropoff') {
                $lines[] = '일정: ' . ko_date_d($f['ap_date'], $f['ap_time']) . ' 항공편 출발' . $flight . night_flag($f['ap_time']);
                $lines[] = '  → 공항 도착 목표 ' . airport_target($f['ap_date'], $f['ap_time'], $f['ap_airport'] ?? '') . ' (픽업 시각은 이동 시간 고려해 업체 판단)';
                $lines[] = '구간: ' . $f['ap_place'] . ' → ' . $ap;
            } else {
                $lines[] = '도착: ' . ko_date_d($f['ap_date'], $f['ap_time']) . ' 항공편 도착' . $flight . night_flag($f['ap_time']);
                $lines[] = '구간: ' . $ap . ' → ' . $f['ap_place'];
            }
            if ($dir === 'both' && isset($f['ap_return_date'])) {
                $rf = isset($f['ap_return_flight']) ? ' · 편명 ' . $f['ap_return_flight'] : '';
                $lines[] = '출국: ' . ko_date_d($f['ap_return_date'], $f['ap_return_time'] ?? '') . ' 항공편 출발' . $rf;
                if (isset($f['ap_return_time'])) {
                    $lines[] = '  → 공항 도착 목표 ' . airport_target($f['ap_return_date'], $f['ap_return_time'], $f['ap_airport'] ?? '');
                }
                $lines[] = '구간: ' . $f['ap_place'] . ' → ' . $ap;
            }
            if (!empty($f['ap_split'])) {
                $lines[] = '분할 도착: ' . ($f['ap_split_detail'] ?? '있음 (상세 미기재)') . ' → 1대 대기 또는 2회 운행, 업체 판단';
            }
            break;
        case 'transfer':
            $lines[] = '일정: ' . ko_date_d($f['tr_date'], $f['tr_time']) . ' 픽업';
            $stops = array_values(array_filter([$f['tr_stop1'] ?? '', $f['tr_stop2'] ?? '', $f['tr_stop3'] ?? '']));
            $lines[] = '구간: ' . implode(' → ', array_merge([$f['tr_from']], $stops, [$f['tr_to']]));
            if (!empty($f['tr_roundtrip'])) {
                $lines[] = '복귀: ' . ko_date_d($f['tr_return_date'] ?? '', $f['tr_return_time'] ?? '') . ' · ' . $f['tr_to'] . ' → ' . $f['tr_from'];
                $lines[] = !empty($f['tr_wait']) ? '대기: 복귀 때까지 차량 현장 대기 필요' : '대기: 필요 없음 (갈 때·올 때 따로 운행 가능)';
            } else {
                $lines[] = '편도 (복귀 없음)';
            }
            break;
        case 'day':
            $hours = (int) ($f['dy_hours'] ?? 0);
            $end = $hours ? '~' . time_plus($f['dy_time'], $hours * 60) : '';
            $lines[] = '일정: ' . ko_date($f['dy_date'], $f['dy_time']) . $end . ' (약 ' . ($hours ?: '?') . '시간' . ($hours >= 12 ? ' 이상' : '') . ')' . d_day_suffix($f['dy_date']);
            $lines[] = '출발: ' . $f['dy_start'] . ' (종료도 출발지 기준)';
            if (isset($f['dy_places'])) {
                $lines[] = '방문지: ' . $f['dy_places'];
            }
            break;
        default:
            if (isset($f['mt_start'])) {
                $days = isset($f['mt_end']) ? (int) round((strtotime($f['mt_end']) - strtotime($f['mt_start'])) / 86400) + 1 : null;
                $lines[] = '기간: ' . ko_date($f['mt_start']) . (isset($f['mt_end']) ? ' ~ ' . ko_date($f['mt_end']) . ' · ' . $days . '일' : ' 시작 (종료일 미기재)') . d_day_suffix($f['mt_start']);
            }
            $lines[] = '일정: 아래 고객 일정 원문 참고';
            if ($q['type'] === 'multi') {
                $lines[] = '기사 숙박: ' . lodging_hint($f) . ' (숙박비·식대 포함 여부를 적어주세요)';
            }
    }

    if (isset($f['pax'])) {
        $bags = [];
        foreach (['bags_large' => '대형 캐리어', 'bags_carry' => '기내용', 'golf' => '골프백'] as $k => $label) {
            if (!empty($f[$k])) {
                $bags[] = $label . ' ' . $f[$k];
            }
        }
        foreach (KO['special'] as $k => $label) {
            if (!empty($f[$k])) {
                $bags[] = $label;
            }
        }
        if (isset($f['mt_luggage'])) {
            $bags[] = ['none' => '짐 없음', 'one' => '1인 캐리어 1개 정도', 'many' => '짐 많음·특수 짐 있음'][$f['mt_luggage']];
        }
        $bagsEntered = isset($f['bags_large']) || isset($f['bags_carry']) || isset($f['golf']) || isset($f['mt_luggage']);
        $lines[] = '인원: ' . $f['pax'] . '명' . ($bags ? ' · ' . implode(' · ', $bags) : ($bagsEntered ? ' · 짐 없음' : ' · 짐 미기재'));
    }
    $opts = [];
    foreach (KO['opt'] as $k => $label) {
        if (!empty($f[$k])) {
            $opts[] = $label;
        }
    }
    if ($opts) {
        $lines[] = '요청: ' . implode(', ', $opts);
    }
    if (isset($f['notes'])) {
        $lines[] = '기타: ' . $f['notes'];
    }
    if (isset($f['large_note'])) {
        $lines[] = '대형 단체 메모: ' . $f['large_note'];
    }
    if (!$forQuote) {
        return implode("\n", $lines);
    }

    $blocks = [
        '[견적 요청] ' . KO['type'][$q['type']] . ' · ' . $q['ref'] . "\n" . sheet_status($q, $q['missing'] ?? []),
        implode("\n", $lines),
    ];
    $v = $q['vehicle'] ?? null;
    if ($v) {
        $name = vehicle_name($v['key'] ?? $v['seats']);
        $vl = [(!empty($v['chosen']) ? '고객 선택 차종: ' : '추천 차종 (참고): ') . $name . ' ' . $v['count'] . '대'];
        if (!empty($v['alt'])) {
            $vl[] = '  또는 ' . vehicle_name('bus45') . ' ' . $v['alt']['big'] . '대 + ' . vehicle_name($v['alt']['key'] ?? $v['alt']['seats']) . ' 1대';
        }
        if (!empty($v['chosen'])) {
            $vl[] = '  · 고객이 직접 고름. 다른 차종이 맞으면 대안으로 함께 제시해 주세요';
        }
        if (isset($v['pax'])) {
            $vl[] = '  · 인원 ' . $v['pax'] . '명' . ($v['bags'] ? ' + 짐 약 ' . $v['bags'] . '개 분량' : '') . ' 기준'
                . ($v['bags'] && !empty($v['assumed']) ? ' (1인 1개 가정)' : '');
        }
        // 정원 때문에 판단이 갈리는 경우(여러 대이거나 정원에 딱 맞는 인원)에만 기사석 설명
        if (isset($v['pax']) && ($v['count'] > 1 || $v['pax'] >= $v['seats'] - 1)) {
            $vl[] = '  · 좌석 수는 기사석 포함 표기 (' . $v['seats'] . '인승 = 승객 ' . ($v['seats'] - 1) . '명)';
        }
        if (in_array($q['type'], ['multi', 'other'], true)) {
            $vl[] = '  · 동시 운행·조 분리 여부는 원문 확인';
        }
        $blocks[] = implode("\n", $vl);
    }
    $ask = [
        'airport' => ['총액 (부가세 포함 여부)', '톨비·주차비 포함 여부', '공항 무료 대기 시간과 이후 대기비', '심야·새벽 할증', '취소 규정'],
        'transfer' => ['총액 (부가세 포함 여부)', '톨비·주차비 포함 여부', '대기 요금 (대기가 있으면)', '취소 규정'],
        'day' => ['총액 (부가세 포함 여부)', '톨비·주차비 포함 여부', '기본 시간·거리와 초과 요금', '취소 규정'],
    ][$q['type']] ?? ['총액 (부가세 포함 여부)', '톨비·주차비·유류비·기사 식대/숙박 포함 여부', '1일 기본 시간과 초과 요금', '예약금·취소 규정', '차량 연식·사진'];
    $blocks[] = "회신 요청\n  · " . implode("\n  · ", $ask);
    return implode("\n\n", $blocks);
}

/** 요청서 상태 줄: 🔴(견적 전에 꼭 확인) / 🟡(가정하고 견적 가능) / 🟢 + 긴급(D-7 이내) */
function sheet_status(array $q, array $missing): string
{
    $f = $q['fields'];
    $critical = [];
    $airportUnknown = $q['type'] === 'airport' && ($f['ap_airport'] ?? '') === 'other' && !isset($f['ap_airport_other']);
    if ($airportUnknown) {
        $critical[] = '공항 미정';
    }
    $date = $f['ap_date'] ?? $f['tr_date'] ?? $f['dy_date'] ?? $f['mt_start'] ?? null;
    $days = $date ? days_until($date) : null;
    if ($days !== null && $days < 0) {
        $critical[] = '지난 날짜';
    }
    $labels = array_map(function ($k) {
        return KO['missing'][$k];
    }, array_values(array_diff($missing, $airportUnknown ? ['airport'] : [])));
    $urgent = $days !== null && $days >= 0 && $days <= 7 ? "\n  🔴 긴급 D-" . $days . ', 빠른 회신 부탁드립니다' : '';
    if ($critical) {
        return '상태: 🔴 견적 전 확인 필요 (' . implode(', ', array_merge($critical, $labels)) . ')' . $urgent;
    }
    if ($labels) {
        return '상태: 🟡 확인 필요 ' . count($labels) . '건 (' . implode(', ', $labels) . ")\n  → 가정을 적어서 견적 주셔도 됩니다" . $urgent;
    }
    return '상태: 🟢 견적에 필요한 정보가 모두 있습니다' . $urgent;
}

function days_until(string $date): ?int
{
    $tz = new DateTimeZone('Asia/Seoul');
    $d = DateTime::createFromFormat('!Y-m-d', $date, $tz);
    return $d ? (int) (new DateTime('today', $tz))->diff($d)->format('%r%a') : null;
}

function d_day_suffix(string $date): string
{
    $days = days_until($date);
    if ($days === null) {
        return '';
    }
    return $days < 0 ? ' · ⚠ 지난 날짜' : ($days === 0 ? ' · ⚠ 오늘' : ' · D-' . $days);
}

/** 원문 지명으로 기사 숙박 가능성 추정 (업계 관행: 수도권은 출퇴근, 지방 체류는 숙박) */
function lodging_hint(array $f): string
{
    $text = $f['mt_itinerary'] ?? '';
    $regional = [
        '부산' => 'busan|부산|釜山', '제주' => 'jeju|제주|済州|济州', '경주' => 'gyeongju|경주|慶州|庆州', '전주' => 'jeonju|전주|全州', '강릉' => 'gangneung|강릉|江陵',
        '속초' => 'sokcho|속초|束草', '춘천' => 'chuncheon|춘천|春川', '여수' => 'yeosu|여수|麗水|丽水', '대구' => 'daegu|대구|大邱', '천안' => 'cheonan|천안|天安',
        '대전' => 'daejeon|대전', '광주' => 'gwangju|광주', '평창' => 'pyeongchang|평창', '안동' => 'andong|안동', '영주' => 'yeongju|영주',
        '연천' => 'yeoncheon|연천', '통영' => 'tongyeong|통영', '목포' => 'mokpo|목포', '청주' => 'cheongju|청주', '단양' => 'danyang|단양',
    ];
    $found = [];
    foreach ($regional as $name => $re) {
        $parts = explode('|', $re);
        $en = array_shift($parts);
        if (preg_match('/\b' . $en . '\b|' . implode('|', $parts) . '/iu', $text)) {
            $found[] = $name;
        }
    }
    $nights = isset($f['mt_start'], $f['mt_end']) ? (int) round((strtotime($f['mt_end']) - strtotime($f['mt_start'])) / 86400) : null;
    if ($found) {
        return '지방 숙박 예상 (원문 지명: ' . implode(', ', $found) . ($nights ? ', 최대 ' . $nights . '박' : '') . ')';
    }
    return '수도권 일정으로 보임 (출퇴근 가능성, 원문 확인)';
}

/** "2026-10-21(수) 12:40 · D-2" (지난 날짜·당일은 ⚠ 표시) */
function ko_date_d(string $date, string $time = ''): string
{
    $base = ko_date($date, $time);
    $tz = new DateTimeZone('Asia/Seoul');
    $d = DateTime::createFromFormat('!Y-m-d', $date, $tz);
    if (!$d) {
        return $base;
    }
    $diff = (int) (new DateTime('today', $tz))->diff($d)->format('%r%a');
    if ($diff < 0) {
        return $base . ' · ⚠ 지난 날짜';
    }
    return $base . ($diff === 0 ? ' · ⚠ 오늘' : ' · D-' . $diff);
}

function time_minus(string $time, int $minutes): string
{
    $t = DateTime::createFromFormat('H:i', $time);
    return $t ? $t->modify('-' . $minutes . ' minutes')->format('H:i') : $time;
}

function time_plus(string $time, int $minutes): string
{
    $t = DateTime::createFromFormat('H:i', $time);
    return $t ? $t->modify('+' . $minutes . ' minutes')->format('H:i') : $time;
}

/** 공항 도착 목표: 국제선(인천·크루즈) 3시간 전, 국내선 1시간 30분 전. 날짜가 바뀌면 날짜까지 표시 */
function airport_target(string $date, string $time, string $airport): string
{
    $minutes = in_array($airport, ['gmp', 'pus', 'cju'], true) ? 90 : 180;
    $dt = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time, new DateTimeZone('Asia/Seoul'));
    if (!$dt) {
        return time_minus($time, $minutes);
    }
    $target = (clone $dt)->modify('-' . $minutes . ' minutes');
    $label = $minutes === 90 ? '출발 1시간 30분 전, 국내선 기준' : '출발 3시간 전, 국제선 기준';
    if ($target->format('Y-m-d') !== $date) {
        $days = ['일', '월', '화', '수', '목', '금', '토'];
        return '⚠ 전날 ' . $target->format('m-d') . '(' . $days[(int) $target->format('w')] . ') ' . $target->format('H:i') . ' (' . $label . ')';
    }
    return $target->format('H:i') . ' (' . $label . ')';
}

/** 심야·새벽(22시~06시) 운행 표시 */
function night_flag(string $time): string
{
    $h = (int) substr($time, 0, 2);
    return ($h >= 22 || $h < 6) ? ' · 🌙 심야·새벽 운행' : '';
}

/** 업체 견적 필드 (업체 회신 폼 · 담당자 직접 입력 공통) */
const OPERATOR_SPEC = [
    'company' => ['text', 100], 'contact_name' => ['text', 50], 'contact_phone' => ['text', 30], 'contact_email' => ['email'],
    'availability' => ['enum', ['available', 'partial', 'unavailable']],
    'vehicle_type' => ['enum', ['sedan', 'van7', 'van9', 'mini15', 'prem20', 'mini25', 'limo28', 'bus45', 'other']], 'vehicle_count' => ['int', 1, 50],
    'vehicle_mix' => ['text', 200], 'free_wait_min' => ['int', 0, 600], 'night_surcharge' => ['text', 100],
    'vehicle_year' => ['int', 1990, 2035], 'photos_url' => ['url'],
    'total_price' => ['krw', 1, 1000000000],
    'incl_fuel' => ['bool'], 'incl_tolls' => ['bool'], 'incl_parking' => ['bool'], 'incl_driver_meals' => ['bool'],
    'incl_driver_lodging' => ['bool'], 'incl_vat' => ['bool'], 'incl_insurance' => ['bool'],
    'extra_costs' => ['text', 500], 'base_hours' => ['int', 1, 24], 'overtime_rate' => ['krw', 0, 10000000],
    'deposit_percent' => ['int', 0, 100], 'cancel_policy' => ['text', 1000], 'valid_until' => ['date'],
    'reason' => ['text', 500], 'notes' => ['text', 1000],
];

function clean_operator_fields(array $raw): array
{
    $out = [];
    foreach (OPERATOR_SPEC as $name => $spec) {
        if (!array_key_exists($name, $raw)) {
            continue;
        }
        $v = $raw[$name];
        switch ($spec[0]) {
            case 'text':
                $v = clean_text($v, $spec[1]);
                break;
            case 'enum':
                $v = in_array((string) $v, $spec[1], true) ? (string) $v : '';
                break;
            case 'int':
                $n = preg_match('/^\s*\d+\s*$/', str_replace(',', '', (string) $v)) ? (int) str_replace(',', '', (string) $v) : null;
                $v = ($n !== null && $n >= $spec[1] && $n <= $spec[2]) ? $n : '';
                break;
            case 'krw':
                $n = parse_krw((string) $v);
                $v = ($n !== null && $n >= $spec[1] && $n <= $spec[2]) ? $n : '';
                break;
            case 'bool':
                $v = !empty($v) && $v !== '0';
                break;
            case 'date':
                $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
                break;
            case 'email':
                $v = filter_var(clean_text($v, 200), FILTER_VALIDATE_EMAIL) ?: '';
                break;
            case 'url':
                $v = clean_text($v, 500);
                $v = preg_match('#^https?://#i', $v) && filter_var($v, FILTER_VALIDATE_URL) ? $v : '';
                break;
        }
        if ($v !== '' && $v !== false) {
            $out[$name] = $v;
        }
    }
    return $out;
}

/** "1,250,000" / "1250000원" / "125만" / "1억 2천만" → 원 단위 정수 (해석 못 하면 null) */
function parse_krw(string $s): ?int
{
    $s = str_replace([',', ' ', '원', '₩', 'KRW', 'krw'], '', trim($s));
    if ($s === '') {
        return null;
    }
    if (preg_match('/^\d+$/', $s)) {
        return (int) $s;
    }
    // 예: 1억2천만, 125만, 3천5백만, 85만5천
    if (!preg_match('/^(?:(\d+(?:\.\d+)?)억)?(?:(\d+(?:\.\d+)?)천)?(?:(\d+(?:\.\d+)?)백)?(?:(\d+(?:\.\d+)?)?(만))?(?:(\d+)천)?(\d+)?$/u', $s, $m)) {
        return null;
    }
    $num = function ($i) use ($m) {
        return isset($m[$i]) && $m[$i] !== '' ? (float) $m[$i] : 0.0;
    };
    $hasMan = !empty($m[5]);
    // "천·백"이 "만" 앞에 있으면 만 단위(2천만 = 2000만), "만"이 없으면 원 단위
    $man = $hasMan ? $num(2) * 1000 + $num(3) * 100 + $num(4) : 0;
    $won = $hasMan ? $num(6) * 1000 + $num(7) : $num(2) * 1000 + $num(3) * 100 + $num(6) * 1000 + $num(7);
    $total = $num(1) * 100000000 + $man * 10000 + $won;
    return $total > 0 ? (int) round($total) : null;
}

function validate_operator(array $f): array
{
    $required = ['company', 'contact_name', 'contact_phone', 'availability'];
    if (($f['availability'] ?? '') !== 'unavailable') {
        $required = array_merge($required, ['vehicle_type', 'vehicle_count', 'total_price']);
    }
    if (($f['availability'] ?? '') === 'partial') {
        $required[] = 'notes'; // 조건부 가능이면 조건을 꼭 적게
    }
    return array_values(array_filter($required, function ($name) use ($f) {
        return !isset($f[$name]);
    }));
}

function ko_date(string $date, string $time = ''): string
{
    $ts = strtotime($date);
    if (!$ts) {
        return $date;
    }
    $days = ['일', '월', '화', '수', '목', '금', '토'];
    return $date . '(' . $days[(int) date('w', $ts)] . ')' . ($time !== '' ? ' ' . $time : '');
}

function slack_escape(string $s): string
{
    return str_replace(['&', '<', '>', '```'], ['&amp;', '&lt;', '&gt;', "'''"], $s);
}

function mb_str_split_safe(string $s, int $len): array
{
    $out = [];
    for ($i = 0, $n = mb_strlen($s); $i < $n; $i += $len) {
        $out[] = mb_substr($s, $i, $len);
    }
    return $out;
}

function http_post(string $url, string $body, array $headers): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $resBody = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => is_string($resBody) ? $resBody : ''];
}

function post_slack_blocks(array $config, string $text, array $blocks): bool
{
    if (!$config['slack_webhook_url']) {
        return false;
    }
    $res = http_post($config['slack_webhook_url'], json_encode(['text' => $text, 'blocks' => $blocks], JSON_UNESCAPED_UNICODE), ['Content-Type: application/json']);
    return $res['status'] === 200 && trim($res['body']) === 'ok';
}

/**
 * 설정 우선순위: quote_config.php > 환경 변수 > 기본값
 * 로컬 확인(scripts/dev-php.sh)은 환경 변수로 Slack·보관 위치·사이트 주소를 바꿉니다.
 */
// ---------- 표준 요금 (공항 픽업·1회 이동·하루 대절) ----------
// quote-form.js instantPrice 와 같은 규칙. 고객 화면 가격은 참고일 뿐, 접수 때 서버가 다시 계산함

function load_pricing(): array
{
    static $pricing = null;
    if ($pricing === null) {
        $defaults = json_decode((string) file_get_contents(__DIR__ . '/quote-pricing.json'), true) ?: [];
        $savedFile = data_dir(load_config()) . '/pricing.json';
        $saved = is_file($savedFile) ? json_decode((string) file_get_contents($savedFile), true) : null;
        // 관리센터 저장본 우선 (예전 형식이면 무시). 지역·공항 좌표는 항상 기본 파일 기준
        $pricing = is_array($saved) && isset($saved['rates']) ? $saved : $defaults;
        $pricing['round_to'] = $defaults['round_to'] ?? 1000; // 올림 단위·부가세율은 관리센터에서 바꾸지 않음
        $pricing['vat_percent'] = $defaults['vat_percent'] ?? 10;
        // 할증 구조가 바뀌기 전 저장본이면 기본 할증으로
        if (!isset($pricing['surcharge']['seasons'])) {
            $pricing['surcharge'] = $defaults['surcharge'] ?? [];
        }
        $pricing['zones'] = $defaults['zones'] ?? [];
        $pricing['airports'] = $defaults['airports'] ?? [];
    }
    return $pricing;
}

// ---------- 주소 검색 · 운행 거리 ----------

function places_enabled(array $config): bool
{
    return !empty($config['maps']['google_key']);
}

function http_json(string $method, string $url, array $headers, ?array $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge($headers, $body !== null ? ['Content-Type: application/json'] : []),
        CURLOPT_TIMEOUT => 10,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return [$code, is_array($data) ? $data : []];
}

/** 같은 질의는 파일 캐시 (API 비용 절약). $ttl 초 */
function geo_cache(array $config, string $key, int $ttl, callable $fetch)
{
    $dir = data_dir($config) . '/geo';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $file = $dir . '/' . sha1($key) . '.json';
    if (is_file($file) && filemtime($file) > time() - $ttl) {
        $hit = json_decode((string) file_get_contents($file), true);
        if ($hit !== null) {
            return $hit;
        }
    }
    $value = $fetch();
    if ($value !== null) {
        file_put_contents($file, json_encode($value, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
    return $value;
}

/**
 * 유료 지도 API 하루 한도 확인 + 1회 차감 (KST 날짜별 파일 카운터, 모든 요청 합계).
 * 한도에 닿으면 false 를 돌려주고, 그날 처음 닿았을 때만 Slack 에 알림.
 */
function paid_api_allowed(array $config, string $service): bool
{
    $limit = (int) ($config['maps']['daily_limit'][$service] ?? 0);
    if ($limit <= 0) {
        return true;
    }
    $dir = data_dir($config) . '/api-usage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    $day = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    $fp = @fopen($dir . '/' . $service . '-' . $day . '.txt', 'c+');
    if (!$fp) {
        return false; // 셀 수 없으면 부르지 않음 (비용 쪽으로 안전하게)
    }
    flock($fp, LOCK_EX);
    $used = (int) stream_get_contents($fp);
    $ok = $used < $limit;
    if ($ok || $used === $limit) {
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) ($used + 1));
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    if ($used === $limit) {
        post_slack_blocks($config, '⚠️ 지도 API 하루 한도 도달 (' . $service . ')', [
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
                '⚠️ *지도 API 하루 한도 도달* · ' . $service . ' ' . number_format($limit) . "회
"
                . '오늘(KST)은 주소 검색·경로 계산을 쉬고 직선거리로 계산합니다. 견적 접수는 계속됩니다.' . "
"
                . '정상 사용량이면 quote_config.php 의 maps.daily_limit 을 올리고, 아니면 봇 접근을 확인하세요.']],
        ]);
    }
    return $ok;
}

/** 구글 장소 자동완성 (한국 안). 결과: [['id', 'main', 'sub']] */
function places_autocomplete(array $config, string $input, string $lang, string $session): array
{
    if (!places_enabled($config) || mb_strlen($input) < 2) {
        return [];
    }
    return geo_cache($config, "ac|$lang|$input", 86400 * 7, function () use ($config, $input, $lang, $session) {
        if (!paid_api_allowed($config, 'google')) {
            return null;
        }
        list($code, $res) = http_json('POST', 'https://places.googleapis.com/v1/places:autocomplete',
            ['X-Goog-Api-Key: ' . $config['maps']['google_key']],
            ['input' => $input, 'languageCode' => $lang, 'includedRegionCodes' => ['kr'], 'sessionToken' => $session]);
        if ($code !== 200) {
            return null;
        }
        return array_values(array_filter(array_map(function ($s) {
            $p = $s['placePrediction'] ?? null;
            return $p ? ['id' => $p['placeId'], 'main' => $p['structuredFormat']['mainText']['text'] ?? ($p['text']['text'] ?? ''),
                'sub' => $p['structuredFormat']['secondaryText']['text'] ?? ''] : null;
        }, $res['suggestions'] ?? [])));
    }) ?? [];
}

/** 장소 ID → ['lat', 'lng', 'name'] (30일 캐시) */
function place_location(array $config, string $placeId, string $session = ''): ?array
{
    if (!places_enabled($config) || !preg_match('/^[A-Za-z0-9_-]{10,300}$/', $placeId)) {
        return null;
    }
    return geo_cache($config, "place|$placeId", 86400 * 30, function () use ($config, $placeId, $session) {
        if (!paid_api_allowed($config, 'google')) {
            return null;
        }
        list($code, $res) = http_json('GET', 'https://places.googleapis.com/v1/places/' . rawurlencode($placeId) . ($session !== '' ? '?sessionToken=' . rawurlencode($session) : ''),
            ['X-Goog-Api-Key: ' . $config['maps']['google_key'], 'X-Goog-FieldMask: id,displayName,formattedAddress,location']);
        if ($code !== 200 || !isset($res['location']['latitude'])) {
            return null;
        }
        return ['lat' => (float) $res['location']['latitude'], 'lng' => (float) $res['location']['longitude'],
            'name' => $res['displayName']['text'] ?? '', 'address' => $res['formattedAddress'] ?? ''];
    });
}

/**
 * 운행 거리(km)와 출처. 카카오모빌리티 → 구글 Routes → 직선거리 × 보정 순으로 시도 (경로 결과는 30일 캐시)
 * 결과: ['km' => float, 'source' => kakao|google|straight]
 */
function route_km(array $config, array $a, array $b): array
{
    $factor = (float) (load_pricing()['road_factor'] ?? 1.3);
    $key = sprintf('route|%.4f,%.4f|%.4f,%.4f', $a['lat'], $a['lng'], $b['lat'], $b['lng']);
    $found = geo_cache($config, $key, 86400 * 30, function () use ($config, $a, $b) {
        if (!empty($config['maps']['kakao_rest_key']) && paid_api_allowed($config, 'kakao')) {
            list($code, $res) = http_json('GET', sprintf('https://apis-navi.kakaomobility.com/v1/directions?origin=%F,%F&destination=%F,%F', $a['lng'], $a['lat'], $b['lng'], $b['lat']),
                ['Authorization: KakaoAK ' . $config['maps']['kakao_rest_key']]);
            $m = $res['routes'][0]['summary']['distance'] ?? null;
            if ($code === 200 && ($res['routes'][0]['result_code'] ?? -1) === 0 && $m) {
                return ['km' => $m / 1000, 'source' => 'kakao'];
            }
        }
        if (!empty($config['maps']['google_key']) && paid_api_allowed($config, 'google')) {
            $pt = function ($p) {
                return ['location' => ['latLng' => ['latitude' => $p['lat'], 'longitude' => $p['lng']]]];
            };
            list($code, $res) = http_json('POST', 'https://routes.googleapis.com/directions/v2:computeRoutes',
                ['X-Goog-Api-Key: ' . $config['maps']['google_key'], 'X-Goog-FieldMask: routes.distanceMeters'],
                ['origin' => $pt($a), 'destination' => $pt($b), 'travelMode' => 'DRIVE']);
            $m = $res['routes'][0]['distanceMeters'] ?? null;
            if ($code === 200 && $m) {
                return ['km' => $m / 1000, 'source' => 'google'];
            }
        }
        return null; // 캐시하지 않음 (나중에 키를 넣으면 다시 시도)
    });
    return $found ?: ['km' => road_km($a, $b, $factor), 'source' => 'straight'];
}

/** 제주 여부 (육지 ↔ 제주는 표준가 대신 견적) */
function geo_island(array $p): string
{
    return ($p['island'] ?? '') !== '' ? $p['island'] : ($p['lat'] < 34.0 ? 'jeju' : '');
}

/** 칸 이름 앞부분(ap / tr_from / tr_to / dy) → 위치: 주소 검색 장소 > 지역 선택 */
function field_location(array $config, array $f, string $prefix, string $zoneField): ?array
{
    if (!empty($f[$prefix . '_place_id'])) {
        $loc = place_location($config, $f[$prefix . '_place_id']);
        if ($loc) {
            return $loc;
        }
    }
    return load_pricing()['zones'][$f[$zoneField] ?? ''] ?? null;
}

/** 두 지점 직선거리(km) × 도로 보정 */
function road_km(array $a, array $b, float $factor): float
{
    $rad = M_PI / 180;
    $dLat = ($b['lat'] - $a['lat']) * $rad;
    $dLng = ($b['lng'] - $a['lng']) * $rad;
    $h = sin($dLat / 2) ** 2 + cos($a['lat'] * $rad) * cos($b['lat'] * $rad) * sin($dLng / 2) ** 2;
    return 6371 * 2 * asin(min(1, sqrt($h))) * $factor;
}

/** 부가세 배수 (요금표 금액은 부가세 별도 → 고객 가격·결제 금액은 부가세 포함) */
function vat_factor(array $p): float
{
    return 1 + (float) ($p['vat_percent'] ?? 10) / 100;
}

/** 1대 요금 올림 (요금표의 round_to 단위) */
function round_price(array $p, float $won): int
{
    $round = max(1, (int) ($p['round_to'] ?? 1000));
    // 10만 × 1.1 = 110000.00000000001 같은 소수 오차로 한 단위 더 올라가지 않게 원 단위로 먼저 반올림
    return (int) (ceil(round($won) / $round) * $round);
}

/** 편도 1번 요금 (부가세 포함): (편도 기본요금 + 운행 거리 × km당 요금) × 할증 배수 × 부가세 */
function one_way_price(array $p, string $vehicle, float $km, float $factor = 1.0): ?int
{
    $r = $p['rates'][$vehicle] ?? null;
    return $r ? round_price($p, ($r['one_way'] + $km * $r['per_km']) * $factor * vat_factor($p)) : null;
}

const SEASON_KEYS = ['shoulder' => '준성수기', 'peak' => '성수기', 'super' => '극성수기']; // 낮은 단계 → 높은 단계

/**
 * 한국 공휴일 [날짜 => 이름] (대체공휴일·선거일 포함, 기념일 제외).
 * 구글 대한민국 공휴일 캘린더를 7일마다 받아 캐시하고, 못 받으면 예전 캐시 → 기본 파일(holidays-kr.json) 순으로 씀
 */
function korea_holidays(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $cache = data_dir(load_config()) . '/holidays-kr.json';
    $fresh = is_file($cache) && filemtime($cache) > time() - 7 * 86400;
    if (!$fresh) {
        $ch = curl_init('https://calendar.google.com/calendar/ical/ko.south_korea%23holiday%40group.v.calendar.google.com/public/basic.ics');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true]);
        $ics = curl_exec($ch);
        $ok = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        curl_close($ch);
        $parsed = [];
        if ($ok && is_string($ics)) {
            $ics = str_replace("\r\n ", '', $ics);
            preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $events);
            foreach ($events[1] as $e) {
                // DESCRIPTION 이 "공휴일" 인 것만 (식목일·어버이날 같은 "기념일" 제외)
                if (preg_match('/DTSTART;VALUE=DATE:(\d{4})(\d{2})(\d{2})/', $e, $d) && preg_match('/DESCRIPTION:공휴일/u', $e)) {
                    $parsed["$d[1]-$d[2]-$d[3]"] = preg_match('/SUMMARY:(.*)/u', $e, $sm) ? trim($sm[1]) : '공휴일';
                }
            }
        }
        if (count($parsed) > 20) {
            ksort($parsed);
            @file_put_contents($cache, json_encode($parsed, JSON_UNESCAPED_UNICODE), LOCK_EX);
            return $list = $parsed;
        }
        if (is_file($cache)) {
            touch($cache, time() - 6 * 86400); // 실패하면 하루 뒤 다시 시도
        }
    }
    $cached = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
    if (is_array($cached) && $cached) {
        return $list = $cached;
    }
    $bundled = json_decode((string) @file_get_contents(__DIR__ . '/holidays-kr.json'), true);
    return $list = (array) ($bundled['holidays'] ?? []);
}

/**
 * 운행 날짜의 할증 배수. 시즌(준성수기·성수기·극성수기 중 해당하는 가장 높은 단계)을 먼저 곱하고,
 * 주말·공휴일이면 그 금액에 주말·공휴일 할증을 한 번 더 곱함.
 * 예: 10만 원 · 성수기 20% · 주말 10% → 10만 × 1.2 = 12만 → × 1.1 = 13만 2천
 * 결과: ['factor', 'percent'(합친 효과 %), 'parts' => [['key', 'percent']], 'labels', 'holiday' => 공휴일 이름]
 */
function date_surcharge(array $p, string $date): array
{
    $s = $p['surcharge'] ?? [];
    $parts = [];
    $holiday = '';
    if ($date === '') {
        return ['factor' => 1.0, 'percent' => 0, 'parts' => [], 'labels' => [], 'holiday' => ''];
    }
    $best = null;
    foreach ($s['seasons'] ?? [] as $season) {
        foreach ($season['periods'] ?? [] as $period) {
            if ($date >= $period['from'] && $date <= $period['to'] && ($best === null || $season['percent'] > $best['percent'])) {
                $best = $season;
            }
        }
    }
    if ($best && $best['percent'] > 0) {
        $parts[] = ['key' => $best['key'], 'percent' => (int) $best['percent']];
    }
    if (!empty($s['holidays'])) {
        $holiday = korea_holidays()[$date] ?? '';
    }
    $weekend = in_array((int) date('N', strtotime($date)), $s['weekend_days'] ?? [], true);
    if (($holiday !== '' || $weekend) && !empty($s['weekend_percent'])) {
        $parts[] = ['key' => $holiday !== '' ? 'holiday' : 'weekend', 'percent' => (int) $s['weekend_percent']];
    }
    $factor = 1.0;
    foreach ($parts as $part) {
        $factor *= 1 + $part['percent'] / 100;
    }
    return ['factor' => $factor, 'percent' => round(($factor - 1) * 100, 1), 'parts' => $parts,
        'labels' => array_column($parts, 'key'), 'holiday' => $holiday];
}

/**
 * 표준가 (부가세 포함 — 고객에게 보이는 금액 = 견적 금액 = 결제 금액).
 * 하루 대절 = 하루 기본요금, 공항·1회 이동 = 편도 요금(편도 기본 + km × km당) × 편도 횟수.
 * 주말·성수기 할증은 운행 날짜마다 적용 (왕복이면 가는 날·오는 날 따로).
 * 바로 가격을 낼 수 없으면 total = null 과 이유(reason):
 *   type(여러 날·자유 입력) · pax · vehicles(대수 초과) · date(출발 임박) · zone(위치 모름·기타 공항)
 *   island(제주 ↔ 육지) · split(일행 따로 도착) · wait(현장 대기 왕복) · price(요금표 없음)
 * 결과: ['total', 'count', 'vehicle', 'legs' => [['date', 'km', 'source', 'surcharge', 'labels', 'price']], 'hours']
 */
function instant_price(array $config, string $type, array $f, ?array $vehicle): array
{
    $p = load_pricing();
    $no = function (string $reason) {
        return ['total' => null, 'reason' => $reason];
    };
    if (!in_array($type, ['airport', 'transfer', 'day'], true) || !$p) {
        return $no('type');
    }
    if (!$vehicle || empty($vehicle['key'])) {
        return $no('pax');
    }
    if ($vehicle['count'] > (int) ($p['max_vehicles'] ?? 2)) {
        return $no('vehicles');
    }
    $dateField = ['airport' => 'ap_date', 'transfer' => 'tr_date', 'day' => 'dy_date'][$type];
    $left = isset($f[$dateField]) ? days_until($f[$dateField]) : null;
    if ($left === null || $left < (int) ($p['min_days_ahead'] ?? 2)) {
        return $no('date');
    }
    $key = $vehicle['key'];
    $count = (int) $vehicle['count'];
    $rate = $p['rates'][$key] ?? null;
    if (!$rate) {
        return $no('price');
    }
    $result = ['count' => $count, 'vehicle' => $key, 'legs' => [], 'hours' => null];

    if ($type === 'day') {
        if (!field_location($config, $f, 'dy', 'dy_zone')) {
            return $no('zone');
        }
        $sur = date_surcharge($p, $f['dy_date']);
        $unit = round_price($p, $rate['day'] * $sur['factor'] * vat_factor($p)); // 부가세 포함
        $result['hours'] = isset($f['dy_hours']) ? (int) $f['dy_hours'] : null;
        $result['legs'][] = ['date' => $f['dy_date'], 'km' => null, 'source' => null, 'surcharge' => $sur['percent'], 'parts' => $sur['parts'], 'labels' => $sur['labels'], 'price' => $unit];
        return $result + ['total' => $unit * $count];
    }

    if ($type === 'airport') {
        $airport = $p['airports'][$f['ap_airport'] ?? ''] ?? null;
        $place = field_location($config, $f, 'ap', 'ap_zone');
        if (!$airport || !$place) {
            return $no('zone');
        }
        if (geo_island($airport) !== geo_island($place)) {
            return $no('island');
        }
        if (!empty($f['ap_split'])) {
            return $no('split');
        }
        $dir = $f['ap_direction'] ?? 'pickup';
        $back = $f['ap_return_date'] ?? $f['ap_date'];
        $legs = $dir === 'pickup' ? [[$airport, $place, $f['ap_date']]] : ($dir === 'dropoff' ? [[$place, $airport, $f['ap_date']]]
            : [[$airport, $place, $f['ap_date']], [$place, $airport, $back]]);
    } else {
        $from = field_location($config, $f, 'tr_from', 'tr_from_zone');
        $to = field_location($config, $f, 'tr_to', 'tr_to_zone');
        if (!$from || !$to) {
            return $no('zone');
        }
        if (geo_island($from) !== geo_island($to)) {
            return $no('island');
        }
        if (!empty($f['tr_roundtrip']) && !empty($f['tr_wait'])) {
            return $no('wait'); // 기다렸다 돌아오는 건 하루 대절에 가까움 → 견적
        }
        $legs = !empty($f['tr_roundtrip']) ? [[$from, $to, $f['tr_date']], [$to, $from, $f['tr_return_date'] ?? $f['tr_date']]] : [[$from, $to, $f['tr_date']]];
    }
    foreach ($legs as $l) {
        $route = route_km($config, $l[0], $l[1]);
        $sur = date_surcharge($p, $l[2]);
        $result['legs'][] = ['date' => $l[2], 'km' => (int) round($route['km']), 'source' => $route['source'], 'surcharge' => $sur['percent'], 'parts' => $sur['parts'], 'labels' => $sur['labels'],
            'price' => one_way_price($p, $key, $route['km'], $sur['factor'])];
    }
    return $result + ['total' => array_sum(array_column($result['legs'], 'price')) * $count];
}

/**
 * 관리센터에서 저장하는 요금표 검증·정리: 차종별 하루 기본요금 · 편도 기본요금 · km당 요금만 받음.
 * 결과: [정리된 요금표, 오류 목록]
 */
function clean_pricing(array $in): array
{
    $defaults = json_decode((string) file_get_contents(__DIR__ . '/quote-pricing.json'), true);
    $vehicles = $defaults['vehicles_order'];
    $errors = [];
    $out = ['vehicles_order' => $vehicles, 'rates' => []];
    foreach ($vehicles as $v) {
        foreach (['day', 'one_way', 'per_km'] as $k) {
            $val = $in['rates'][$v][$k] ?? null;
            if (!is_numeric($val) || $val < 0 || $val > 100000000) {
                $errors[] = "{$k}_{$v}";
                $val = 0;
            }
            $out['rates'][$v][$k] = (int) $val;
        }
    }
    // 할증: 주말 요일·% , 성수기 % · 기간 목록
    $pct = function ($v, string $where) use (&$errors) {
        if (!is_numeric($v) || $v < 0 || $v > 300) {
            $errors[] = $where;
            return 0;
        }
        return (int) $v;
    };
    $s = $in['surcharge'] ?? [];
    $days = array_values(array_unique(array_filter(array_map('intval', (array) ($s['weekend_days'] ?? [])), function ($d) {
        return $d >= 1 && $d <= 7;
    })));
    sort($days);
    $out['surcharge'] = ['weekend_days' => $days, 'weekend_percent' => $pct($s['weekend_percent'] ?? 0, 'weekend_percent'),
        'holidays' => !empty($s['holidays']), 'seasons' => []];
    $given = [];
    foreach ((array) ($s['seasons'] ?? []) as $season) {
        $given[$season['key'] ?? ''] = $season;
    }
    foreach (SEASON_KEYS as $key => $name) {
        $in_s = $given[$key] ?? [];
        $season = ['key' => $key, 'name' => $name, 'percent' => $pct($in_s['percent'] ?? 0, "season_pct_{$key}"), 'periods' => []];
        foreach (array_values($in_s['periods'] ?? []) as $i => $period) {
            $from = (string) ($period['from'] ?? '');
            $to = (string) ($period['to'] ?? '');
            if ($from === '' && $to === '') {
                continue; // 빈 줄은 무시
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $to < $from) {
                $errors[] = "season_period_{$key}_{$i}";
            }
            $season['periods'][] = ['from' => $from, 'to' => $to];
        }
        usort($season['periods'], function ($a, $b) {
            return strcmp($a['from'], $b['from']);
        });
        $out['surcharge']['seasons'][] = $season;
    }
    foreach (['min_days_ahead', 'max_vehicles', 'round_to', 'road_factor', 'vat_percent'] as $k) {
        $out[$k] = $defaults[$k];
    }
    return [$out, $errors];
}

// ---------- 달러 병기 (참고용, 결제는 원화) ----------

/**
 * 오늘 기준환율 (1달러 = ? 원). open.er-api(매일 갱신) → 유럽중앙은행 고시(frankfurter) 순으로 받아 6시간 캐시.
 * 못 받으면 예전 캐시, 그것도 없으면 null (달러 표시 생략)
 */
function usd_rate(): ?array
{
    static $rate = false;
    if ($rate !== false) {
        return $rate;
    }
    $cache = data_dir(load_config()) . '/fx-usd.json';
    $saved = is_file($cache) ? json_decode((string) file_get_contents($cache), true) : null;
    if (is_array($saved) && filemtime($cache) > time() - 6 * 3600) {
        return $rate = $saved;
    }
    $sources = [
        ['https://open.er-api.com/v6/latest/USD', function ($d) {
            return isset($d['rates']['KRW']) ? ['krw' => (float) $d['rates']['KRW'], 'date' => date('Y-m-d', (int) ($d['time_last_update_unix'] ?? time()))] : null;
        }],
        ['https://api.frankfurter.dev/v1/latest?base=USD&symbols=KRW', function ($d) {
            return isset($d['rates']['KRW']) ? ['krw' => (float) $d['rates']['KRW'], 'date' => (string) ($d['date'] ?? date('Y-m-d'))] : null;
        }],
    ];
    foreach ($sources as list($url, $parse)) {
        list($code, $data) = http_json('GET', $url, []);
        $got = $code === 200 ? $parse($data) : null;
        if ($got && $got['krw'] > 100 && $got['krw'] < 10000) {
            @file_put_contents($cache, json_encode($got), LOCK_EX);
            return $rate = $got;
        }
    }
    if (is_array($saved)) {
        @touch($cache, time() - 5 * 3600); // 1시간 뒤 다시 시도
        return $rate = $saved;
    }
    return $rate = null;
}

/** 원화 → "$382" (반올림, 환율을 못 받으면 빈 문자열) */
function usd_text(int $krw): string
{
    $r = usd_rate();
    return $r ? '$' . number_format((int) round($krw / $r['krw'])) : '';
}

// ---------- 온라인 결제 (토스페이먼츠 결제창) ----------

/** 사용할 결제사: payverse | toss | none (키가 다 있어야 켜짐) */
function payment_driver(array $config): string
{
    $p = $config['payment'] ?? [];
    $driver = $p['driver'] ?? 'none';
    if ($driver === 'payverse' && !empty($p['payverse_mid']) && !empty($p['payverse_client_key']) && !empty($p['payverse_secret_key'])) {
        return 'payverse';
    }
    if ($driver === 'toss' && !empty($p['toss_client_key']) && !empty($p['toss_secret_key'])) {
        return 'toss';
    }
    return 'none';
}

function payment_enabled(array $config): bool
{
    return payment_driver($config) !== 'none';
}

// ---------- PayVerse (docs.payverseglobal.com) ----------

function payverse_base(array $config): string
{
    return ($config['payment']['payverse_env'] ?? '') === 'live' ? 'https://pay.payverseglobal.com' : 'https://pay-snd.payverseglobal.com';
}

function payverse_sdk_url(array $config): string
{
    return ($config['payment']['payverse_env'] ?? '') === 'live' ? 'https://ui.payverseglobal.com/js/payments.js' : 'https://ui-snd.payverseglobal.com/js/payments.js';
}

/** 금액 문자열: 소수점 끝 0 제거 (100.00 → 100, 100.90 → 100.9) — 서명 규칙 */
function payverse_amount($amount): string
{
    $s = number_format((float) $amount, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
}

/** 위변조 검증값: SHA-512( ||secretKey||값1||값2||…|| ) */
function payverse_sign(array $config, array $parts): string
{
    return hash('sha512', '||' . implode('||', array_merge([$config['payment']['payverse_secret_key']], $parts)) . '||');
}

function payverse_api(array $config, string $method, string $path, ?array $body = null): array
{
    return http_json($method, payverse_base($config) . $path,
        ['mid: ' . $config['payment']['payverse_mid'], 'clientKey: ' . $config['payment']['payverse_client_key']], $body);
}

/**
 * 결제 취소(환불). 결제를 받은 결제사로 요청. 결과: [성공 여부, 오류 메시지]
 * $idem: 같은 환불이 두 번 나가지 않게 하는 키 (토스만 지원)
 */
function payment_refund(array $config, array $p, int $amount, string $reason, string $idem): array
{
    $left = (int) $p['amount'] - (int) ($p['refunded'] ?? 0);
    if (($p['provider'] ?? 'toss') === 'payverse') {
        $reqDate = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('YmdHis');
        $amt = payverse_amount($amount);
        list($code, $res) = payverse_api($config, 'POST', '/payment/cancel', [
            'reqDate' => $reqDate, 'tid' => $p['tid'], 'currency' => $p['currency'] ?? 'KRW', 'amount' => $amt,
            'cancelReason' => mb_substr($reason, 0, 255), 'cancelWorker' => 'admin',
            'sign' => payverse_sign($config, [$config['payment']['payverse_mid'], $amt, $reqDate]),
        ]);
        $ok = $code === 200 && ($res['resultStatus'] ?? '') === 'SUCCESS';
        return [$ok, $ok ? '' : (($res['resultStatus'] ?? 'HTTP ' . $code) . ' ' . ($res['resultMessage'] ?? ''))];
    }
    $body = ['cancelReason' => mb_substr($reason, 0, 200)];
    if ($amount < $left) {
        $body['cancelAmount'] = $amount;
    }
    list($code, $res) = toss_api($config, '/v1/payments/' . rawurlencode($p['payment_key']) . '/cancel', $body, $idem);
    return [$code === 200, $code === 200 ? '' : ($res['message'] ?? ('HTTP ' . $code))];
}

/**
 * 최근 견적 대비 결제 현황.
 * next = 지금 결제할 금액, next_kind = deposit(예약금) | full(전액) | balance(잔금)
 * 정책에서 예약금을 켜면 첫 결제는 예약금(천 원 단위 올림), 이후는 남은 금액 전부
 */
function payment_status(array $thread): array
{
    $offer = $thread['offers'] ? end($thread['offers']) : null;
    $price = $offer ? (int) $offer['price'] : 0;
    $paid = 0;
    foreach ($thread['payments'] ?? [] as $p) {
        if (in_array($p['status'], ['paid', 'partial_refunded', 'refunded'], true)) {
            $paid += (int) $p['amount'] - (int) ($p['refunded'] ?? 0);
        }
    }
    $due = max(0, $price - $paid);
    $deposit = load_policy()['deposit'] ?? [];
    if ($paid === 0 && !empty($deposit['enabled']) && $price > 0) {
        $next = (int) min($due, ceil($price * (float) $deposit['percent'] / 100 / 1000) * 1000);
        $kind = $next < $due ? 'deposit' : 'full';
    } else {
        $next = $due;
        $kind = $paid > 0 ? 'balance' : 'full';
    }
    return ['price' => $price, 'paid' => $paid, 'due' => $due, 'next' => $next, 'next_kind' => $kind];
}

/** 토스페이먼츠 API 호출. 결과: [HTTP 상태, 응답 JSON] (연결 실패는 0) */
function toss_api(array $config, string $path, array $body, string $idempotencyKey = ''): array
{
    $headers = [
        'Authorization: Basic ' . base64_encode($config['payment']['toss_secret_key'] . ':'),
        'Content-Type: application/json',
    ];
    if ($idempotencyKey !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
    }
    $ch = curl_init('https://api.tosspayments.com' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_TIMEOUT => 30,
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return [$raw === false ? 0 : $code, is_array($data) ? $data : []];
}

function load_config(): array
{
    $config = [
        'slack_webhook_url' => getenv('SLACK_WEBHOOK_URL') ?: '',
        'site_url' => getenv('SITE_URL') ?: 'https://koreabuscharter.com',
        'mail' => [
            'driver' => getenv('MAIL_DRIVER') ?: 'none', // none | resend | mail | log(로컬 확인용)
            'from' => 'Korea Bus Charter <quote@koreabuscharter.com>',
            'reply_to' => 'info@koreabuscharter.com',
            'bcc' => '',
            'resend_api_key' => '',
        ],
        'data_dir' => getenv('QUOTE_DATA_DIR') ?: __DIR__ . '/quote-data',
        'secret' => '',
        'admin_password_hash' => '',     // 내부 관리자 페이지 비밀번호 해시
        'contact_phone' => '',           // 업체 요청 메일에 표시할 우리 전화번호
        'contact_kakao' => '',           // 업체 요청 메일에 표시할 카카오톡 ID/채널
        'margin_percent' => 10,           // 업체 견적 → 고객 견적 기본 마진 (담당자 화면에서 수정 가능)
        'offer_valid_days' => 7,          // 업체가 유효기간을 안 적었을 때 고객 견적 유효기간
        // 주소 검색·거리: 구글 장소 검색(Places API New) + 운행 거리(카카오모빌리티 길찾기 → 구글 Routes → 직선거리×보정 순)
        // 구글은 한국 안 자동차 경로를 주지 않는 경우가 많아 카카오 키를 권장. 둘 다 없으면 지역 선택 + 직선거리로 계산
        'maps' => [
            'google_key' => getenv('GOOGLE_MAPS_KEY') ?: '',   // 서버에서만 사용 (Places API (New), Routes API)
            'kakao_rest_key' => getenv('KAKAO_REST_KEY') ?: '', // developers.kakao.com > REST API 키 (카카오모빌리티 길찾기)
            // 하루 호출 한도 (캐시에 없어 실제로 API 를 부른 횟수, 모든 IP 합계). 넘으면 그날은 주소 검색·경로 계산을 쉬고
            // (직선거리 × 보정으로 계산) Slack 에 한 번 알림. 봇이 IP 를 바꿔가며 불러도 비용이 이 이상 나가지 않게
            'daily_limit' => ['google' => 1000, 'kakao' => 3000],
        ],
        // 온라인 결제: none(끔) | payverse(PayVerse 해외결제) | toss(토스페이먼츠)
        'payment' => [
            'driver' => getenv('PAYMENT_DRIVER') ?: 'none',
            // PayVerse: 가맹 심사 후 받는 MID · clientKey · secretKey. env 는 sandbox(테스트) | live
            'payverse_mid' => getenv('PAYVERSE_MID') ?: '',
            'payverse_client_key' => getenv('PAYVERSE_CLIENT_KEY') ?: '',
            'payverse_secret_key' => getenv('PAYVERSE_SECRET_KEY') ?: '',
            'payverse_env' => getenv('PAYVERSE_ENV') ?: 'sandbox',
            'payverse_currency' => 'KRW',  // 가맹 계약 때 지정한 통화
            // 토스페이먼츠: 개발자센터 > API 개별 연동 키
            'toss_client_key' => getenv('TOSS_CLIENT_KEY') ?: '',
            'toss_secret_key' => getenv('TOSS_SECRET_KEY') ?: '',
        ],
        // 같은 IP 10분 5건 (로컬 확인 서버는 QUOTE_RATE_MAX 로 넉넉하게)
        'rate_limit' => ['max' => (int) (getenv('QUOTE_RATE_MAX') ?: 5), 'window' => 600],
    ];
    $file = __DIR__ . '/quote_config.php';
    if (is_file($file)) {
        $custom = include $file;
        if (is_array($custom)) {
            $config = array_replace_recursive($config, $custom);
        }
    }
    if (!$config['slack_webhook_url'] && is_file(__DIR__ . '/slack_webhook_config.php')) {
        $config['slack_webhook_url'] = (string) include __DIR__ . '/slack_webhook_config.php';
    }
    if ($config['slack_webhook_url'] === 'YOUR_WEBHOOK_URL_HERE') {
        $config['slack_webhook_url'] = '';
    }
    return $config;
}
