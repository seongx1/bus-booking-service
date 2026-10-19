<?php
/**
 * 고객 견적 페이지(quote-view.html) · 담당자 화면(quote-admin.html) 공통 API
 *
 * GET  ?ref=&t=&role=customer|admin       → 화면에 필요한 데이터
 * POST {ref, t, role, action, ...}
 *   - offer   (admin)    : 업체 회신을 바탕으로 고객 견적 발송 → 고객에게 메일(핵심 + 링크) · Slack
 *   - comment (둘 다)    : 메시지. 고객 → Slack 알림 / 담당자 → 고객에게 메일
 *   - accept  (customer) : 이 견적으로 진행 → Slack 알림 (유효기간 지난 견적은 거부)
 *   - decline (customer) : 더 이상 필요 없음 → 종료 · Slack 알림
 *   - status  (admin)    : booked(예약 확정 → 고객 메일) / closed(종료) / reopen(다시 열기)
 *   - note    (admin)    : 내부 메모 (고객에게 안 보임)
 *   - pay_start (customer): 카드 결제 시작 → 토스 결제창에 넘길 주문 정보 (완료 처리는 quote-pay.php)
 *   - refund  (admin)    : 결제 취소(전액·부분 환불) → 고객 메일 · Slack
 *   - decide  (admin)    : 표준가 예약 요청 수락(→ 예약 확정 메일) / 거절(→ 결제 전액 환불 + 안내 메일 + 종료)
 *
 * 고객·업체가 사이트를 쓰지 않고 메일·카톡으로만 답하는 경우 (담당자가 대신 기록):
 *   - log_customer      : 고객이 메일로 보낸 내용을 고객 메시지로 기록 (알림·메일 없음)
 *   - accept_on_behalf  : 고객이 메일로 수락 → 수락 처리
 *   - operator_manual   : 업체가 메일·카톡·전화로 준 견적을 입력
 *   - request_operators : 업체 메일 주소로 요청서 + 회신 양식 발송
 *   - operator_confirm  : 확정 업체에 확정 메일 (운행 내용 · 현장 연락처 · 배차 정보 요청)
 *   - dispatch          : 업체가 메일·카톡으로 준 배차 정보(차량번호·기사) 기록 (업체 페이지에서는 partner-api.php)
 *
 * 상태: requested → quoted → accepted → booked, 어느 단계에서든 closed
 *
 * 링크 토큰은 role 마다 다르므로 고객 링크로 담당자 화면을 열 수 없습니다.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';
require_once __DIR__ . '/auth-lib.php';

// 담당자 동작별 필요한 권한 (auth-lib.php, 화면 보기는 quote.view_all)
const ADMIN_ACTION_PERMS = [
    'comment' => 'quote.handle', 'note' => 'quote.handle', 'log_customer' => 'quote.handle', 'operator_manual' => 'quote.handle',
    'request_operators' => 'quote.handle', 'operator_confirm' => 'quote.handle', 'dispatch' => 'quote.handle',
    'offer' => 'offer.send', 'status' => 'quote.status', 'decide' => 'quote.status', 'accept_on_behalf' => 'quote.status',
    'refund' => 'payment.refund', 'assign' => 'quote.assign',
];

const OPERATOR_COST_KEYS = ['fuel', 'tolls', 'parking', 'driver_meals', 'driver_lodging', 'vat', 'insurance'];
// 업체가 빼더라도 고객에게 "불포함"으로 보여줄 항목 (부가세·보험은 고객 견적 총액에 포함해서 안내)
const CUSTOMER_EXTRA_KEYS = ['fuel', 'tolls', 'parking', 'driver_meals', 'driver_lodging'];

function main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');

    $config = load_config();
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    $input = $isPost ? json_decode((string) file_get_contents('php://input'), true) : $_GET;
    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }
    $ref = clean_text($input['ref'] ?? '', 20);
    $role = ($input['role'] ?? '') === 'admin' ? 'admin' : 'customer';
    if (!valid_ref_token($config, $ref, clean_text($input['t'] ?? '', 40), $role)) {
        respond(403, ['success' => false, 'error' => 'Invalid link']);
    }
    // 담당자 작업은 토큰만으로는 안 되고 관리센터 로그인과 권한이 있어야 함 (링크가 새도 안전)
    if ($role === 'admin') {
        require_admin();
        if ($isPost && isset(ADMIN_ACTION_PERMS[$input['action'] ?? ''])) {
            require_admin(ADMIN_ACTION_PERMS[$input['action']]);
        }
        $GLOBALS['kbc_staff_request'] = true; // 이 요청에서 남기는 기록에 처리자(by)를 붙임
    }
    $quote = find_quote($config, $ref);
    if (!$quote) {
        respond(404, ['success' => false, 'error' => 'Request not found']);
    }
    if (!$isPost) {
        $thread = load_thread($config, $ref);
        $role === 'admin' && require_quote_access($thread);
        respond(200, $role === 'admin' ? admin_view($config, $quote, $thread) : customer_view($quote, $thread, $config));
    }
    // 고객 메시지는 10분 30건, 담당자는 업무량이 많아 따로 넉넉하게 (서로 막지 않게 구분)
    if (!rate_limit_ok($config, $role === 'admin' ? 'thread-admin' : 'thread', $role === 'admin' ? 600 : 30)) {
        respond(429, ['success' => false, 'error' => 'Too many requests']);
    }
    $lock = lock_thread($config, $ref);
    $thread = load_thread($config, $ref);
    $role === 'admin' && require_quote_access($thread);

    switch ($input['action'] ?? '') {
        case 'comment':
            add_comment($config, $quote, $thread, $role, clean_text($input['text'] ?? '', 2000));
            break;
        case 'offer':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            send_offer($config, $quote, $thread, $input);
            break;
        case 'accept':
            $offer = $thread['offers'] ? end($thread['offers']) : null;
            if ($role !== 'customer' || !$offer || $thread['status'] !== 'quoted') {
                respond(400, ['success' => false, 'error' => 'Nothing to accept']);
            }
            if (offer_expired($offer)) {
                respond(409, ['success' => false, 'error' => 'Quote expired']);
            }
            accept_offer($config, $quote, $thread);
            break;
        case 'decline':
            // 수락·예약 확정 뒤에는 고객이 스스로 종료하지 않고 담당자에게 메시지로 (실수로 누르는 것 방지)
            if ($role !== 'customer' || !in_array($thread['status'], ['requested', 'quoted'], true)) {
                respond(400, ['success' => false, 'error' => 'Cannot decline']);
            }
            decline_request($config, $quote, $thread, clean_text($input['reason'] ?? '', 500));
            break;
        case 'status':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            $mail = change_status($config, $quote, $thread, (string) ($input['status'] ?? ''), clean_text($input['reason'] ?? '', 500), clean_text($input['payment'] ?? '', 1000));
            respond(200, ['success' => true, 'mail' => $mail]);
            break;
        case 'pay_start':
            if ($role !== 'customer') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            respond(200, start_payment($config, $quote, $thread));
            break;
        case 'refund':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            respond(200, refund_payment($config, $quote, $thread, $input));
            break;
        case 'decide':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            // 거절하면 받은 결제를 전액 환불하므로 환불 권한도 필요
            if (($input['decision'] ?? '') === 'reject' && payment_status($thread)['paid'] > 0) {
                require_admin('payment.refund');
            }
            respond(200, decide_booking($config, $quote, $thread, (string) ($input['decision'] ?? ''), clean_text($input['reason'] ?? '', 200)));
            break;
        case 'assign':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            assign_quote($config, $quote, $thread, (int) ($input['account_id'] ?? 0));
            break;
        case 'note':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            add_note($config, $thread, clean_text($input['text'] ?? '', 2000));
            break;
        case 'log_customer':
        case 'accept_on_behalf':
        case 'operator_manual':
        case 'request_operators':
        case 'operator_confirm':
        case 'dispatch':
            if ($role !== 'admin') {
                respond(403, ['success' => false, 'error' => 'Forbidden']);
            }
            $result = admin_email_action($config, $quote, $thread, $input['action'], $input);
            respond(200, ['success' => true] + $result);
            break;
        default:
            respond(400, ['success' => false, 'error' => 'Unknown action']);
    }
    respond(200, ['success' => true, 'mail' => $GLOBALS['last_mail_status'] ?? null]);
}

// ---------- 화면 데이터 ----------

function customer_view(array $quote, array $thread, array $config): array
{
    $m = MAIL[$quote['lang']];
    $rows = [];
    foreach (request_rows($quote, $m) as $label => $value) {
        $rows[] = [$label, (string) $value];
    }
    $offer = $thread['offers'] ? end($thread['offers']) : null;
    $offerView = null;
    if ($offer) {
        $offerView = [
            'price' => krw((int) $offer['price']),
            'usd' => usd_text((int) $offer['price']),
            'vehicle' => $offer['vehicle'],
            'valid_until' => $offer['valid_until'],
            'note' => $offer['note'] ?? '',
            'included' => cost_labels($offer['included'], $m),
            'extra' => cost_labels($offer['extra'], $m),
            'overtime' => !empty($offer['overtime_rate']) ? krw((int) $offer['overtime_rate']) : '',
            'terms' => date_terms($quote, $m, load_policy()),
            'expired' => offer_expired($offer),
            'instant' => ($offer['source'] ?? '') === 'instant',
            'vat' => $m['vat_included'],
        ];
    }
    // 카드 맨 위 요약줄: 날짜 · 구간(또는 출발지) · 인원
    $all = request_rows($quote, $m);
    $summary = implode(' · ', array_values(array_filter([$all[$m['date']] ?? '', $all[$m['route']] ?? ($all[$m['start']] ?? ''), isset($quote['fields']['pax']) ? $quote['fields']['pax'] . ($m['pax_unit'] ?: ' passengers') : ''])));
    return [
        'success' => true,
        'ref' => $quote['ref'],
        'lang' => $quote['lang'],
        'name' => $quote['fields']['name'],
        'status' => $thread['status'],
        'closed_kind' => ($thread['closed_reason'] ?? '') === '운행 완료' ? 'completed' : '',
        'summary' => $summary,
        'request' => $rows,
        'itinerary' => $quote['fields']['mt_itinerary'] ?? '',
        'offer' => $offerView,
        'messages' => public_messages($thread, true),
        'payment' => customer_payment_view($config, $thread),
    ];
}

function customer_payment_view(array $config, array $thread): array
{
    $st = payment_status($thread);
    $receipts = [];
    foreach ($thread['payments'] ?? [] as $p) {
        if (!in_array($p['status'], ['pending', 'failed', 'processing'], true)) {
            $receipts[] = ['amount' => krw((int) $p['amount']), 'kind' => $p['kind'], 'at' => $p['approved_at'] ?? '', 'receipt_url' => $p['receipt_url'] ?? '',
                'refunded' => !empty($p['refunded']) ? krw((int) $p['refunded']) : ''];
        }
    }
    return [
        'enabled' => payment_enabled($config),
        'paid' => $st['paid'], 'paid_text' => krw($st['paid']),
        'due' => $st['due'], 'due_text' => krw($st['due']),
        'next' => $st['next'], 'next_text' => krw($st['next']), 'next_usd' => usd_text($st['next']), 'next_kind' => $st['next_kind'],
        'receipts' => $receipts,
    ];
}

/** 담당자 화면 데이터 + 권한에 따라 가림 (연락처 · 업체 원가 · 결제) */
function admin_view(array $config, array $quote, array $thread): array
{
    $v = admin_view_full($config, $quote, $thread);
    $me = current_admin();
    $v['me'] = ['id' => $me['id'], 'name' => $me['name'], 'perms' => $me['perms']]; // 예전 방식 로그인은 ['*'] (모든 권한)
    $v['assigned_to'] = $thread['assigned_to'] ?? null;
    // 배정할 수 있는 관리자 목록 (배정 권한이 있고 DB 를 쓸 때만)
    $v['staff'] = can('quote.assign') && db()
        ? db_all("SELECT id, name FROM accounts WHERE kind = 'admin' AND status = 'active' ORDER BY name")
        : [];
    if (!can('quote.contact')) {
        $v['customer']['email'] = mask_email($v['customer']['email']);
        $v['customer']['phone'] = mask_phone($v['customer']['phone']);
        $v['contact_masked'] = true;
    }
    if (!can('offer.cost')) {
        foreach ($v['operators'] as &$o) {
            $o['price'] = null;
            $o['overtime_rate'] = null;
        }
        unset($o);
        if ($v['last_offer']) {
            $v['last_offer']['operator_price'] = '';
        }
    }
    if (!can('payment.view')) {
        $v['payments'] = [];
        $v['payment_status'] = null;
    }
    return $v;
}

function admin_view_full(array $config, array $quote, array $thread): array
{
    $f = $quote['fields'];
    $policy = load_policy();
    list($promised) = cost_split($quote, $policy);
    $operators = [];
    $declined = [];
    $all = find_operator_quotes($config, $quote['ref']);
    // 같은 업체가 여러 번 회신하면 최신본만 (수정본 표시)
    $latest = [];
    $counts = [];
    foreach ($all as $i => $row) {
        $k = company_key($row['fields']['company'] ?? '');
        $latest[$k] = $i;
        $counts[$k] = ($counts[$k] ?? 0) + 1;
    }
    foreach ($all as $i => $row) {
        $o = $row['fields'];
        $k = company_key($o['company'] ?? '');
        if ($latest[$k] !== $i) {
            continue;
        }
        if (($o['availability'] ?? '') === 'unavailable') {
            $declined[] = ['company' => $o['company'], 'reason' => trim(($o['reason'] ?? '') . ' ' . ($o['notes'] ?? '')), 'received_at' => $row['received_at']];
            continue;
        }
        $incl = array_values(array_filter(OPERATOR_COST_KEYS, function ($k) use ($o) {
            return !empty($o['incl_' . $k]);
        }));
        $operators[] = [
            'index' => $i,
            'company' => $o['company'],
            'price' => (int) $o['total_price'],
            'vat_included' => !empty($o['incl_vat']),
            'vehicle' => vehicle_text($o, $quote['lang']),
            'included' => array_map(function ($k) {
                return KO['cost'][$k];
            }, $incl),
            'missing_promised' => array_map(function ($k) {
                return KO['cost'][$k];
            }, array_values(array_diff(array_intersect($promised, array_diff(OPERATOR_COST_KEYS, ['insurance'])), $incl))),
            'overtime_rate' => $o['overtime_rate'] ?? null,
            'valid_until' => $o['valid_until'] ?? '',
            'notes' => trim(($o['extra_costs'] ?? '') . ' ' . ($o['notes'] ?? '')),
            'received_at' => $row['received_at'],
            'manual' => ($row['source'] ?? '') === 'manual',
            'revised' => $counts[$k] > 1,
            'partial' => ($o['availability'] ?? '') === 'partial',
            'vehicle_mix' => $o['vehicle_mix'] ?? '',
            'free_wait_min' => $o['free_wait_min'] ?? null,
        ];
    }
    return [
        'success' => true,
        'ref' => $quote['ref'],
        'status' => $thread['status'],
        'type' => KO['type'][$quote['type']],
        'sheet' => operator_sheet($quote),
        'itinerary' => $f['mt_itinerary'] ?? '',
        'customer' => [
            'name' => $f['name'],
            'org' => $f['org_name'] ?? '',
            'email' => $f['email'],
            'phone' => trim(($f['phone_cc'] ?? '') . ' ' . ($f['phone'] ?? '')),
            'lang' => KO['lang'][$quote['lang']],
        ],
        'operators' => $operators,
        'declined' => $declined,
        'offers' => array_map(function ($o) {
            return ['price' => krw((int) $o['price']), 'vehicle' => $o['vehicle'], 'created_at' => $o['created_at'], 'valid_until' => $o['valid_until']];
        }, $thread['offers']),
        'messages' => public_messages($thread),
        'margin_percent' => (int) $config['margin_percent'],
        'offer_valid_days' => (int) $config['offer_valid_days'],
        'customer_link' => customer_link($config, $quote['ref']),
        'operator_link' => operator_link($config, $quote['ref']),
        'operator_message' => operator_request_mail($quote, operator_link($config, $quote['ref']), $config)[1],
        'trip_date' => trip_date($quote),
        'notes' => array_map(function ($n) {
            return ['text' => $n['text'], 'at' => $n['at'], 'by' => $n['by']['name'] ?? null];
        }, $thread['notes'] ?? []),
        'payment_enabled' => payment_enabled($config),
        'payment_status' => payment_status($thread),
        'payments' => array_values(array_filter($thread['payments'] ?? [], function ($p) {
            return $p['status'] !== 'pending';
        })),
        'operator_requests' => array_map(function ($r) use ($config) {
            return $r + ['partner_link' => partner_link($config, $r['email'])];
        }, $thread['operator_requests'] ?? []),
        'dispatch' => $thread['dispatch'] ?? null,
        'operator_confirms' => $thread['operator_confirms'] ?? [],
        // 확정 메일 받을 주소 기본값: 고른 업체가 회신에 적은 메일 (없으면 비워둠)
        'confirm_email' => (chosen_operator_quote($config, $thread)['fields']['contact_email'] ?? ''),
        'last_offer' => $thread['offers'] ? (function ($o) {
            return ['price' => krw((int) $o['price']), 'vehicle' => $o['vehicle'], 'valid_until' => $o['valid_until'],
                'operator' => $o['operator'] ?? '', 'operator_price' => $o['operator_price'] ? krw((int) $o['operator_price']) : '', 'expired' => offer_expired($o),
                'instant' => ($o['source'] ?? '') === 'instant'];
        })(end($thread['offers'])) : null,
    ];
}

/** $forCustomer: 고객 화면에서는 시스템 메시지의 내부 메모(종료 사유 등)를 빼고 보냄 */
function public_messages(array $thread, bool $forCustomer = false): array
{
    return array_map(function ($msg) use ($forCustomer) {
        // 예전 형식(text 에 종류가 들어있던 시스템 메시지)도 읽음
        $type = $msg['from'] === 'system' ? ($msg['type'] ?? $msg['text']) : null;
        $text = $msg['from'] === 'system' && (!isset($msg['type']) || $forCustomer) ? '' : $msg['text'];
        return ['from' => $msg['from'], 'type' => $type, 'via' => $forCustomer ? null : ($msg['via'] ?? null), 'text' => $text, 'at' => $msg['at'],
            'by' => $forCustomer ? null : ($msg['by']['name'] ?? null)];
    }, $thread['messages']);
}

/** 고객 견적의 차량 문구 기본값 (고객 언어). 담당자가 화면에서 고칠 수 있음 */
function vehicle_text(array $o, string $lang): string
{
    $name = vehicle_name($o['vehicle_type'] ?? 'other', $lang);
    $n = (int) ($o['vehicle_count'] ?? 1);
    $year = isset($o['vehicle_year']) ? (string) $o['vehicle_year'] : '';
    $fmt = [
        'en' => [$name, ' × ' . $n, $year ? ' (' . $year . ' model)' : ''],
        'ko' => [$name, ' ' . $n . '대', $year ? ' (' . $year . '년식)' : ''],
        'ja' => [$name, ' ' . $n . '台', $year ? '（' . $year . '年式）' : ''],
        'zh' => [$name, ' ' . $n . '辆', $year ? '（' . $year . '年款）' : ''],
    ][$lang] ?? null;
    return $fmt ? implode('', $fmt) : '';
}

function now_kst(): string
{
    return (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i');
}

// ---------- 동작 ----------

function add_comment(array $config, array $quote, array $thread, string $role, string $text): void
{
    if ($text === '') {
        respond(422, ['success' => false, 'error' => 'Empty message']);
    }
    $thread['messages'][] = staff_tag(['from' => $role === 'admin' ? 'staff' : 'customer', 'text' => $text, 'at' => now_kst()]);
    save_thread($config, $thread);

    if ($role === 'admin') {
        $m = MAIL[$quote['lang']];
        $GLOBALS['last_mail_status'] = send_mail($config, $quote['fields']['email'], fill($m['msg_subject'], ['ref' => $quote['ref']]),
            message_mail_body($quote, $text, $m, customer_link($config, $quote['ref'])));
        return;
    }
    post_slack_blocks($config, '💬 고객 메시지 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '💬 *고객 메시지* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name']) . "\n>" . str_replace("\n", "\n>", slack_escape($text))]],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . admin_link($config, $quote['ref']) . '|담당자 화면에서 답장하기>']]],
    ]);
}

function send_offer(array $config, array $quote, array $thread, array $input): void
{
    $price = (int) str_replace(',', '', (string) ($input['price'] ?? ''));
    $vehicle = clean_text($input['vehicle'] ?? '', 100);
    $note = clean_text($input['note'] ?? '', 1000);
    $today = (new DateTime('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    $validInput = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($input['valid_until'] ?? '')) ? (string) $input['valid_until'] : '';
    $bad = array_keys(array_filter([
        'price' => $price < 1000 || $price > 1000000000,
        'vehicle' => $vehicle === '',
        'valid_until' => $validInput !== '' && $validInput < $today,
    ]));
    if ($bad) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $bad]);
    }

    // 바탕이 된 업체 회신 (선택)
    $operator = null;
    $opIndex = $input['operator_index'] ?? null;
    if ($opIndex !== null && $opIndex !== '') {
        $all = find_operator_quotes($config, $quote['ref']);
        $operator = $all[(int) $opIndex]['fields'] ?? null;
    }

    // 고객 안내: 정책에서 약속한 포함 항목은 유지, 업체가 빼고 정책에도 없는 항목만 불포함으로
    list($included, $extra) = cost_split($quote, load_policy());
    $included = array_values(array_unique(array_merge(['vehicle', 'driver'], $included)));
    if ($operator) {
        // 기사 식대·숙박은 숙박이 있는 여러 날 일정에서만 의미가 있음
        $keys = in_array($quote['type'], ['multi', 'other'], true) ? CUSTOMER_EXTRA_KEYS : array_diff(CUSTOMER_EXTRA_KEYS, ['driver_meals', 'driver_lodging']);
        foreach ($keys as $k) {
            if (!empty($operator['incl_' . $k])) {
                $included[] = $k;
            } elseif (!in_array($k, $included, true)) {
                $extra[] = $k;
            }
        }
    }
    $included = array_values(array_unique($included));
    $extra = array_values(array_diff(array_unique($extra), $included));

    // 담당자 화면에서 고친 마진을 우선 사용. 업체가 부가세 별도면 10% 더한 값 기준
    $marginPct = is_numeric($input['margin'] ?? null) ? max(0, min(100, (float) $input['margin'])) : (float) $config['margin_percent'];
    $vat = $operator && empty($operator['incl_vat']) ? 1.1 : 1.0;
    $overtime = $operator && !empty($operator['overtime_rate']) ? (int) (ceil($operator['overtime_rate'] * $vat * (1 + $marginPct / 100) / 1000) * 1000) : null;
    $defaultValid = (new DateTime('+' . (int) $config['offer_valid_days'] . ' days', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    $operatorValid = isset($operator['valid_until']) && $operator['valid_until'] >= $today ? $operator['valid_until'] : null;
    $validUntil = $validInput ?: ($operatorValid ?? $defaultValid);
    // 유효기간은 출발 전날을 넘지 않게 (출발이 임박하면 오늘까지)
    $trip = trip_date($quote);
    if ($trip) {
        $cap = max($today, (new DateTime($trip, new DateTimeZone('Asia/Seoul')))->modify('-1 day')->format('Y-m-d'));
        $validUntil = min($validUntil, $cap);
    }

    $offer = staff_tag([
        'id' => count($thread['offers']) + 1,
        'created_at' => now_kst(),
        'price' => $price,
        'vehicle' => $vehicle,
        'valid_until' => $validUntil,
        'note' => $note,
        'included' => $included,
        'extra' => $extra,
        'overtime_rate' => $overtime,
        'operator' => $operator['company'] ?? null,
        'operator_price' => isset($operator['total_price']) ? (int) $operator['total_price'] : null,
        'operator_vat_included' => $operator ? !empty($operator['incl_vat']) : null,
        'margin_percent' => $operator ? $marginPct : null,
    ]);
    $thread['offers'][] = $offer;
    $thread['status'] = 'quoted';
    save_thread($config, $thread);
    audit('offer.send', 'quote:' . $quote['ref'], ['price' => $price, 'operator' => $offer['operator'], 'operator_price' => $offer['operator_price']]);

    $m = MAIL[$quote['lang']];
    $mail = send_mail($config, $quote['fields']['email'], fill($m['offer_subject'], ['ref' => $quote['ref']]),
        offer_mail_body($quote, $offer, $m, customer_link($config, $quote['ref']), payment_enabled($config) ? customer_link($config, $quote['ref']) . '#pay' : ''));
    $GLOBALS['last_mail_status'] = $mail;

    $cost = $offer['operator_price'] ? (int) round($offer['operator_price'] * $vat) : 0;
    $profit = $cost ? ' · 업체가 ' . krw($offer['operator_price']) . ($vat > 1 ? ' + 부가세 = ' . krw($cost) : '') . ' (차액 ' . krw($price - $cost) . ')' : '';
    post_slack_blocks($config, '📨 고객 견적 발송 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '📨 *고객 견적 발송* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name']) . "\n"
            . krw($price) . ' · ' . slack_escape($vehicle) . ' · 유효 ' . $validUntil . slack_escape($profit) . "\n"
            . '메일: ' . ['sent' => '발송됨', 'failed' => '⚠️ 발송 실패', 'off' => '⚠️ 메일 미설정 (고객 링크를 직접 전달하세요)'][$mail]]],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . customer_link($config, $quote['ref']) . '|고객 견적 페이지> · <' . admin_link($config, $quote['ref']) . '|담당자 화면>']]],
    ]);
}

function offer_expired(array $offer): bool
{
    $today = (new DateTime('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d');
    return !empty($offer['valid_until']) && $offer['valid_until'] < $today;
}

function system_message(array &$thread, string $type, string $text = ''): void
{
    $thread['messages'][] = staff_tag(['from' => 'system', 'type' => $type, 'text' => $text, 'at' => now_kst()]);
}

/** 모든 견적 보기 권한이 없으면 내게 배정된 건만 열람·처리 */
function require_quote_access(array $thread): void
{
    $me = current_admin();
    if (!can('quote.view_all') && ($thread['assigned_to']['id'] ?? null) !== $me['id']) {
        respond(403, ['success' => false, 'error' => 'Forbidden', 'permission' => 'quote.view_all']);
    }
}

/** 담당자 배정 (0 = 배정 해제). 2단계에서 quote_requests.assigned_to 로 옮김 */
function assign_quote(array $config, array $quote, array $thread, int $accountId): void
{
    if (!db()) {
        respond(409, ['success' => false, 'error' => 'Database not configured']);
    }
    $before = $thread['assigned_to'] ?? null;
    if ($accountId) {
        $a = db_one("SELECT id, name FROM accounts WHERE id = ? AND kind = 'admin' AND status = 'active'", [$accountId]);
        if (!$a) {
            respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['account_id']]);
        }
        $thread['assigned_to'] = ['id' => (int) $a['id'], 'name' => $a['name']];
    } else {
        unset($thread['assigned_to']);
    }
    save_thread($config, $thread);
    audit('quote.assign', 'quote:' . $quote['ref'], ['assignee' => [$before['name'] ?? null, $thread['assigned_to']['name'] ?? null]]);
}

/** 담당자 요청에서 남기는 기록이면 처리자(by: {id, name})를 붙임. 고객·결제사 요청은 그대로 */
function staff_tag(array $record): array
{
    return empty($GLOBALS['kbc_staff_request']) ? $record : with_actor($record);
}

function decline_request(array $config, array $quote, array $thread, string $reason): void
{
    $thread['status'] = 'closed';
    $thread['closed_reason'] = 'customer_declined';
    system_message($thread, 'declined', $reason);
    save_thread($config, $thread);
    post_slack_blocks($config, '🙅 고객이 진행하지 않음 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '🙅 *고객이 더 이상 필요 없다고 알렸습니다* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name'])
            . ($reason !== '' ? "\n>" . slack_escape($reason) : '')]],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . admin_link($config, $quote['ref']) . '|담당자 화면>']]],
    ]);
}

/** 담당자 상태 변경. 결과: 예약 확정 메일 발송 상태 (그 외 null) */
function change_status(array $config, array $quote, array $thread, string $status, string $reason, string $payment = ''): ?string
{
    if (!in_array($status, ['booked', 'closed', 'reopen'], true)) {
        respond(422, ['success' => false, 'error' => 'Invalid status']);
    }
    if ($status === 'booked' && !$thread['offers']) {
        respond(409, ['success' => false, 'error' => 'No offer to book']);
    }
    // 허용되는 전환만: 예약 확정은 견적 발송·고객 수락에서, 다시 열기는 종료에서, 종료는 종료가 아닐 때
    $allowed = [
        'booked' => ['quoted', 'accepted'],
        'reopen' => ['closed'],
        'closed' => ['requested', 'quoted', 'accepted', 'booked'],
    ];
    if (!in_array($thread['status'], $allowed[$status], true)) {
        respond(409, ['success' => false, 'error' => 'Status changed', 'status' => $thread['status']]);
    }
    $mail = null;
    if ($status === 'reopen') {
        // 종료 직전 상태로 복원 (예약 확정 건을 실수로 종료했다가 되돌릴 때 견적 단계로 돌아가지 않게)
        $thread['status'] = $thread['closed_from'] ?? ($thread['offers'] ? 'quoted' : 'requested');
        unset($thread['closed_reason'], $thread['closed_from']);
        system_message($thread, 'reopened');
    } else {
        if ($status === 'closed') {
            $thread['closed_from'] = $thread['status'];
            $thread['closed_reason'] = $reason !== '' ? $reason : 'staff_closed';
        }
        if ($status === 'booked' && $payment !== '') {
            $thread['payment_note'] = $payment;
        }
        $thread['status'] = $status;
        system_message($thread, $status, $status === 'closed' ? $reason : '');
    }
    save_thread($config, $thread);
    audit('quote.status', 'quote:' . $quote['ref'], ['status' => $status, 'reason' => $reason !== '' ? $reason : null]);

    if ($status === 'booked') {
        $m = MAIL[$quote['lang']];
        $offer = end($thread['offers']);
        $mail = send_mail($config, $quote['fields']['email'], fill($m['booked_subject'], ['ref' => $quote['ref']]),
            booked_mail_body($quote, $offer, $m, customer_link($config, $quote['ref']), payment_text($quote, $payment)));
    }
    $labels = ['booked' => '📌 예약 확정', 'closed' => '🗂 종료', 'reopen' => '↩️ 다시 열림'];
    post_slack_blocks($config, $labels[$status] . ' ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '*' . $labels[$status] . '* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name'])
            . ($reason !== '' ? ' · ' . slack_escape($reason) : '')
            . ($mail ? "\n고객 메일: " . ['sent' => '발송됨', 'failed' => '⚠️ 발송 실패', 'off' => '⚠️ 미설정'][$mail] : '')]],
    ]);
    return $mail;
}

/** 메일·카톡으로 받은 내용을 담당자가 대신 기록하는 동작들 */
function admin_email_action(array $config, array $quote, array $thread, string $action, array $input): array
{
    switch ($action) {
        case 'log_customer':
            $text = clean_text($input['text'] ?? '', 4000);
            if ($text === '') {
                respond(422, ['success' => false, 'error' => 'Empty message']);
            }
            $thread['messages'][] = staff_tag(['from' => 'customer', 'via' => 'email', 'text' => $text, 'at' => now_kst()]);
            save_thread($config, $thread);
            return [];

        case 'accept_on_behalf':
            if (!$thread['offers'] || $thread['status'] !== 'quoted') {
                respond(409, ['success' => false, 'error' => 'Not in quoted status']);
            }
            accept_offer($config, $quote, $thread, 'email');
            audit('quote.accept_on_behalf', 'quote:' . $quote['ref']);
            return [];

        case 'operator_manual':
            $f = clean_operator_fields(is_array($input['fields'] ?? null) ? $input['fields'] : []);
            $f['contact_name'] = $f['contact_name'] ?? '-';
            $f['contact_phone'] = $f['contact_phone'] ?? '-';
            $f['availability'] = $f['availability'] ?? 'available';
            $errors = validate_operator($f);
            if ($errors) {
                respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $errors]);
            }
            append_jsonl($config, 'operator-quotes', staff_tag(['ref' => $quote['ref'], 'received_at' => (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i:s'), 'source' => 'manual', 'fields' => $f]));
            return [];

        case 'request_operators':
            $raw = array_values(array_filter(preg_split('/[\s,;]+/', (string) ($input['emails'] ?? ''))));
            $emails = array_values(array_unique(array_filter($raw, function ($e) {
                return (bool) filter_var($e, FILTER_VALIDATE_EMAIL);
            })));
            $invalid = array_values(array_diff($raw, $emails));
            if (!$emails || count($emails) > 10) {
                respond(422, ['success' => false, 'error' => 'Invalid emails', 'invalid' => $invalid]);
            }
            $date = trip_date($quote);
            if ($date && $date < (new DateTime('today', new DateTimeZone('Asia/Seoul')))->format('Y-m-d')) {
                respond(409, ['success' => false, 'error' => 'Trip date passed']);
            }
            $sent = [];
            foreach ($emails as $email) {
                // 받는 업체마다 회신 폼에 메일 주소가 채워지고, 업체 페이지 링크가 들어감
                list($subject, $body) = operator_request_mail($quote, operator_link_for($config, $quote['ref'], $email), $config, partner_link($config, $email));
                $status = send_mail($config, $email, $subject, $body);
                $thread['operator_requests'][] = staff_tag(['email' => $email, 'status' => $status, 'at' => now_kst()]);
                $sent[$email] = $status;
            }
            save_thread($config, $thread);
            return ['sent' => $sent, 'invalid' => $invalid];

        case 'operator_confirm':
            if (!in_array($thread['status'], ['accepted', 'booked'], true)) {
                respond(409, ['success' => false, 'error' => 'Not booked']);
            }
            $email = filter_var(clean_text($input['email'] ?? '', 200), FILTER_VALIDATE_EMAIL);
            if (!$email) {
                respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['email']]);
            }
            list($subject, $body) = operator_confirm_mail($quote, end($thread['offers']), chosen_operator_quote($config, $thread), partner_link($config, $email), $config);
            $status = send_mail($config, $email, $subject, $body);
            $thread['operator_confirms'][] = staff_tag(['email' => strtolower($email), 'status' => $status, 'at' => now_kst()]);
            save_thread($config, $thread);
            return ['mail' => $status];

        case 'dispatch':
            if (!in_array($thread['status'], ['accepted', 'booked'], true)) {
                respond(409, ['success' => false, 'error' => 'Not booked']);
            }
            save_dispatch($config, $quote, $thread, clean_dispatch(is_array($input['fields'] ?? null) ? $input['fields'] : []), 'staff', actor_tag()['name'] ?? '');
            return [];
    }
    return [];
}

function add_note(array $config, array $thread, string $text): void
{
    if ($text === '') {
        respond(422, ['success' => false, 'error' => 'Empty note']);
    }
    $thread['notes'][] = staff_tag(['text' => $text, 'at' => now_kst()]);
    save_thread($config, $thread);
}

function accept_offer(array $config, array $quote, array $thread, string $via = 'web'): void
{
    $offer = end($thread['offers']);
    $thread['status'] = 'accepted';
    $thread['accepted_offer'] = $offer['id'];
    system_message($thread, 'accepted', $via === 'email' ? '메일 회신' : '');
    save_thread($config, $thread);
    $m = MAIL[$quote['lang']];
    $GLOBALS['last_mail_status'] = send_mail($config, $quote['fields']['email'], fill($m['accepted_subject'], ['ref' => $quote['ref']]),
        accepted_mail_body($quote, $offer, $m, customer_link($config, $quote['ref'])));
    post_slack_blocks($config, '✅ 고객 견적 수락 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '✅ *고객이 견적을 수락했습니다*' . ($via === 'email' ? ' (메일 회신, 담당자 기록)' : '') . ' · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name']) . "\n"
            . krw((int) $offer['price']) . ' · ' . slack_escape($offer['vehicle']) . ($offer['operator'] ? ' · 업체 ' . slack_escape($offer['operator']) : '') . "\n"
            . '→ 업체 확정 연락, 고객에게 결제 안내를 보내주세요.']],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . admin_link($config, $quote['ref']) . '|담당자 화면>']]],
    ]);
}

// ---------- 온라인 결제 ----------

/**
 * 결제 시작: 금액은 서버가 정하고(견적·정책 기준) 주문번호와 함께 저장 → 완료 때 금액 위변조 확인.
 * 견적 발송 상태에서 결제하면 결제 완료와 함께 수락 처리 (고객은 버튼 한 번으로 예약)
 */
function start_payment(array $config, array $quote, array $thread): array
{
    if (!payment_enabled($config)) {
        respond(400, ['success' => false, 'error' => 'Payments off']);
    }
    $offer = $thread['offers'] ? end($thread['offers']) : null;
    if (!$offer || !in_array($thread['status'], ['quoted', 'accepted', 'booked'], true)) {
        respond(400, ['success' => false, 'error' => 'Nothing to pay']);
    }
    if ($thread['status'] === 'quoted' && offer_expired($offer)) {
        respond(409, ['success' => false, 'error' => 'Quote expired']);
    }
    $st = payment_status($thread);
    if ($st['next'] < 1000) {
        respond(400, ['success' => false, 'error' => 'Nothing to pay']);
    }
    // 끝내지 않은 결제 시도는 30분 지나면 정리 (결제창을 닫은 경우)
    $cutoff = (new DateTime('-30 minutes', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i');
    $thread['payments'] = array_values(array_filter($thread['payments'] ?? [], function ($p) use ($cutoff) {
        return $p['status'] !== 'pending' || $p['created_at'] >= $cutoff;
    }));
    $orderId = $quote['ref'] . '-' . bin2hex(random_bytes(4));
    $driver = payment_driver($config);
    $currency = $driver === 'payverse' ? $config['payment']['payverse_currency'] : 'KRW';
    $thread['payments'][] = ['order_id' => $orderId, 'amount' => $st['next'], 'kind' => $st['next_kind'], 'status' => 'pending',
        'provider' => $driver, 'currency' => $currency, 'offer_id' => $offer['id'], 'created_at' => now_kst()];
    save_thread($config, $thread);
    $back = rtrim($config['site_url'], '/') . '/quote-pay.php?ref=' . rawurlencode($quote['ref']) . '&t=' . quote_token($config, $quote['ref'], 'customer');
    $m = MAIL[$quote['lang']];
    $orderName = mb_substr('Korea Bus Charter ' . $quote['ref'] . ' (' . ($m['kind'][$st['next_kind']] ?? '') . ')', 0, 100);
    if ($driver === 'payverse') {
        // 통합결제창(리다이렉트 방식): 서명은 서버에서 만들어 넘김 (secretKey 는 브라우저로 보내지 않음)
        $reqDate = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('YmdHis');
        $amount = payverse_amount($st['next']);
        return [
            'success' => true,
            'provider' => 'payverse',
            'sdk_url' => payverse_sdk_url($config),
            'params' => [
                'mid' => $config['payment']['payverse_mid'],
                'clientKey' => $config['payment']['payverse_client_key'],
                'orderId' => $orderId,
                'customerId' => 'c' . substr(hash('sha256', quote_secret($config) . '|' . $quote['fields']['email']), 0, 28),
                'productName' => $orderName,
                'requestCurrency' => $currency,
                'requestAmount' => $amount,
                'reqDate' => $reqDate,
                'returnUrl' => $back,
                'webhookUrl' => rtrim($config['site_url'], '/') . '/payverse-webhook.php',
                'billkeyReq' => 'N',
                'mallReserved' => $quote['ref'],
                'sign' => payverse_sign($config, [$config['payment']['payverse_mid'], $orderId, $amount, $reqDate]),
            ],
        ];
    }
    return [
        'success' => true,
        'provider' => 'toss',
        'client_key' => $config['payment']['toss_client_key'],
        'order_id' => $orderId,
        'amount' => $st['next'],
        'order_name' => $orderName,
        'customer_name' => $quote['fields']['name'],
        'customer_email' => $quote['fields']['email'],
        'customer_key' => 'c_' . substr(hash('sha256', quote_secret($config) . '|' . $quote['fields']['email']), 0, 40),
        'success_url' => $back,
        'fail_url' => $back . '&fail=1',
    ];
}

/**
 * 표준가 예약 요청에 대한 담당자 결정. 수락 = 예약 확정(고객 메일), 거절 = 받은 돈 전액 환불 + 안내 메일 + 종료.
 * 업체 배차는 수락 전에 담당자가 잡아둠 (수락 = 차가 확보됨)
 */
function decide_booking(array $config, array $quote, array $thread, string $decision, string $reason): array
{
    if (!in_array($thread['status'], ['quoted', 'accepted'], true)) {
        respond(409, ['success' => false, 'error' => 'Status changed', 'status' => $thread['status']]);
    }
    if ($decision === 'accept') {
        $mail = change_status($config, $quote, $thread, 'booked', '');
        return ['success' => true, 'mail' => $mail];
    }
    if ($decision !== 'reject') {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['decision']]);
    }
    $reason = $reason !== '' ? $reason : '배차 불가';
    // 받은 결제는 모두 환불 (하나라도 실패하면 상태는 그대로 두고 알림)
    $refunded = 0;
    foreach ($thread['payments'] ?? [] as $i => $p) {
        $left = (int) $p['amount'] - (int) ($p['refunded'] ?? 0);
        if (!in_array($p['status'], ['paid', 'partial_refunded'], true) || $left <= 0) {
            continue;
        }
        list($ok, $err) = payment_refund($config, $p, $left, '예약 불가: ' . $reason, $p['order_id'] . '-r' . count($p['refunds'] ?? []));
        if (!$ok) {
            save_thread($config, $thread);
            respond(502, ['success' => false, 'error' => 'Refund failed', 'detail' => $err]);
        }
        $p['refunded'] = (int) $p['amount'];
        $p['refunds'][] = staff_tag(['amount' => $left, 'reason' => '예약 불가: ' . $reason, 'at' => now_kst()]);
        $p['status'] = 'refunded';
        $thread['payments'][$i] = $p;
        $refunded += $left;
    }
    $thread['closed_from'] = $thread['status'];
    $thread['closed_reason'] = '예약 불가: ' . $reason;
    $thread['status'] = 'closed';
    system_message($thread, 'rejected', $refunded ? krw($refunded) : '');
    save_thread($config, $thread);
    audit('quote.decide', 'quote:' . $quote['ref'], ['decision' => 'reject', 'reason' => $reason, 'refunded' => $refunded]);
    $m = MAIL[$quote['lang']];
    $mail = send_mail($config, $quote['fields']['email'], fill($m['reject_subject'], ['ref' => $quote['ref']]),
        reject_mail_body($quote, $m, customer_link($config, $quote['ref']), $refunded));
    post_slack_blocks($config, '🚫 예약 거절 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '🚫 *예약 요청 거절* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name']) . ' · 사유: ' . slack_escape($reason)
            . ($refunded ? "\n전액 환불 " . krw($refunded) : '') . "\n고객 메일: " . ['sent' => '발송됨', 'failed' => '⚠️ 발송 실패', 'off' => '⚠️ 미설정'][$mail]]],
    ]);
    return ['success' => true, 'mail' => $mail, 'refunded' => $refunded];
}

/** 결제 취소 (amount 를 비우면 남은 금액 전부) */
function refund_payment(array $config, array $quote, array $thread, array $input): array
{
    $orderId = clean_text($input['order_id'] ?? '', 80);
    $reason = clean_text($input['reason'] ?? '', 200);
    if ($reason === '') {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['reason']]);
    }
    $idx = null;
    foreach ($thread['payments'] ?? [] as $i => $p) {
        if ($p['order_id'] === $orderId && in_array($p['status'], ['paid', 'partial_refunded'], true)) {
            $idx = $i;
        }
    }
    if ($idx === null) {
        respond(404, ['success' => false, 'error' => 'Payment not found']);
    }
    $p = $thread['payments'][$idx];
    $left = (int) $p['amount'] - (int) ($p['refunded'] ?? 0);
    $amount = isset($input['amount']) && $input['amount'] !== '' ? parse_krw((string) $input['amount']) : $left;
    if (!$amount || $amount < 1 || $amount > $left) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => ['amount']]);
    }
    // 같은 환불이 두 번 나가지 않게 (네트워크 재시도 대비)
    list($ok, $err) = payment_refund($config, $p, $amount, $reason, $orderId . '-r' . count($p['refunds'] ?? []));
    if (!$ok) {
        respond(502, ['success' => false, 'error' => 'Refund failed', 'detail' => $err]);
    }
    $p['refunded'] = (int) ($p['refunded'] ?? 0) + $amount;
    $p['refunds'][] = staff_tag(['amount' => $amount, 'reason' => $reason, 'at' => now_kst()]);
    $p['status'] = $p['refunded'] >= (int) $p['amount'] ? 'refunded' : 'partial_refunded';
    $thread['payments'][$idx] = $p;
    system_message($thread, 'refunded', krw($amount));
    save_thread($config, $thread);
    audit('payment.refund', 'quote:' . $quote['ref'], ['order_id' => $orderId, 'amount' => $amount, 'reason' => $reason]);
    $m = MAIL[$quote['lang']];
    $mail = send_mail($config, $quote['fields']['email'], fill($m['refund_subject'], ['ref' => $quote['ref']]),
        refund_mail_body($quote, $m, customer_link($config, $quote['ref']), $amount));
    post_slack_blocks($config, '↩️ 환불 ' . $quote['ref'], [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '↩️ *환불 처리* · ' . $quote['ref'] . ' · ' . slack_escape($quote['fields']['name']) . ' · ' . krw($amount) . "\n사유: " . slack_escape($reason)
            . "\n고객 메일: " . ['sent' => '발송됨', 'failed' => '⚠️ 발송 실패', 'off' => '⚠️ 미설정'][$mail]]],
    ]);
    return ['success' => true, 'mail' => $mail];
}

/** 결제 안내: 이번 건에 담당자가 적은 문구 > 정책 파일의 언어별 기본 문구 */
function payment_text(array $quote, string $payment): string
{
    if ($payment !== '') {
        return $payment;
    }
    $policy = load_policy();
    return (string) ($policy['payment'][$quote['lang']] ?? $policy['payment']['en'] ?? '');
}

main();
