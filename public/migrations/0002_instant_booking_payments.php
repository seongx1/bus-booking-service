<?php
/**
 * 0002 표준가 즉시 예약 · 결제 기록 · 메일 기록 (설계: docs/DB_설계.md 11장)
 * 0001 위에 더하기만 함 (기존 데이터 영향 없음). db.php 의 db_migrate() 가 한 번 적용합니다. 웹으로 열면 404.
 * MariaDB 10.4+ / MySQL 8.0.16+ · InnoDB · utf8mb4
 */
if (!defined('KBC_MIGRATION')) {
    http_response_code(404);
    exit;
}

return <<<'SQL'
-- ======================================================================
-- 1. 고객 견적: 표준가 근거 (어느 요금표로, 어떻게 계산했는지)
-- ======================================================================

ALTER TABLE offers
    ADD COLUMN pricing_version_id BIGINT UNSIGNED NULL AFTER source,  -- source=instant 일 때 쓴 요금표 (NULL = 기본 파일 quote-pricing.json)
    ADD COLUMN breakdown          JSON         NULL AFTER pricing_version_id,  -- 편도·하루별 {date,km,km_source,parts[{key,percent}],price} + vat_percent
    ADD COLUMN usd_krw_rate       DECIMAL(10,4) NULL AFTER breakdown,  -- 견적 화면·메일에 참고로 보여준 환율 (1달러 = ?원). 결제는 원화
    ADD CONSTRAINT fk_offers_pricing_version FOREIGN KEY (pricing_version_id) REFERENCES pricing_versions (id);

-- ======================================================================
-- 2. 결제: 결제사와 주고받은 기록 · 환불 대조
-- ======================================================================

-- 결제사 이벤트 원본 (PayVerse 결제창 복귀·거래조회·웹훅, 토스 승인 등). 웹훅 재전송·분쟁 확인용
CREATE TABLE payment_events (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id      BIGINT UNSIGNED NULL,             -- 주문번호로 찾은 결제 (못 찾으면 NULL 로 남김)
    order_id        VARCHAR(100) NOT NULL,
    provider        VARCHAR(10)  NOT NULL CHECK (provider IN ('payverse','toss')),
    event           VARCHAR(10)  NOT NULL CHECK (event IN ('start','return','lookup','confirm','webhook','cancel')),
    result          VARCHAR(20)  NULL,                -- 결제사 결과값 (SUCCESS · DECLINE · DONE · 오류 코드 …)
    sign_ok         TINYINT(1)   NULL,                -- 서명 검증 결과 (웹훅). 서명이 없는 이벤트는 NULL
    payload         JSON         NULL,                -- 받은·보낸 값 (카드번호 등 민감정보는 결제사가 마스킹한 값만)
    ip              VARCHAR(45)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_payment_events_payment (payment_id, created_at),
    KEY idx_payment_events_order (order_id),
    CONSTRAINT fk_payment_events_payment FOREIGN KEY (payment_id) REFERENCES payments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 환불: 결제사 쪽 취소 거래번호와 중복 환불 방지 키
ALTER TABLE refunds
    ADD COLUMN provider_ref    VARCHAR(100) NULL AFTER reason,       -- PayVerse cancelTid · 토스 transactionKey
    ADD COLUMN idempotency_key VARCHAR(120) NULL AFTER provider_ref, -- {order_id}-r{n}. 같은 환불이 두 번 나가지 않게
    ADD UNIQUE KEY uq_refunds_idempotency (idempotency_key);

-- ======================================================================
-- 3. 메일 발송 기록 (메일만으로 끝나는 흐름이라 "메일 못 받았다"를 확인할 근거)
-- ======================================================================

CREATE TABLE mail_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NULL,
    to_email        VARCHAR(200) NOT NULL,
    kind            VARCHAR(20)  NOT NULL CHECK (kind IN ('confirmation','instant','offer','message','accepted','booked','paid','refund','rejected','operator_request','operator_confirm','account')),
    lang            CHAR(2)      NULL,
    subject         VARCHAR(300) NOT NULL,
    status          VARCHAR(10)  NOT NULL CHECK (status IN ('sent','failed','off')),
    provider_id     VARCHAR(100) NULL,                -- 메일 발송 서비스(Resend 등)가 준 메시지 ID
    error           VARCHAR(500) NULL,
    account_id      BIGINT UNSIGNED NULL,             -- 보내게 한 관리자 (자동 발송은 NULL)
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mail_log_quote (quote_id, created_at),
    KEY idx_mail_log_to (to_email, created_at),
    KEY idx_mail_log_failed (status, created_at),
    CONSTRAINT fk_mail_log_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_mail_log_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
-- 4. 권한: 표준가 예약 수락·거절
-- ======================================================================

INSERT INTO permissions (perm_key, grp, label, sort) VALUES
    ('booking.decide', '견적', '표준가 예약 수락·거절 (거절하면 결제 전액 자동 환불)', 65);

INSERT INTO admin_role_permissions (role_id, permission_key)
SELECT r.id, 'booking.decide' FROM admin_roles r WHERE r.name IN ('최고관리자', '운영 담당');
SQL;
