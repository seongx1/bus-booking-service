<?php
/**
 * PayVerse 웹훅 (승인 성공 알림). 결제창에서 고객이 돌아오지 않아도(창을 닫는 등) 결제를 완료 처리합니다.
 * 서명 검증: SHA-512( ||secretKey||mid||orderId||requestAmount||approvalDay|| )
 * 응답은 {"receiveResult":"SUCCESS"} — 아니면 PayVerse 가 1분 뒤부터 10분 간격으로 최대 10회 다시 보냄.
 */

require_once __DIR__ . '/quote-pay.php'; // finalize_payment · find_payment (main 은 실행 안 됨)

function webhook_main(): void
{
    header('Content-Type: application/json; charset=utf-8');
    $config = load_config();
    $in = json_decode((string) file_get_contents('php://input'), true);
    $ok = function () {
        echo json_encode(['receiveResult' => 'SUCCESS']);
        exit;
    };
    if (!is_array($in) || payment_driver($config) !== 'payverse') {
        http_response_code(400);
        exit;
    }
    // 취소 알림 등 승인 외에는 기록할 것이 없음 (환불은 관리센터에서 처리해 이미 기록됨)
    if (($in['type'] ?? 'Sale') !== 'Sale' || ($in['resultStatus'] ?? 'SUCCESS') !== 'SUCCESS') {
        $ok();
    }
    $orderId = (string) ($in['orderId'] ?? '');
    $amount = payverse_amount($in['requestAmount'] ?? ($in['approvalAmount'] ?? 0));
    $expected = payverse_sign($config, [(string) ($in['mid'] ?? ''), $orderId, $amount, (string) ($in['approvalDay'] ?? '')]);
    if (($in['mid'] ?? '') !== $config['payment']['payverse_mid'] || !hash_equals($expected, strtolower((string) ($in['sign'] ?? '')))) {
        error_log('[payverse-webhook] bad sign for ' . $orderId);
        http_response_code(400);
        exit;
    }
    // 주문번호 = 접수번호-임의값 (예: KBC-261019-66CC-1a2b3c4d)
    if (!preg_match('/^(KBC-\d{6}-[A-Z0-9]{4})-[0-9a-f]{8}$/', $orderId, $m)) {
        $ok(); // 우리 주문이 아님 — 재전송만 막음
    }
    $ref = $m[1];
    $quote = find_quote($config, $ref);
    if (!$quote) {
        $ok();
    }
    $lock = lock_thread($config, $ref);
    $thread = load_thread($config, $ref);
    $idx = find_payment($thread, $orderId);
    if ($idx === null || payverse_amount($thread['payments'][$idx]['amount']) !== $amount) {
        error_log('[payverse-webhook] unknown order or amount mismatch ' . $orderId);
        $ok();
    }
    finalize_payment($config, $quote, $thread, $idx, ['tid' => (string) ($in['tid'] ?? ''), 'method' => 'PayVerse']);
    $ok();
}

webhook_main();
