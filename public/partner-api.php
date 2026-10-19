<?php
/**
 * 업체센터(partner.html) API. 관리센터(admin-api.php · quote-thread.php)와 같은 구조로 목록 + 상세
 *
 * GET  ?e=업체메일&t=토큰                         → 이 업체에 할당된 건 목록 + 요약 지표
 * GET  ?e=&t=&ref=KBC-...                         → 한 건 상세 (요청서 · 내 회신 이력 · 확정 내용 · 배차 이력)
 * POST {action: dispatch, e, t, ref, fields}      → 확정 운행의 배차 정보(차량번호·기사) 제출 → Slack 알림
 * POST {action: link, email}                      → 업체센터 링크를 그 주소로 다시 보내기 (기록이 있는 주소만)
 *
 * 할당 범위 (DB 설계의 operator_mails · operator_quotes 와 같은 기준):
 *   - 이 메일로 견적 요청을 보낸 건 (operator_mails.kind = request)
 *   - 이 메일로 회신한 건 (operator_quotes.contact_email)
 *   - 이 메일로 확정 메일을 보낸 건 (operator_mails.kind = confirm) → 이 건만 고객 이름·전화와 배차 입력이 열림
 * 다른 업체의 견적·가격, 우리 고객가·마진, 고객 이메일은 어떤 경우에도 보내지 않습니다.
 *
 * 가입·비밀번호 없이 메일 주소별 링크(partner_link)로 열립니다. 업체 계정 로그인(accounts.kind=operator)은 DB 이전 3단계에서 붙입니다.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';

const PARTNER_ACTIVE = ['waiting', 'replied', 'selected', 'booked'];

function main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');

    $config = load_config();
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($isPost && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }
    $input = $isPost ? json_decode((string) file_get_contents('php://input'), true) : $_GET;
    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }

    if ($isPost && ($input['action'] ?? '') === 'link') {
        send_partner_link($config, clean_text($input['email'] ?? '', 200));
    }

    $email = strtolower(clean_text($input['e'] ?? '', 200));
    if (!valid_partner_token($config, $email, clean_text($input['t'] ?? '', 40))) {
        respond(403, ['success' => false, 'error' => 'Invalid link']);
    }
    $ref = strtoupper(clean_text($input['ref'] ?? '', 20));
    if ($ref !== '' && !preg_match('/^KBC-\d{6}-[0-9A-F]{4}$/', $ref)) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }

    if (!$isPost) {
        respond(200, $ref !== '' ? partner_detail($config, $email, $ref) : partner_list($config, $email));
    }
    if (($input['action'] ?? '') === 'dispatch' && $ref !== '') {
        submit_dispatch($config, $email, $ref, is_array($input['fields'] ?? null) ? $input['fields'] : []);
    }
    respond(400, ['success' => false, 'error' => 'Unknown action']);
}

/** 이 업체에 할당된 건 (접수번호 => [요청, 할당 정보, 단계]) */
function partner_items(array $config, string $email): array
{
    $quotes = load_all_quotes($config);
    $out = [];
    foreach (partner_refs($config, $email) as $ref => $p) {
        if (!isset($quotes[$ref])) {
            continue;
        }
        $p['q'] = $quotes[$ref];
        $p['stage'] = partner_stage($p['thread'], $p['quote'], trip_date($quotes[$ref]), $p['confirmed']);
        $out[$ref] = $p;
    }
    return $out;
}

/** 회신에 적은 업체 정보 (가장 최근 회신 기준). 업체센터 상단에 표시 */
function partner_company(array $items): ?array
{
    $latest = null;
    foreach ($items as $p) {
        if ($p['quote'] && (!$latest || $p['quote']['received_at'] > $latest['received_at'])) {
            $latest = $p['quote'];
        }
    }
    if (!$latest) {
        return null;
    }
    $f = $latest['fields'];
    return ['name' => $f['company'], 'name_key' => company_key($f['company']), 'contact_name' => $f['contact_name'], 'contact_phone' => $f['contact_phone']];
}

function route_of(array $q): string
{
    return preg_match('/^(?:구간|출발): (.+)$/mu', operator_sheet($q), $m) ? $m[1] : '';
}

/** 회신 한 줄 (operator_quotes 컬럼과 같은 이름) */
function quote_summary(array $row): array
{
    $o = $row['fields'];
    return [
        'received_at' => substr($row['received_at'], 0, 16),
        'availability' => $o['availability'],
        'vehicle_type' => $o['vehicle_type'] ?? null,
        'vehicle_label' => isset($o['vehicle_type']) ? ($o['vehicle_type'] === 'other' ? '기타 차종' : vehicle_name($o['vehicle_type'])) . ' ' . $o['vehicle_count'] . '대' : '',
        'vehicle_mix' => $o['vehicle_mix'] ?? '',
        'total_price' => isset($o['total_price']) ? (int) $o['total_price'] : null,
        'incl_vat' => !empty($o['incl_vat']),
        'included' => array_values(array_map(function ($k) {
            return KO['cost'][$k];
        }, array_filter(['fuel', 'tolls', 'parking', 'insurance', 'vat', 'driver_meals', 'driver_lodging'], function ($k) use ($o) {
            return !empty($o['incl_' . $k]);
        }))),
        'valid_until' => $o['valid_until'] ?? '',
        'notes' => trim(($o['reason'] ?? '') . ' ' . ($o['extra_costs'] ?? '') . ' ' . ($o['notes'] ?? '')),
        'contact_name' => $o['contact_name'],
        'source' => $row['source'] ?? 'form',
    ];
}

function partner_list(array $config, string $email): array
{
    $items = partner_items($config, $email);
    $month = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m');
    $stats = ['waiting' => 0, 'replied' => 0, 'selected' => 0, 'booked' => 0, 'dispatch_needed' => 0, 'month_trips' => 0, 'all' => count($items)];
    $rows = [];
    foreach ($items as $ref => $p) {
        $q = $p['q'];
        $date = trip_date($q);
        $stage = $p['stage'];
        $dispatch = $stage === 'booked' ? ($p['thread']['dispatch'] ?? null) : null;
        $needsDispatch = $stage === 'booked' && !$dispatch;
        $mine = $p['quote'] ? quote_summary($p['quote']) : null;
        if (isset($stats[$stage])) {
            $stats[$stage]++;
        }
        $stats['dispatch_needed'] += $needsDispatch ? 1 : 0;
        $stats['month_trips'] += in_array($stage, ['booked', 'done'], true) && $date && strpos($date, $month) === 0 ? 1 : 0;
        // 최근 활동: 요청 → 내 회신 → 확정 메일 → 배차 중 가장 늦은 것
        $times = array_filter([$p['requested_at'], $mine['received_at'] ?? null, $dispatch['at'] ?? null]);
        foreach ($p['thread']['operator_confirms'] ?? [] as $c) {
            if (strtolower($c['email']) === $email) {
                $times[] = $c['at'];
            }
        }
        $rows[] = [
            'ref' => $ref,
            'requested_at' => $p['requested_at'] ?: ($mine['received_at'] ?? ''),
            'type' => $q['type'],
            'type_label' => KO['type'][$q['type']] ?? $q['type'],
            'trip_date' => $date ?? '',
            'pax' => $q['fields']['pax'] ?? null,
            'route' => route_of($q),
            'vehicle' => vehicle_summary($q['vehicle'] ?? null),
            'stage' => $stage,
            'mine' => $mine,
            'needs_dispatch' => $needsDispatch,
            'dispatch_at' => $dispatch['at'] ?? '',
            'last_activity' => $times ? max($times) : '',
            'reply_link' => in_array($stage, ['waiting', 'replied', 'declined'], true) ? operator_link_for($config, $ref, $email) : '',
        ];
    }
    return [
        'success' => true,
        'email' => $email,
        'company' => partner_company($items),
        'stats' => $stats,
        'rows' => $rows,
        'our_contact' => our_contact($config),
    ];
}

function partner_detail(array $config, string $email, string $ref): array
{
    $items = partner_items($config, $email);
    if (!isset($items[$ref])) {
        // 할당되지 않은 건은 있는지 없는지도 알려주지 않음
        respond(404, ['success' => false, 'error' => 'Not found']);
    }
    $p = $items[$ref];
    $q = $p['q'];
    $f = $q['fields'];
    $date = trip_date($q);
    $stage = $p['stage'];
    $out = [
        'success' => true,
        'ref' => $ref,
        'stage' => $stage,
        'type_label' => KO['type'][$q['type']] ?? $q['type'],
        'trip_date' => $date ?? '',
        'trip_label' => $date ? ko_date($date) . d_day_suffix($date) : '',
        'pax' => $f['pax'] ?? null,
        'route' => route_of($q),
        'sheet' => operator_sheet($q),
        'itinerary' => $f['mt_itinerary'] ?? '',
        'requested_at' => $p['requested_at'] ?? '',
        'reply_link' => in_array($stage, ['waiting', 'replied', 'declined'], true) ? operator_link_for($config, $ref, $email) : '',
        'my_quotes' => array_reverse(array_map('quote_summary', $p['quotes'])),
        'booking' => null,
        'dispatches' => [],
        'our_contact' => our_contact($config),
    ];
    if (in_array($stage, ['booked', 'done', 'cancelled'], true)) {
        $offer = end($p['thread']['offers']);
        $out['booking'] = [
            'operator_price' => !empty($offer['operator_price']) ? (int) $offer['operator_price'] : null,
            'operator_vat_included' => !empty($offer['operator_vat_included']),
            'confirmed_at' => max(array_column(array_filter($p['thread']['operator_confirms'] ?? [], function ($c) use ($email) {
                return strtolower($c['email']) === $email;
            }), 'at') ?: ['']),
            // 현장 연락처: 확정 운행이 끝나기 전까지만 (운행 완료·취소 뒤에는 가림)
            'customer' => $stage === 'booked' ? ['name' => $f['name'], 'phone' => trim(($f['phone_cc'] ?? '') . ' ' . ($f['phone'] ?? ''))] : null,
            'closed_reason' => $stage === 'cancelled' ? '확정 후 취소' : '',
        ];
        // 이력 (예전 기록은 최신본 하나만 있음)
        $history = $p['thread']['dispatches'] ?? (isset($p['thread']['dispatch']) ? [$p['thread']['dispatch']] : []);
        $out['dispatches'] = array_reverse(array_map(function ($d) {
            return array_intersect_key($d, array_flip(['vehicles', 'driver_name', 'driver_phone', 'notes', 'at', 'via']));
        }, $history));
    }
    return $out;
}

function our_contact(array $config): string
{
    return implode(' · ', array_values(array_filter([
        !empty($config['contact_phone']) ? '전화 ' . $config['contact_phone'] : '',
        !empty($config['contact_kakao']) ? '카카오톡 ' . $config['contact_kakao'] : '',
        $config['mail']['reply_to'] ?? '',
    ])));
}

function submit_dispatch(array $config, string $email, string $ref, array $fields): void
{
    if (!rate_limit_ok($config, 'partner', 30)) {
        respond(429, ['success' => false, 'error' => 'Too many requests']);
    }
    $lock = lock_thread($config, $ref);
    $items = partner_items($config, $email);
    if (!isset($items[$ref]) || $items[$ref]['stage'] !== 'booked') {
        respond(409, ['success' => false, 'error' => 'Not booked']);
    }
    save_dispatch($config, $items[$ref]['q'], $items[$ref]['thread'], clean_dispatch($fields), 'partner', $email);
    respond(200, ['success' => true]);
}

/** 기록에 있는 주소에만 보내고, 있든 없든 같은 응답 (어떤 주소가 업체인지 알 수 없게) */
function send_partner_link(array $config, string $email): void
{
    $email = strtolower($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond(422, ['success' => false, 'error' => 'Invalid email']);
    }
    if (!rate_limit_ok($config, 'partner-link', 5)) {
        respond(429, ['success' => false, 'error' => 'Too many requests']);
    }
    if (partner_refs($config, $email)) {
        list($subject, $body) = partner_link_mail(partner_link($config, $email));
        send_mail($config, $email, $subject, $body);
    }
    respond(200, ['success' => true]);
}

main();
