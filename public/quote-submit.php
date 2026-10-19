<?php
/**
 * 견적 요청 접수 (quote-form.js → 이 스크립트)
 *
 * 1) 입력 검증·정리 (클라이언트 값은 신뢰하지 않고 서버에서 다시 계산)
 * 2) 접수번호 발급 + quote-data/ 에 JSONL 백업 (Slack 무료 플랜 90일 제한 대비)
 * 3) Slack 알림: 요약 + 추가 확인 필요 항목 + 업체 요청서(고객 연락처 제외) + 업체 회신 폼 링크
 * 4) 고객 확인 메일 (고객 언어, 빠진 정보 요청 + 포함 항목 + 날짜로 계산한 예약금·취소 안내)
 *
 * 설정: quote_config.php (quote_config.php.example 참고), 고객용 정책: quote-policy.json
 * Slack Webhook URL 은 환경 변수 SLACK_WEBHOOK_URL 또는 기존 slack_webhook_config.php 도 사용합니다.
 * JS가 꺼진 기본 폼(name/contact/email/message)도 받아서 처리한 뒤 원래 페이지로 돌려보냅니다.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';

// 최상위 const 는 실행 순서대로 정의되므로 main() 은 파일 맨 끝에서 호출합니다.
function main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        respond(405, ['success' => false, 'error' => 'Method not allowed']);
    }

    $config = load_config();
    $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
    if (!$isJson) {
        // JS 없는 기본 폼: 결과를 JSON 대신 고객 언어의 안내 페이지로
        $GLOBALS['kbc_render_html'] = function (int $status, array $body) {
            fallback_page($status, $body, $_POST['lang'] ?? 'en');
        };
    }
    $input = $isJson ? json_decode((string) file_get_contents('php://input'), true) : fallback_input();
    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }

    // 스팸: 숨긴 입력칸이 채워졌거나 2초 안에 제출되면 저장·알림 없이 성공처럼 응답
    $fields = is_array($input['fields'] ?? null) ? $input['fields'] : [];
    $isBot = trim((string) ($fields['website'] ?? '')) !== ''
        || ($isJson && (int) ($input['elapsed_ms'] ?? 0) < 2000);
    if ($isBot) {
        finish($isJson, ['success' => true, 'ref' => make_ref($config), 'email_sent' => false]);
    }

    if (!rate_limit_ok($config)) {
        respond(429, ['success' => false, 'error' => 'Too many requests']);
    }

    $lang = in_array($input['lang'] ?? '', ['en', 'ko', 'ja', 'zh'], true) ? $input['lang'] : 'en';
    $type = in_array($input['service_type'] ?? '', ['airport', 'transfer', 'day', 'multi', 'other'], true) ? $input['service_type'] : '';
    $f = clean_fields($fields);
    $errors = validate($type, $f);
    if ($errors) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $errors]);
    }

    $quote = [
        'ref' => make_ref($config),
        'received_at' => (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i:s'),
        'lang' => $lang,
        'type' => $type,
        'fields' => $f,
        'missing' => missing_items($type, $f),
        'vehicle' => vehicle_for($type, $f),
    ];
    $quote['large'] = $quote['vehicle'] && $quote['vehicle']['count'] >= 3;
    if (!isset($f['pax']) && isset($f['mt_itinerary'])) {
        $quote['pax_estimate'] = extract_pax($f['mt_itinerary']);
    }

    $instant = instant_price($config, $type, $f, $quote['vehicle']);
    if ($instant['total']) {
        $quote['instant'] = $instant;
    } elseif (in_array($type, ['airport', 'transfer', 'day'], true)) {
        $quote['instant_reason'] = $instant['reason'];
    }

    append_jsonl($config, 'quotes', $quote);
    $quote['email_status'] = isset($quote['instant']) ? create_instant_offer($config, $quote) : send_confirmation($config, $quote);
    $slackOk = post_to_slack($config, $quote);

    if (!$slackOk && $quote['email_status'] !== 'sent') {
        // 접수는 저장됐고 관리센터 목록에도 보이므로 고객에게는 성공으로 안내 (실패로 보이면 중복 제출함)
        error_log('[quote] notification failed for ' . $quote['ref']);
    }
    finish($isJson, ['success' => true, 'ref' => $quote['ref'], 'email_sent' => $quote['email_status'] === 'sent', 'link' => customer_link($config, $quote['ref']),
        'instant' => isset($quote['instant']), 'price' => $quote['instant']['total'] ?? null]);
}

/**
 * 표준가 예약 요청: 견적(offer)을 바로 만들어 고객이 견적 페이지에서 결제·수락할 수 있게 함.
 * 업체 배차는 담당자가 이어서 진행 (결제 후 [예약 확정]). 결과: 고객 메일 발송 상태
 */
function create_instant_offer(array $config, array $quote): string
{
    $tz = new DateTimeZone('Asia/Seoul');
    $today = (new DateTime('today', $tz))->format('Y-m-d');
    $trip = trip_date($quote);
    // 표준가는 3일간 유효, 출발 전날을 넘지 않게
    $valid = (new DateTime('+3 days', $tz))->format('Y-m-d');
    if ($trip) {
        $valid = min($valid, max($today, (new DateTime($trip, $tz))->modify('-1 day')->format('Y-m-d')));
    }
    list($included, $extra) = cost_split($quote, load_policy());
    $in = $quote['instant'];
    $offer = [
        'id' => 1,
        'created_at' => (new DateTime('now', $tz))->format('Y-m-d H:i'),
        'price' => (int) $in['total'],
        'vehicle' => vehicle_label($in['vehicle'], $in['count'], $quote['lang']),
        'valid_until' => $valid,
        'note' => '',
        'included' => array_values(array_unique(array_merge(['vehicle', 'driver'], $included))),
        'extra' => array_values(array_diff($extra, ['vehicle', 'driver'])),
        'overtime_rate' => null,
        'operator' => null,
        'operator_price' => null,
        'operator_vat_included' => null,
        'source' => 'instant',
    ];
    $thread = load_thread($config, $quote['ref']);
    $thread['offers'][] = $offer;
    $thread['status'] = 'quoted';
    save_thread($config, $thread);

    $m = MAIL[$quote['lang']];
    $link = customer_link($config, $quote['ref']);
    return send_mail($config, $quote['fields']['email'], fill($m['instant_subject'], ['ref' => $quote['ref']]),
        offer_mail_body($quote, $offer, array_merge($m, ['offer_intro' => $m['instant_intro']]), $link, payment_enabled($config) ? $link . '#pay' : ''));
}

// ======================================================================
// 입력
// ======================================================================

function finish(bool $isJson, array $body): void
{
    respond(200, $body); // 기본 폼이면 respond() 가 안내 페이지를 그림
}

/** JS 없는 기본 폼의 결과 페이지 (고객 언어) */
function fallback_page(int $status, array $body, string $lang): void
{
    $t = [
        'en' => ['ok' => 'Request received', 'ref' => 'Reference number', 'okmsg' => 'We will email you shortly. There is no need to submit again.', 'err' => 'Please check your input', 'errmsg' => 'Some required details are missing or invalid (name, email, phone, trip details). Please go back and try again.', 'rate' => 'Too many requests. Please try again in a few minutes.', 'back' => 'Back to the website'],
        'ko' => ['ok' => '견적 요청이 접수되었습니다', 'ref' => '접수번호', 'okmsg' => '곧 메일로 연락드리겠습니다. 다시 제출하지 않으셔도 됩니다.', 'err' => '입력 내용을 확인해 주세요', 'errmsg' => '이름, 이메일, 전화번호, 일정 중 빠지거나 형식이 틀린 항목이 있습니다. 돌아가서 다시 시도해 주세요.', 'rate' => '요청이 너무 많습니다. 몇 분 후 다시 시도해 주세요.', 'back' => '사이트로 돌아가기'],
        'ja' => ['ok' => 'お見積り依頼を受け付けました', 'ref' => '受付番号', 'okmsg' => 'まもなくメールでご連絡します。再送信は不要です。', 'err' => '入力内容をご確認ください', 'errmsg' => 'お名前・メール・電話番号・日程に未入力または誤りがあります。戻ってもう一度お試しください。', 'rate' => 'リクエストが多すぎます。数分後にもう一度お試しください。', 'back' => 'サイトに戻る'],
        'zh' => ['ok' => '已收到您的报价请求', 'ref' => '受理编号', 'okmsg' => '我们会尽快通过邮件联系您，无需重新提交。', 'err' => '请检查填写内容', 'errmsg' => '姓名、邮箱、电话或行程信息有遗漏或格式错误，请返回重试。', 'rate' => '请求过多，请几分钟后再试。', 'back' => '返回网站'],
    ][$lang] ?? null;
    if (!$t) {
        fallback_page($status, $body, 'en');
        return;
    }
    $page = ['en' => 'index_v2.html', 'ko' => 'index_v2_ko.html', 'ja' => 'index_v2_ja.html', 'zh' => 'index_v2_zh.html'][$lang];
    $ok = $status === 200 && !empty($body['success']);
    $h = function ($s) {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    };
    http_response_code($ok ? 200 : $status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<meta name="robots" content="noindex"><title>Korea Bus Charter</title><link rel="stylesheet" href="styles_v2.css"></head>'
        . '<body><section class="quote-section"><div class="container"><div class="quote-form qf-success">'
        . ($ok
            ? '<div class="qf-success-icon">✅</div><h3>' . $h($t['ok']) . '</h3><p class="qf-ref">' . $h($t['ref']) . ': <strong>' . $h($body['ref'] ?? '') . '</strong></p><p>' . $h($t['okmsg']) . '</p>'
            : '<div class="qf-success-icon">⚠️</div><h3>' . $h($t['err']) . '</h3><p>' . $h($status === 429 ? $t['rate'] : $t['errmsg']) . '</p>')
        . '<p><a class="btn btn-primary" href="' . $page . '#quote">' . $h($t['back']) . '</a></p>'
        . '</div></div></section></body></html>';
}

/** JS가 꺼진 기본 폼 → 자유 입력 문의로 변환 */
function fallback_input(): array
{
    return [
        'lang' => $_POST['lang'] ?? 'en',
        'service_type' => 'other',
        'fields' => [
            'name' => $_POST['name'] ?? '',
            'email' => $_POST['email'] ?? '',
            'phone' => $_POST['contact'] ?? '',
            'mt_itinerary' => $_POST['message'] ?? '',
            'website' => $_POST['website'] ?? '',
        ],
    ];
}

const FIELD_SPEC = [
    'ap_direction' => ['enum', ['pickup', 'dropoff', 'both']],
    'ap_airport' => ['enum', ['icn1', 'icn2', 'gmp', 'pus', 'cju', 'port', 'other']], 'ap_airport_other' => ['text', 100],
    'vehicle_pref' => ['enum', ['sedan', 'van7', 'van9', 'mini15', 'prem20', 'mini25', 'limo28', 'bus45']],
    'ap_zone' => ['zone'], 'tr_from_zone' => ['zone'], 'tr_to_zone' => ['zone'], 'dy_zone' => ['zone'],
    // 주소 검색(구글 장소)으로 고른 곳. 좌표는 서버가 장소 ID 로 다시 조회 (클라이언트 좌표는 안 믿음)
    'ap_place_id' => ['text', 300], 'tr_from_place_id' => ['text', 300], 'tr_to_place_id' => ['text', 300], 'dy_place_id' => ['text', 300],
    'ap_date' => ['date'], 'ap_time' => ['time'], 'ap_flight' => ['text', 10], 'ap_place' => ['text', 300],
    'ap_return_date' => ['date'], 'ap_return_time' => ['time'], 'ap_return_flight' => ['text', 10],
    'ap_split' => ['bool'], 'ap_split_detail' => ['text', 1000],
    'tr_from' => ['text', 300], 'tr_to' => ['text', 300], 'tr_date' => ['date'], 'tr_time' => ['time'],
    'tr_roundtrip' => ['bool'], 'tr_return_date' => ['date'], 'tr_return_time' => ['time'],
    'tr_stop1' => ['text', 300], 'tr_stop2' => ['text', 300], 'tr_stop3' => ['text', 300], 'tr_wait' => ['bool'],
    'dy_date' => ['date'], 'dy_time' => ['time'], 'dy_hours' => ['enum', ['4', '6', '8', '10', '12']],
    'dy_start' => ['text', 300], 'dy_places' => ['text', 1000],
    'mt_itinerary' => ['text', 8000], 'mt_pax' => ['int'], 'mt_start' => ['date'], 'mt_end' => ['date'], 'mt_luggage' => ['enum', ['none', 'one', 'many']],
    'pax' => ['int'], 'bags_large' => ['int'], 'bags_carry' => ['int'], 'golf' => ['int'],
    'sp_sports' => ['bool'], 'sp_ski' => ['bool'], 'sp_stroller' => ['bool'],
    'notes' => ['text', 2000], 'large_note' => ['text', 1000],
    'name' => ['text', 100], 'org_name' => ['text', 150], 'email' => ['email'], 'phone_cc' => ['text', 6], 'phone' => ['text', 30],
];

const REQUIRED = [
    'airport' => ['ap_date', 'ap_time', 'ap_place', 'pax'],
    'transfer' => ['tr_from', 'tr_to', 'tr_date', 'tr_time', 'pax'],
    'day' => ['dy_date', 'dy_time', 'dy_start', 'pax'],
    'multi' => ['mt_itinerary', 'mt_start', 'pax'],
    'other' => ['mt_itinerary'],
];

/** 정해진 필드만 남기고 형식에 맞지 않는 값은 버림 */
function clean_fields(array $raw): array
{
    $out = [];
    foreach (FIELD_SPEC as $name => $spec) {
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
            case 'zone':
                // 요금표의 지역 또는 '기타'(표준가 대신 견적)
                $v = (string) $v === 'other' || isset(load_pricing()['zones'][(string) $v]) ? (string) $v : '';
                break;
            case 'date':
                // 2026-02-31 같은 없는 날짜는 버림
                $v = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $v, $dm) && checkdate((int) $dm[2], (int) $dm[3], (int) $dm[1]) ? (string) $v : '';
                break;
            case 'time':
                $v = preg_match('/^\d{2}:\d{2}$/', (string) $v) ? (string) $v : '';
                break;
            case 'int':
                $v = is_numeric($v) ? max(0, min(2000, (int) $v)) : '';
                break;
            case 'bool':
                $v = !empty($v) && $v !== '0';
                break;
            case 'email':
                $v = filter_var(clean_text($v, 200), FILTER_VALIDATE_EMAIL) ?: '';
                break;
        }
        if ($v !== '' && $v !== false) {
            $out[$name] = $v;
        }
    }
    // 여러 날 대절의 인원 칸(mt_pax)은 다른 유형의 인원(pax)과 같은 값으로 합침
    if (isset($out['mt_pax'])) {
        $out['pax'] = $out['pax'] ?? $out['mt_pax'];
        unset($out['mt_pax']);
    }
    if (isset($out['ap_flight'])) {
        $out['ap_flight'] = strtoupper(str_replace(' ', '', $out['ap_flight']));
    }
    if (isset($out['ap_return_flight'])) {
        $out['ap_return_flight'] = strtoupper(str_replace(' ', '', $out['ap_return_flight']));
    }
    return $out;
}

function validate(string $type, array $f): array
{
    if ($type === '') {
        return ['service_type'];
    }
    $missing = [];
    foreach (array_merge(REQUIRED[$type], ['name', 'email', 'phone']) as $name) {
        if (!isset($f[$name])) {
            $missing[] = $name;
        }
    }
    if (isset($f['pax']) && $f['pax'] < 1) {
        $missing[] = 'pax';
    }
    // 날짜 앞뒤: 복귀·종료가 시작보다 앞이면 거부
    foreach ([['ap_date', 'ap_return_date'], ['tr_date', 'tr_return_date'], ['mt_start', 'mt_end']] as list($from, $to)) {
        if (isset($f[$from], $f[$to]) && $f[$to] < $f[$from]) {
            $missing[] = $to;
        }
    }
    return array_values(array_unique($missing));
}

// ======================================================================
// 서버 쪽 계산: 빠진 정보, 추천 차량 (quote-form.js 와 같은 규칙)
// ======================================================================

/** 자유 입력에서 항목 언급 여부 감지 (quote-form.js DETECTORS 와 동일) */
function detect_items(string $text): array
{
    $month = '(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)';
    $patterns = [
        'date' => [
            '/\b\d{1,2}(?:st|nd|rd|th)?\s+(?:of\s+|de\s+)?' . $month . '\b/iu',
            '/\b' . $month . '\.?\s+\d{1,2}(?:st|nd|rd|th)?\b/iu',
            '/(?<![\d\/])\d{1,2}\/\d{1,2}(?:\/\d{2,4})?(?![\d\/])/u',
            '/\d{4}-\d{1,2}-\d{1,2}/u',
            '/\d{1,2}\s*월\s*\d{1,2}\s*일/u',
            '/\d{1,2}\s*月\s*\d{1,2}\s*日/u',
        ],
        'pax' => [
            '/\d+\s*(?:-|–|to)?\s*(?:\d+\s*)?(?:pax|people|persons?|passengers?|guests|members|participants|students|travell?ers|adults|personas|명|人|位|名)/iu',
            '/(?:group of|group size|number of pax|passengers?|pax)\s*[:\-]?\s*\d+/iu',
        ],
        'stay' => [
            '/hotel|hostel|resort|accommodation|lodg|airbnb|guest\s*house|\bstay|숙소|호텔|리조트|게스트하우스|ホテル|宿泊|酒店|住宿|民宿/iu',
            '/seoul|busan|jeju|incheon|suwon|gyeongju|daegu|jeonju|gangneung|sokcho|chuncheon|yeosu|pyeongchang|myeong-?dong|hongdae|gangnam|서울|부산|제주|인천|수원|경주|대구|전주|강릉|속초|춘천|여수|명동|홍대|강남|ソウル|釜山|済州|首尔|济州/iu',
        ],
        'time' => [
            '/\b\d{1,2}:\d{2}\b/u',
            '/\b\d{1,2}\s?(?:am|pm)\b/iu',
            '/\d+\s*(?:hours?|hrs?|시간|時間|小时|小時)/iu',
            '/오전|오후|午前|午後|上午|下午|morning|evening|full[\s-]?day|half[\s-]?day/iu',
        ],
        'luggage' => [
            '/luggage|suitcase|baggage|\bbags?\b|carrier|짐|캐리어|수하물|maleta|equipaje|行李|荷物|スーツケース/iu',
        ],
    ];
    $found = [];
    foreach ($patterns as $key => $list) {
        $found[$key] = false;
        foreach ($list as $re) {
            if (preg_match($re, $text)) {
                $found[$key] = true;
                break;
            }
        }
    }
    return $found;
}

/** 자유 입력에서 인원 추출. 여러 숫자가 있으면 가장 큰 값, "15-20명" 같은 범위는 큰 쪽 */
function extract_pax(string $text): ?int
{
    $nums = [];
    if (preg_match_all('/(\d{1,4})(?:\s*(?:-|–|~|to)\s*(\d{1,4}))?\s*(?:pax|people|persons?|passengers?|guests|members|participants|students|travell?ers|adults|personas|명|人|位|名)/iu', $text, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) {
            $nums[] = !empty($match[2]) ? $match[2] : $match[1];
        }
    }
    if (preg_match_all('/(?:group of|group size|number of pax|passengers?|pax)\s*[:\-]?\s*(\d{1,4})/iu', $text, $m)) {
        $nums = array_merge($nums, $m[1]);
    }
    $nums = array_filter(array_map('intval', $nums), function ($n) {
        return $n >= 1 && $n <= 2000;
    });
    return $nums ? max($nums) : null;
}

/** 고객에게 다시 물어볼 항목 */
function missing_items(string $type, array $f): array
{
    $missing = [];
    $noLuggage = !isset($f['bags_large']) && !isset($f['bags_carry']);
    switch ($type) {
        case 'airport':
            if (($f['ap_airport'] ?? '') === 'other' && !isset($f['ap_airport_other'])) {
                $missing[] = 'airport';
            }
            // 편명은 픽업(도착)일 때만 필요. 샌딩은 출발 시각만 있으면 견적 가능
            if (!isset($f['ap_flight']) && ($f['ap_direction'] ?? 'pickup') !== 'dropoff') {
                $missing[] = 'flight';
            }
            if ($noLuggage) {
                $missing[] = 'luggage';
            }
            break;
        case 'transfer':
            // 시내 1회 이동은 짐이 견적에 거의 영향이 없어 묻지 않음
            break;
        case 'day':
            if (!isset($f['dy_places'])) {
                $missing[] = 'places';
            }
            break;
        default:
            $found = detect_items($f['mt_itinerary'] ?? '');
            $found['date'] = $found['date'] || isset($f['mt_start']);
            $found['pax'] = $found['pax'] || isset($f['pax']);
            $found['luggage'] = $found['luggage'] || isset($f['mt_luggage']);
            foreach ($found as $key => $ok) {
                if (!$ok) {
                    $missing[] = $key;
                }
            }
    }
    return $missing;
}

/**
 * 추천 차량 (고객이 차종을 고르면 그 차종으로 대수만 계산). quote-form.js recommendVehicle 과 같은 규칙.
 * 결과: ['key' => 'limo28', 'seats' => 28, 'count' => 1, 'pax' => 12, 'bags' => 18, 'assumed' => false]
 * 짐을 안 적은 공항 건과, 원문에 짐·공항이 언급된 자유 입력은 1인 1개로 가정 (assumed = true)
 */
function vehicle_for(string $type, array $f): ?array
{
    $assumed = false;
    if ($type === 'multi' || $type === 'other') {
        $text = $f['mt_itinerary'] ?? '';
        $pax = $f['pax'] ?? extract_pax($text);
        $luggage = $f['mt_luggage'] ?? null;
        if ($luggage === 'none') {
            $bags = 0;
        } elseif ($luggage === 'many') {
            $bags = (int) ceil($pax * 1.5);
        } elseif ($luggage === 'one') {
            $bags = $pax;
        } else {
            $mentioned = preg_match('/luggage|suitcase|baggage|airport|aiport|\bicn\b|캐리어|짐|공항|行李|荷物|机场|空港/iu', $text);
            $bags = $mentioned ? $pax : 0;
            $assumed = (bool) $mentioned;
        }
        if (preg_match('/golf|골프|ゴルフ|高尔夫/iu', $text)) {
            $bags += $pax;
        }
    } else {
        $pax = $f['pax'] ?? 0;
        $hasBags = isset($f['bags_large']) || isset($f['bags_carry']) || isset($f['golf']);
        $bags = ($f['bags_large'] ?? 0) + ($f['golf'] ?? 0) + (int) ceil(($f['bags_carry'] ?? 0) / 3);
        if (!$hasBags && $type === 'airport') {
            $bags = $pax;
            $assumed = true;
        }
    }
    if (!$pax) {
        return null;
    }
    $result = ['pax' => $pax, 'bags' => $bags, 'assumed' => $assumed];
    $pref = $f['vehicle_pref'] ?? '';
    if (isset(VEHICLE_TYPES[$pref])) {
        $v = VEHICLE_TYPES[$pref];
        $count = (int) max(1, ceil($pax / ($v['seats'] - 1)), ceil($bags / $v['bags']));
        return ['key' => $pref, 'seats' => $v['seats'], 'count' => $count, 'chosen' => true] + $result;
    }
    $auto = array_filter(VEHICLE_TYPES, function ($v) {
        return $v['auto'];
    });
    foreach ($auto as $key => $v) {
        if ($pax <= $v['seats'] - 1 && $bags <= $v['bags']) {
            return ['key' => $key, 'seats' => $v['seats'], 'count' => 1] + $result;
        }
    }
    $big = VEHICLE_TYPES['bus45'];
    $count = (int) max(ceil($pax / ($big['seats'] - 1)), ceil($bags / $big['bags']));
    // 조합 대안: 대형버스 (n-1)대 + 남는 인원에 맞는 작은 차 1대
    $restPax = $pax - ($big['seats'] - 1) * ($count - 1);
    $restBags = max(0, $bags - $big['bags'] * ($count - 1));
    foreach ($auto as $key => $v) {
        if ($key !== 'bus45' && $restPax <= $v['seats'] - 1 && $restBags <= $v['bags']) {
            $result['alt'] = ['key' => $key, 'seats' => $v['seats'], 'big' => $count - 1];
            break;
        }
    }
    return ['key' => 'bus45', 'seats' => $big['seats'], 'count' => $count] + $result;
}

// ======================================================================
// 보관
// ======================================================================

/** 접수번호. 이미 있는 번호면 다시 뽑음 (겹치면 다른 고객의 정보가 보일 수 있음) */
function make_ref(?array $config = null): string
{
    $now = new DateTime('now', new DateTimeZone('Asia/Seoul'));
    for ($i = 0; $i < 20; $i++) {
        $ref = 'KBC-' . $now->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
        if (!$config || !find_quote($config, $ref)) {
            return $ref;
        }
    }
    return $ref;
}

// ======================================================================
// Slack (내부용, 한국어)
// ======================================================================

function schedule_summary(array $q): string
{
    $f = $q['fields'];
    switch ($q['type']) {
        case 'airport':
            return ko_date($f['ap_date'], $f['ap_time']) . "\n" . KO['airport'][$f['ap_airport'] ?? 'other']
                . (isset($f['ap_flight']) ? ' · ' . $f['ap_flight'] : '');
        case 'transfer':
            return ko_date($f['tr_date'], $f['tr_time']) . (!empty($f['tr_roundtrip']) ? ' (왕복)' : '');
        case 'day':
            return ko_date($f['dy_date'], $f['dy_time']) . ' · ' . ($f['dy_hours'] ?? '?') . '시간';
        default:
            return '원문 참고';
    }
}

function post_to_slack(array $config, array $q): bool
{
    $f = $q['fields'];
    $phone = trim(($f['phone_cc'] ?? '') . ' ' . ($f['phone'] ?? ''));
    $pax = isset($f['pax']) ? $f['pax'] . '명' : (extract_pax($f['mt_itinerary'] ?? '') ? '약 ' . extract_pax($f['mt_itinerary']) . '명 (원문 기준)' : '원문 참고');
    $vehicle = $q['vehicle'] ? vehicle_summary($q['vehicle']) : '-';
    $missing = $q['missing']
        ? '⚠️ *고객에게 추가 확인 필요:* ' . implode(', ', array_map(function ($k) {
            return KO['missing'][$k];
        }, $q['missing']))
        : '✅ 견적에 필요한 기본 정보가 모두 있습니다';
    $mail = ['sent' => '발송됨' . ($q['missing'] ? ' (빠진 정보 요청 포함)' : ''), 'failed' => '⚠️ 발송 실패', 'off' => '미설정'][$q['email_status']];

    $blocks = [
        ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => mb_substr(($q['large'] ? '🔥 대형 단체 · ' : '🚌 ') . KO['type'][$q['type']] . ' · ' . $q['ref'], 0, 150)]],
        ['type' => 'section', 'fields' => [
            ['type' => 'mrkdwn', 'text' => "*고객*\n" . slack_escape($f['name']) . (isset($f['org_name']) ? "\n" . slack_escape($f['org_name']) : '')],
            ['type' => 'mrkdwn', 'text' => "*연락*\n" . slack_escape($f['email']) . "\n" . slack_escape($phone)],
            ['type' => 'mrkdwn', 'text' => "*일정*\n" . slack_escape(schedule_summary($q))],
            ['type' => 'mrkdwn', 'text' => "*인원*\n" . slack_escape($pax)],
            ['type' => 'mrkdwn', 'text' => "*추천 차종*\n" . $vehicle],
            ['type' => 'mrkdwn', 'text' => "*언어*\n" . KO['lang'][$q['lang']] . ' 페이지'],
        ]],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => isset($q['instant'])
            ? '⚡ *표준가 예약 요청* · 고객에게 ' . number_format($q['instant']['total']) . '원 견적이 자동 발송됐습니다 (결제 대기). 업체 단가가 이보다 낮은 곳으로 배차를 잡아주세요.'
            : $missing]],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => "*📋 업체 요청서* (고객 연락처 제외, 그대로 복사해서 전달)\n```" . slack_escape(mb_substr(operator_sheet($q), 0, 2800)) . '```']],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*🔗 업체 회신 폼:* <' . operator_link($config, $q['ref']) . '|견적 입력 링크> (요청서와 함께 업체에 전달하면, 회신이 이 채널에 정리되어 올라옵니다)']],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*🛠 담당자 화면:* <' . admin_link($config, $q['ref']) . '|고객에게 메시지·견적 보내기> (빠진 정보를 물어볼 때도 여기서)']],
    ];
    if (isset($f['mt_itinerary'])) {
        foreach (mb_str_split_safe(slack_escape($f['mt_itinerary']), 2800) as $i => $chunk) {
            $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => ($i === 0 ? "*고객 일정 원문*\n" : '') . '```' . $chunk . '```']];
        }
    }
    $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' =>
        '📧 확인 메일: ' . $mail . ' · 접수 ' . $q['received_at'] . ' KST · <mailto:' . slack_escape($f['email']) . '|답장하기>']]];

    return post_slack_blocks($config, (isset($q['instant']) ? '⚡ 표준가 예약 요청 ' : ($q['large'] ? '🔥 대형 단체 ' : '🚌 새 견적 요청 ')) . $q['ref'] . ' (' . KO['type'][$q['type']] . ')', $blocks);
}

// ======================================================================
// 고객 확인 메일 (고객 언어)
// ======================================================================

/** 접수 확인 메일. 결과: sent / failed / off */
function send_confirmation(array $config, array $q): string
{
    $m = MAIL[$q['lang']];
    return send_mail($config, $q['fields']['email'], fill($m['subject'], ['ref' => $q['ref']]), mail_body($q, $m, customer_link($config, $q['ref'])));
}

// ======================================================================
// 설정
// ======================================================================

// geo.php 가 입력 정리·차량 계산 함수를 가져다 쓸 때는 실행하지 않음
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    main();
}
