<?php
/**
 * 업체 견적 회신 (operator-quote.html → 이 스크립트)
 *
 * GET  ?ref=KBC-...&t=토큰  → 업체 요청서 (고객 이름·연락처 제외)
 * POST {ref, t, fields}     → 정해진 양식의 업체 견적을 검증 → quote-data/ 백업 → Slack 알림
 *
 * 링크는 quote-submit.php 가 Slack 메시지에 넣어줍니다. 토큰이 맞지 않으면 열리지 않습니다.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';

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
    $token = clean_text($input['t'] ?? '', 40);
    if (!valid_ref_token($config, $ref, $token, 'operator')) {
        respond(403, ['success' => false, 'error' => 'Invalid link']);
    }
    $quote = find_quote($config, $ref);
    if (!$quote) {
        respond(404, ['success' => false, 'error' => 'Request not found']);
    }

    if (!$isPost) {
        respond(200, [
            'success' => true,
            'ref' => $ref,
            'type' => KO['type'][$quote['type']] ?? '',
            'type_key' => $quote['type'],
            'large' => !empty($quote['large']),
            'sheet' => operator_sheet($quote),
            'itinerary' => $quote['fields']['mt_itinerary'] ?? '',
        ]);
    }

    if (!rate_limit_ok($config, 'operator')) {
        respond(429, ['success' => false, 'error' => 'Too many requests']);
    }
    $f = clean_operator_fields(is_array($input['fields'] ?? null) ? $input['fields'] : []);
    $errors = validate_operator($f);
    if ($errors) {
        respond(422, ['success' => false, 'error' => 'Invalid fields', 'fields' => $errors]);
    }

    $record = [
        'ref' => $ref,
        'received_at' => (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i:s'),
        'fields' => $f,
    ];
    append_jsonl($config, 'operator-quotes', $record);
    if (!post_operator_slack($config, $quote, $record)) {
        // 회신은 저장됐고 관리센터에 보이므로 업체에게는 성공으로 (실패로 보이면 다시 보냄)
        error_log('[operator] slack failed for ' . $record['ref']);
    }
    respond(200, ['success' => true]);
}

function won(int $n): string
{
    return number_format($n) . '원';
}

function post_operator_slack(array $config, array $quote, array $record): bool
{
    $f = $record['fields'];
    $ref = $record['ref'];
    // 같은 업체(이름의 공백 무시)가 이미 회신했으면 수정본으로 표시
    $key = company_key($f['company']);
    $earlier = array_filter(find_operator_quotes($config, $ref), function ($row) use ($key, $record) {
        return company_key($row['fields']['company'] ?? '') === $key && $row['received_at'] !== $record['received_at'];
    });
    $revised = $earlier ? ' (수정 회신)' : '';
    $trip = (KO['type'][$quote['type']] ?? '') . (trip_date($quote) ? ' ' . ko_date(trip_date($quote)) : '') . (isset($quote['fields']['pax']) ? ' · ' . $quote['fields']['pax'] . '명' : '');
    $who = slack_escape($f['company'] . ' · ' . $f['contact_name'] . ' ' . $f['contact_phone'] . (isset($f['contact_email']) ? ' · ' . $f['contact_email'] : ''));

    if ($f['availability'] === 'unavailable') {
        $blocks = [
            ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => mb_substr('🚫 배차 불가 회신' . $revised . ' · ' . $ref . ' · ' . $f['company'], 0, 150)]],
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*요청*: ' . slack_escape($trip) . "\n*업체*: " . $who
                . (isset($f['reason']) ? "\n*사유*: " . slack_escape($f['reason']) : '')
                . (isset($f['notes']) ? "\n*메모·대안*: " . slack_escape($f['notes']) : '')]],
        ];
        return post_slack_blocks($config, '🚫 배차 불가 회신 ' . $ref . ' (' . $f['company'] . ')', $blocks);
    }

    $vehicle = ($f['vehicle_type'] === 'other' ? '기타 차종' : vehicle_name($f['vehicle_type'])) . ' × ' . $f['vehicle_count']
        . (isset($f['vehicle_year']) ? ' (' . $f['vehicle_year'] . '년식)' : '')
        . (isset($f['vehicle_mix']) ? "\n구성: " . slack_escape($f['vehicle_mix']) : '');
    $inclKeys = ['fuel', 'tolls', 'parking', 'driver_meals', 'driver_lodging', 'vat', 'insurance'];
    $incl = [];
    $excl = [];
    foreach ($inclKeys as $k) {
        if (!empty($f['incl_' . $k])) {
            $incl[] = KO['cost'][$k];
        } else {
            $excl[] = $k;
        }
    }

    // 고객에게 "포함"이라고 안내한 항목인데 업체 견적에 빠진 것
    $policy = load_policy();
    $promised = $policy['included'] ?? [];
    if (($quote['type'] ?? '') === 'multi') {
        $promised = array_merge($promised, $policy['multi_day_included'] ?? []);
    }
    $gap = array_values(array_diff(array_intersect($excl, $promised), ['insurance'])); // 보험은 법정 공제라 경고 제외

    $terms = [];
    if (isset($f['base_hours'])) {
        $terms[] = '기본 ' . $f['base_hours'] . '시간';
    }
    if (isset($f['overtime_rate'])) {
        $terms[] = '초과 시간당 ' . won($f['overtime_rate']);
    }
    if (isset($f['deposit_percent'])) {
        $terms[] = '예약금 ' . $f['deposit_percent'] . '%';
    }
    if (isset($f['valid_until'])) {
        $terms[] = '견적 유효 ' . $f['valid_until'] . '까지';
    }
    if (isset($f['free_wait_min'])) {
        $terms[] = '공항 무료 대기 ' . $f['free_wait_min'] . '분';
    }
    if (isset($f['night_surcharge'])) {
        $terms[] = '심야·새벽 할증 ' . slack_escape($f['night_surcharge']);
    }

    $blocks = [
        ['type' => 'header', 'text' => ['type' => 'plain_text', 'text' => mb_substr('💰 업체 견적' . $revised . ' · ' . $ref . ' · ' . $f['company'], 0, 150)]],
        ['type' => 'section', 'fields' => [
            ['type' => 'mrkdwn', 'text' => "*총액*\n" . won($f['total_price']) . (!empty($f['incl_vat']) ? ' (부가세 포함)' : ' (부가세 별도)')],
            ['type' => 'mrkdwn', 'text' => "*차량*\n" . $vehicle],
            ['type' => 'mrkdwn', 'text' => "*배차*\n" . ($f['availability'] === 'partial' ? '조건부 가능' : '가능')],
            ['type' => 'mrkdwn', 'text' => "*요청*\n" . slack_escape($trip)],
        ]],
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '*포함:* ' . ($incl ? implode(', ', $incl) : '없음') . "\n"
            . '*미포함:* ' . ($excl ? implode(', ', array_map(function ($k) {
                return KO['cost'][$k];
            }, $excl)) : '없음')
            . (isset($f['extra_costs']) ? "\n*추가 비용 메모:* " . slack_escape($f['extra_costs']) : '')]],
    ];
    if ($gap) {
        $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '⚠️ *고객에게 포함이라고 안내한 항목이 빠져 있습니다:* ' . implode(', ', array_map(function ($k) {
                return KO['cost'][$k];
            }, $gap)) . ' → 고객 견적에 이 비용을 더하거나 업체와 다시 조율하세요']];
    }
    $detail = [];
    if ($terms) {
        $detail[] = '*조건:* ' . implode(' · ', $terms);
    }
    if (isset($f['cancel_policy'])) {
        $detail[] = '*취소 규정:* ' . slack_escape($f['cancel_policy']);
    }
    if (isset($f['photos_url'])) {
        $detail[] = '*차량 사진:* <' . slack_escape($f['photos_url']) . '|링크>';
    }
    if (isset($f['notes'])) {
        $detail[] = ($f['availability'] === 'partial' ? '*조건:* ' : '*메모:* ') . slack_escape($f['notes']);
    }
    if ($detail) {
        $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => implode("\n", $detail)]];
    }
    $blocks[] = ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => '*👉 <' . admin_link($config, $ref) . '|고객 견적 보내기>* (마진이 붙은 가격이 자동으로 채워집니다)']];
    $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '업체 담당: ' . $who . ' · 회신 ' . $record['received_at'] . ' KST']]];

    return post_slack_blocks($config, '💰 업체 견적 ' . $ref . ' (' . $f['company'] . ', ' . won($f['total_price']) . ')', $blocks);
}

main();
