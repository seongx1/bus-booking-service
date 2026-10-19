<?php
/**
 * 결제창이 돌려보내는 주소 (결제사 공통)
 *
 * 토스페이먼츠 successUrl / failUrl
 *   GET ?ref=&t=&paymentKey=&orderId=&amount=   → 금액 확인 후 결제 승인 API 호출
 *   GET ?ref=&t=&fail=1&code=&message=&orderId= → 실패·취소 기록
 * PayVerse returnUrl (결제창에서 승인까지 끝난 뒤 돌아옴. 돌아온 값에는 서명이 없으므로 거래조회로 다시 확인)
 *   GET ?ref=&t=&resultStatus=&resultCode=&tid=&orderId=
 *
 * 승인되면: 결제 기록, 견적 발송 상태였다면 수락 처리, 고객에게 결제 완료 메일, Slack 알림.
 * 예약 확정은 담당자가 업체 확정 후 관리센터에서 [수락]으로 (돈을 받고 차가 없는 일을 막기 위해).
 * payverse-webhook.php 도 이 파일의 finalize_payment() 를 씀.
 */

require_once __DIR__ . '/quote-lib.php';
require_once __DIR__ . '/quote-i18n.php';

const KO_PAY_KIND = ['deposit' => '예약금', 'full' => '전액', 'balance' => '잔금'];

function main(): void
{
    $config = load_config();
    $ref = clean_text($_GET['ref'] ?? '', 20);
    if (!valid_ref_token($config, $ref, clean_text($_GET['t'] ?? '', 40), 'customer')) {
        http_response_code(403);
        exit('Invalid link');
    }
    $view = customer_link($config, $ref);
    $quote = find_quote($config, $ref);
    if (!$quote || !payment_enabled($config)) {
        back($view, 'pay_error=unavailable');
    }
    $orderId = clean_text($_GET['orderId'] ?? '', 80);
    $lock = lock_thread($config, $ref);
    $thread = load_thread($config, $ref);
    $idx = find_payment($thread, $orderId);

    if (isset($_GET['resultStatus'])) {
        payverse_return($config, $quote, $thread, $idx, $view);
    }

    if (!empty($_GET['fail'])) {
        $code = preg_replace('/[^A-Z_]/', '', (string) ($_GET['code'] ?? 'UNKNOWN'));
        fail_payment($config, $thread, $idx, $code . ' ' . clean_text($_GET['message'] ?? '', 200));
        back($view, 'pay_error=' . rawurlencode($code));
    }

    if ($idx === null) {
        back($view, 'pay_error=unknown_order');
    }
    $p = $thread['payments'][$idx];
    if ($p['status'] === 'paid') {
        back($view, 'paid=1'); // 새로고침 등으로 다시 들어온 경우
    }
    if ($p['status'] !== 'pending') {
        back($view, 'pay_error=unknown_order');
    }
    // 결제창에서 돌아온 금액이 우리가 정한 금액과 다르면 승인하지 않음 (위변조 방지)
    if ((int) ($_GET['amount'] ?? 0) !== (int) $p['amount']) {
        fail_payment($config, $thread, $idx, 'AMOUNT_MISMATCH');
        back($view, 'pay_error=AMOUNT_MISMATCH');
    }
    $paymentKey = clean_text($_GET['paymentKey'] ?? '', 200);
    list($code, $res) = toss_api($config, '/v1/payments/confirm', ['paymentKey' => $paymentKey, 'orderId' => $orderId, 'amount' => (int) $p['amount']]);
    if ($code !== 200 || ($res['status'] ?? '') !== 'DONE') {
        fail_payment($config, $thread, $idx, ($res['code'] ?? 'HTTP_' . $code) . ' ' . ($res['message'] ?? ''));
        back($view, 'pay_error=' . rawurlencode((string) ($res['code'] ?? 'CONFIRM_FAILED')));
    }
    finalize_payment($config, $quote, $thread, $idx, [
        'payment_key' => $paymentKey,
        'method' => (string) ($res['method'] ?? ''),
        'receipt_url' => (string) ($res['receipt']['url'] ?? ''),
        'card' => isset($res['card']['number']) ? (string) $res['card']['number'] : '',
    ]);
    back($view, 'paid=1');
}

/** PayVerse 결제창에서 돌아옴: 결과값은 참고만 하고 거래조회 API 로 금액·상태를 확인 */
function payverse_return(array $config, array $quote, array $thread, ?int $idx, string $view): void
{
    $status = preg_replace('/[^A-Z]/', '', (string) $_GET['resultStatus']);
    $resultCode = preg_replace('/[^0-9A-Za-z]/', '', (string) ($_GET['resultCode'] ?? ''));
    if ($idx === null) {
        back($view, 'pay_error=unknown_order');
    }
    $p = $thread['payments'][$idx];
    if ($p['status'] === 'paid') {
        back($view, 'paid=1');
    }
    if (in_array($status, ['DECLINE', 'FAILED'], true) || !isset($_GET['tid'])) {
        fail_payment($config, $thread, $idx, trim($status . ' ' . $resultCode . ' ' . clean_text($_GET['resultMessage'] ?? '', 200)));
        back($view, 'pay_error=' . rawurlencode($status !== '' ? $status : 'FAILED'));
    }
    $tid = preg_replace('/[^0-9A-Za-z]/', '', (string) $_GET['tid']);
    $check = payverse_verify($config, $tid, $p);
    if ($check === 'paid') {
        finalize_payment($config, $quote, $thread, $idx, ['tid' => $tid, 'method' => 'PayVerse']);
        back($view, 'paid=1');
    }
    if ($check === 'processing') {
        // 결제사 처리 중: 웹훅이 오면 자동으로 완료 처리됨
        $thread['payments'][$idx]['status'] = 'processing';
        $thread['payments'][$idx]['tid'] = $tid;
        save_thread($config, $thread);
        back($view, 'pay_pending=1');
    }
    fail_payment($config, $thread, $idx, 'VERIFY_FAILED ' . $check);
    back($view, 'pay_error=VERIFY_FAILED');
}

/** PayVerse 거래조회로 승인 확인. 결과: paid | processing | 실패 사유 */
function payverse_verify(array $config, string $tid, array $p): string
{
    list($code, $res) = payverse_api($config, 'GET', '/payment/search/transaction/' . rawurlencode($tid));
    if ($code !== 200 || ($res['resultStatus'] ?? '') !== 'SUCCESS') {
        return 'lookup_' . $code;
    }
    if (($res['orderId'] ?? '') !== $p['order_id'] || payverse_amount($res['requestAmount'] ?? -1) !== payverse_amount($p['amount'])) {
        return 'mismatch';
    }
    if (($res['transactionType'] ?? '') !== '0040') {
        return 'type_' . ($res['transactionType'] ?? '');
    }
    $st = $res['transactionStatus'] ?? '';
    if ($st === 'SUCCESS') {
        return 'paid';
    }
    return in_array($st, ['PROCESSING', 'PENDING'], true) ? 'processing' : 'status_' . $st;
}

function find_payment(array $thread, string $orderId): ?int
{
    foreach ($thread['payments'] ?? [] as $i => $p) {
        if ($p['order_id'] === $orderId) {
            return $i;
        }
    }
    return null;
}

function fail_payment(array $config, array $thread, ?int $idx, string $error): void
{
    if ($idx !== null && in_array($thread['payments'][$idx]['status'], ['pending', 'processing'], true)) {
        $thread['payments'][$idx]['status'] = 'failed';
        $thread['payments'][$idx]['error'] = $error;
        save_thread($config, $thread);
    }
}

/** 결제 완료 처리 (결제사 공통): 기록 · 수락 · 고객 메일 · Slack. 이미 완료면 아무것도 안 함 */
function finalize_payment(array $config, array $quote, array $thread, int $idx, array $info): void
{
    if ($thread['payments'][$idx]['status'] === 'paid') {
        return;
    }
    $ref = $quote['ref'];
    $now = (new DateTime('now', new DateTimeZone('Asia/Seoul')))->format('Y-m-d H:i');
    $p = array_merge($thread['payments'][$idx], $info, ['status' => 'paid', 'approved_at' => $now]);
    $thread['payments'][$idx] = $p;
    $offer = end($thread['offers']);
    $accepted = false;
    if ($thread['status'] === 'quoted') {
        $thread['status'] = 'accepted';
        $thread['accepted_offer'] = $offer['id'];
        $thread['messages'][] = ['from' => 'system', 'type' => 'accepted', 'text' => '', 'at' => $now];
        $accepted = true;
    }
    $thread['messages'][] = ['from' => 'system', 'type' => 'paid', 'text' => krw((int) $p['amount']), 'at' => $now];
    save_thread($config, $thread);

    $status = payment_status($thread);
    $m = MAIL[$quote['lang']];
    $view = customer_link($config, $ref);
    $mail = send_mail($config, $quote['fields']['email'], fill($m['paid_subject'], ['ref' => $ref]),
        paid_mail_body($quote, $offer, $m, $view, $p, $status));
    $instant = ($offer['source'] ?? '') === 'instant';
    post_slack_blocks($config, '💳 결제 완료 ' . $ref, [
        ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' =>
            '💳 *결제 완료* (' . KO_PAY_KIND[$p['kind']] . ')' . ($instant ? ' · ⚡ 표준가 예약' : ($accepted ? ' · 견적 수락 포함' : '')) . ' · ' . $ref . ' · ' . slack_escape($quote['fields']['name']) . "\n"
            . krw((int) $p['amount']) . ' / 견적 ' . krw((int) $offer['price']) . ($status['due'] > 0 ? ' · 남은 금액 ' . krw($status['due']) : ' · 전액 결제') . "\n"
            . slack_escape($offer['vehicle']) . (!empty($offer['operator']) ? ' · 업체 ' . slack_escape($offer['operator']) : '') . "\n"
            . ($instant ? '→ 업체 배차 확인 후 관리센터에서 [수락] 또는 [거절(전액 환불)]을 눌러주세요.' : '→ 업체에 배차 확정 후 관리센터에서 [예약 확정]을 눌러주세요.')
            . "\n고객 메일: " . ['sent' => '발송됨', 'failed' => '⚠️ 발송 실패', 'off' => '⚠️ 미설정'][$mail]]],
        ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '<' . admin_link($config, $ref) . '|관리센터에서 보기>']]],
    ]);
}

/** 고객 견적 페이지로 돌려보냄. #pay 는 결제 영역으로 스크롤 */
function back(string $view, string $query): void
{
    header('Location: ' . $view . '&' . $query . '#pay', true, 303);
    exit;
}

// payverse-webhook.php 가 함수만 가져다 쓸 때는 실행하지 않음
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    main();
}
