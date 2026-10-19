<?php
/**
 * 견적 폼 보조 API (quote-form.js)
 *
 * GET  ?action=config&lang=        → 주소 검색 사용 여부, 지역 목록(주소 검색이 없을 때), 결제 사용 여부, 달력용 한국 공휴일
 * GET  ?action=autocomplete&q=&lang=&session= → 구글 장소 검색 결과 (한국 안)
 * POST {action: 'price', lang, service_type, fields, estimate} → 표준가 미리보기 (접수 때도 서버가 같은 계산을 다시 함)
 *   estimate=true: 아직 비어 있는 칸은 기본값(평일·1명·서울)으로 채워 예상가를 냄 → assumed 에 무엇을 가정했는지
 */

require_once __DIR__ . '/quote-submit.php'; // FIELD_SPEC · clean_fields · vehicle_for (main 은 실행 안 됨)

function geo_main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    $config = load_config();
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    $input = $isPost ? json_decode((string) file_get_contents('php://input'), true) : $_GET;
    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'Invalid request']);
    }
    $lang = in_array($input['lang'] ?? '', ['en', 'ko', 'ja', 'zh'], true) ? $input['lang'] : 'en';

    switch ($input['action'] ?? '') {
        case 'config':
            $zones = [];
            foreach (load_pricing()['zones'] ?? [] as $key => $z) {
                $zones[] = [$key, $z['name'][$lang] ?? $z['name']['en']];
            }
            // 달력에 표시할 한국 공휴일 (오늘부터 18개월)
            $from = date('Y-m-d');
            $until = date('Y-m-d', strtotime('+18 months'));
            $holidays = array_filter(korea_holidays(), function ($d) use ($from, $until) {
                return $d >= $from && $d <= $until;
            }, ARRAY_FILTER_USE_KEY);
            respond(200, ['success' => true, 'places' => places_enabled($config), 'zones' => $zones, 'payment' => payment_enabled($config), 'holidays' => $holidays]);
            break;
        case 'autocomplete':
            if (!rate_limit_ok($config, 'geo', 300)) {
                respond(429, ['success' => false, 'error' => 'Too many requests']);
            }
            $q = clean_text($input['q'] ?? '', 100);
            $session = preg_replace('/[^A-Za-z0-9-]/', '', (string) ($input['session'] ?? ''));
            respond(200, ['success' => true, 'items' => places_autocomplete($config, $q, $lang, $session)]);
            break;
        case 'price':
            if (!$isPost || !rate_limit_ok($config, 'price', 300)) {
                respond(429, ['success' => false, 'error' => 'Too many requests']);
            }
            $type = (string) ($input['service_type'] ?? '');
            $f = clean_fields(is_array($input['fields'] ?? null) ? $input['fields'] : []);
            $assumed = [];
            if (!empty($input['estimate'])) {
                list($f, $assumed) = estimate_defaults($type, $f);
                if ($assumed === null) {
                    // 1회 이동인데 출발지·도착지가 아직 없으면 거리를 알 수 없음 → 화면은 "고르면 바로 나옵니다" 안내
                    respond(200, ['success' => true, 'total' => null, 'need_route' => true]);
                }
            }
            $vehicle = vehicle_for($type, $f);
            $price = instant_price($config, $type, $f, $vehicle);
            if (!$price['total']) {
                respond(200, ['success' => true, 'total' => null, 'reason' => $price['reason']]);
            }
            respond(200, [
                'success' => true,
                'total' => $price['total'],
                'total_text' => krw($price['total']),
                'usd' => usd_text($price['total']),
                'vehicle' => vehicle_label($price['vehicle'], $price['count'], $lang),
                'legs' => array_map(function ($l) {
                    return ['km' => $l['km'], 'source' => $l['source'], 'surcharge' => $l['surcharge'], 'parts' => $l['parts']];
                }, $price['legs']),
                'hours' => $price['hours'],
                'estimate' => (bool) $assumed,
                'assumed' => $assumed,
            ]);
            break;
        default:
            respond(400, ['success' => false, 'error' => 'Unknown action']);
    }
}

/**
 * 예상가용 기본값: 비어 있는 날짜는 바로 예약 가능한 첫 평일, 인원은 1명, 공항 건 위치는 서울.
 * 결과: [채운 입력, 가정한 항목 목록(date|pax|place)] · 1회 이동에 출발지·도착지가 없으면 가정 목록 대신 null
 */
function estimate_defaults(string $type, array $f): array
{
    $assumed = [];
    $dateField = ['airport' => 'ap_date', 'transfer' => 'tr_date', 'day' => 'dy_date'][$type] ?? null;
    if (!$dateField) {
        return [$f, []];
    }
    if (!isset($f[$dateField])) {
        $d = new DateTime('today', new DateTimeZone('Asia/Seoul'));
        $d->modify('+' . (int) (load_pricing()['min_days_ahead'] ?? 2) . ' days');
        while ((int) $d->format('N') >= 6 || isset(korea_holidays()[$d->format('Y-m-d')])) {
            $d->modify('+1 day');
        }
        $f[$dateField] = $d->format('Y-m-d');
        $assumed[] = 'date';
    }
    if (empty($f['pax'])) {
        $f['pax'] = 1;
        $assumed[] = 'pax';
    }
    // '기타 지역'을 직접 고른 경우는 가정하지 않음 (견적 요청 안내가 나가야 함)
    if ($type === 'airport' && empty($f['ap_place_id']) && empty($f['ap_zone'])) {
        $f['ap_zone'] = 'seoul';
        $f['ap_airport'] = $f['ap_airport'] ?? 'icn1';
        $assumed[] = 'place';
    }
    if ($type === 'day' && empty($f['dy_place_id']) && empty($f['dy_zone'])) {
        $f['dy_zone'] = 'seoul'; // 하루 대절 요금은 위치와 무관 (위치 확인용)
    }
    if ($type === 'transfer') {
        $has = function ($prefix) use ($f) {
            return !empty($f[$prefix . '_place_id']) || (!empty($f[$prefix . '_zone']) && $f[$prefix . '_zone'] !== 'other');
        };
        if (!$has('tr_from') || !$has('tr_to')) {
            return [$f, null];
        }
    }
    return [$f, $assumed];
}

geo_main();
