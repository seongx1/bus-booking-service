<?php
/**
 * 0001 초기 스키마: 계정·권한·업체·고객·견적·결제·기록 (설계: docs/DB_설계.md)
 * db.php 의 db_migrate() 가 순서대로 한 번씩 적용합니다. 웹으로 열면 404.
 * MariaDB 10.4+ / MySQL 8.0.16+ (Cloudways 앱 DB) · InnoDB · utf8mb4
 * 시각은 KST DATETIME · 금액은 원(KRW) 정수 · 이메일은 소문자로 저장 (앱에서 정리)
 * 값 목록은 ENUM 대신 VARCHAR + CHECK (값 추가가 제약 한 줄 변경으로 끝남) · 목록 값은 JSON 배열
 */
if (!defined('KBC_MIGRATION')) {
    http_response_code(404);
    exit;
}

return <<<'SQL'
-- ======================================================================
-- 1. 업체 · 계정 · 권한 · 고객
-- ======================================================================

-- 업체 (버스 회사). 계정이 없어도 메일로 견적 요청은 받을 수 있음. 업체당 계정 여러 개
CREATE TABLE companies (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    name_key        VARCHAR(100) NOT NULL,            -- company_key(): 공백·(주)·주식회사 제거, 소문자 → 같은 업체 판별
    biz_no          VARCHAR(20)  NULL,                -- 사업자등록번호
    email           VARCHAR(200) NULL,                -- 견적 요청을 받는 대표 메일
    phone           VARCHAR(30)  NULL,
    kakao           VARCHAR(100) NULL,
    region          VARCHAR(100) NULL,                -- 주 운행 지역
    vehicle_types   JSON         NULL,                -- 보유 차종 키 ["mini25","bus45"]
    status          VARCHAR(10)  NOT NULL DEFAULT 'active' CHECK (status IN ('active','paused','blocked')),
    memo            TEXT         NULL,                -- 내부 메모 (업체에 안 보임)
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_companies_name_key (name_key),
    KEY idx_companies_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 로그인 계정 (관리자 · 업체 직원 · 고객)
CREATE TABLE accounts (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind            VARCHAR(10)  NOT NULL CHECK (kind IN ('admin','operator','customer')),
    login_id        VARCHAR(30)  NULL,                -- 관리자 아이디 (영문 소문자·숫자·. _ - 3~30자)
    email           VARCHAR(200) NOT NULL,
    password_hash   VARCHAR(255) NULL,                -- NULL = 초대만 하고 비밀번호 설정 전
    name            VARCHAR(100) NOT NULL,
    phone           VARCHAR(30)  NULL,
    company_id      BIGINT UNSIGNED NULL,
    company_role    VARCHAR(10)  NULL CHECK (company_role IN ('manager','member')),  -- 업체 안 권한
    status          VARCHAR(10)  NOT NULL DEFAULT 'invited' CHECK (status IN ('invited','active','disabled')),
    email_verified_at DATETIME   NULL,
    last_login_at   DATETIME     NULL,
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_accounts_login_id (login_id),
    UNIQUE KEY uq_accounts_kind_email (kind, email),  -- 같은 메일로 업체·고객 계정은 따로 가질 수 있음
    KEY idx_accounts_company (company_id),
    CONSTRAINT chk_accounts_admin_login CHECK (kind <> 'admin' OR login_id IS NOT NULL),
    CONSTRAINT chk_accounts_operator CHECK ((kind = 'operator') = (company_id IS NOT NULL AND company_role IS NOT NULL)),
    CONSTRAINT fk_accounts_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_accounts_created_by FOREIGN KEY (created_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 관리자 권한: 권한 목록(코드와 같은 키) → 역할(권한 묶음, 관리센터에서 만들고 고침) → 관리자에게 역할 여러 개
CREATE TABLE permissions (
    perm_key        VARCHAR(40)  NOT NULL PRIMARY KEY,
    grp             VARCHAR(20)  NOT NULL,            -- 화면에서 묶어 보여줄 분류
    label           VARCHAR(100) NOT NULL,
    sort            SMALLINT     NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_roles (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(40)  NOT NULL,
    description     VARCHAR(200) NULL,
    is_system       TINYINT(1)   NOT NULL DEFAULT 0,  -- 최고관리자 역할: 삭제·권한 수정 불가, 항상 모든 권한
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admin_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_role_permissions (
    role_id         BIGINT UNSIGNED NOT NULL,
    permission_key  VARCHAR(40)  NOT NULL,
    PRIMARY KEY (role_id, permission_key),
    CONSTRAINT fk_arp_role FOREIGN KEY (role_id) REFERENCES admin_roles (id) ON DELETE CASCADE,
    CONSTRAINT fk_arp_permission FOREIGN KEY (permission_key) REFERENCES permissions (perm_key) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE account_roles (
    account_id      BIGINT UNSIGNED NOT NULL,
    role_id         BIGINT UNSIGNED NOT NULL,
    granted_by      BIGINT UNSIGNED NULL,
    granted_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (account_id, role_id),
    KEY idx_account_roles_role (role_id),
    CONSTRAINT fk_account_roles_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
    CONSTRAINT fk_account_roles_role FOREIGN KEY (role_id) REFERENCES admin_roles (id),
    CONSTRAINT fk_account_roles_granted_by FOREIGN KEY (granted_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 고객 (연락처 단위). 견적 요청이 들어오면 이메일로 찾거나 만들고, 계정은 나중에 원할 때 연결
CREATE TABLE customers (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email           VARCHAR(200) NOT NULL,
    name            VARCHAR(100) NOT NULL,
    org_name        VARCHAR(150) NULL,
    phone_cc        VARCHAR(6)   NULL,
    phone           VARCHAR(30)  NULL,
    lang            CHAR(2)      NOT NULL DEFAULT 'en' CHECK (lang IN ('en','ko','ja','zh')),
    account_id      BIGINT UNSIGNED NULL,             -- 연결된 고객 계정 (한 계정에 여러 이메일 가능)
    linked_at       DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customers_email (email),
    KEY idx_customers_account (account_id),
    CONSTRAINT fk_customers_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 메일로 보내는 1회용 토큰: 초대(비밀번호 설정) · 비밀번호 재설정 · 이메일 인증 · 기존 견적 연결
CREATE TABLE auth_tokens (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    purpose         VARCHAR(20)  NOT NULL CHECK (purpose IN ('invite','password_reset','email_verify','claim')),
    account_id      BIGINT UNSIGNED NULL,
    email           VARCHAR(200) NOT NULL,            -- claim: 연결하려는 견적의 고객 메일
    token_hash      CHAR(64)     NOT NULL,            -- sha256(토큰). 원문은 메일에만
    expires_at      DATETIME     NOT NULL,
    used_at         DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_auth_tokens_hash (token_hash),
    KEY idx_auth_tokens_account (account_id),
    CONSTRAINT fk_auth_tokens_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
-- 2. 견적 요청과 진행 (기존 quotes-*.jsonl + threads/{ref}.json)
-- ======================================================================

CREATE TABLE quote_requests (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ref             CHAR(16)     NOT NULL,            -- KBC-yymmdd-XXXX (링크 토큰도 이 값 기준)
    customer_id     BIGINT UNSIGNED NOT NULL,
    received_at     DATETIME     NOT NULL,
    lang            CHAR(2)      NOT NULL CHECK (lang IN ('en','ko','ja','zh')),
    type            VARCHAR(10)  NOT NULL CHECK (type IN ('airport','transfer','day','multi','other')),
    status          VARCHAR(10)  NOT NULL DEFAULT 'requested' CHECK (status IN ('requested','quoted','accepted','booked','closed')),
    closed_from     VARCHAR(10)  NULL CHECK (closed_from IN ('requested','quoted','accepted','booked')),  -- 다시 열 때 돌아갈 단계
    closed_reason   VARCHAR(500) NULL,                -- customer_declined · staff_closed · 운행 완료 · 자유 텍스트
    -- 목록·필터용 (fields 에서 계산해 저장)
    trip_date       DATE         NULL,
    trip_end_date   DATE         NULL,
    pax             SMALLINT UNSIGNED NULL,
    pax_estimated   TINYINT(1)   NOT NULL DEFAULT 0,  -- 자유 입력 원문에서 추정한 인원
    is_large        TINYINT(1)   NOT NULL DEFAULT 0,  -- 차량 3대 이상
    -- 접수 당시 연락처 (고객 정보가 나중에 바뀌어도 이 건은 그대로)
    contact_name    VARCHAR(100) NOT NULL,
    contact_email   VARCHAR(200) NOT NULL,
    contact_phone_cc VARCHAR(6)  NULL,
    contact_phone   VARCHAR(30)  NULL,
    org_name        VARCHAR(150) NULL,
    -- 유형별 입력 전체 (FIELD_SPEC 기준, ap_* / tr_* / dy_* / mt_* …)
    fields          JSON         NOT NULL,
    missing         JSON         NOT NULL,            -- ["flight","luggage"]
    vehicle         JSON         NULL,                -- 추천 차량 {key,seats,count,pax,bags,assumed,chosen?,alt?}
    instant         JSON         NULL,                -- 표준가 계산 {total,count,vehicle,hours,legs[]}
    instant_reason  VARCHAR(20)  NULL,                -- 표준가를 못 낸 이유
    email_status    VARCHAR(10)  NULL CHECK (email_status IN ('sent','failed','off')),  -- 고객 확인 메일
    source          VARCHAR(20)  NOT NULL DEFAULT 'web' CHECK (source IN ('web','web_basic','manual','slack_import')),
    accepted_offer_id BIGINT UNSIGNED NULL,           -- FK 는 offers 생성 뒤
    payment_note    TEXT         NULL,                -- 예약 확정 때 쓴 결제 안내
    assigned_to     BIGINT UNSIGNED NULL,             -- 담당 관리자
    created_by      BIGINT UNSIGNED NULL,             -- manual 접수한 관리자
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_quote_requests_ref (ref),
    KEY idx_quote_requests_customer (customer_id),
    KEY idx_quote_requests_status (status, received_at),
    KEY idx_quote_requests_trip (trip_date),
    KEY idx_quote_requests_assigned (assigned_to, status),
    KEY idx_quote_requests_contact_email (contact_email),
    CONSTRAINT fk_quote_requests_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
    CONSTRAINT fk_quote_requests_assigned FOREIGN KEY (assigned_to) REFERENCES accounts (id),
    CONSTRAINT fk_quote_requests_created_by FOREIGN KEY (created_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 업체에 보낸 메일 (견적 요청 · 배차 확정). 기존 operator_requests[] + operator_confirms[]
CREATE TABLE operator_mails (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    kind            VARCHAR(10)  NOT NULL CHECK (kind IN ('request','confirm')),
    company_id      BIGINT UNSIGNED NULL,             -- 등록된 업체면 연결
    email           VARCHAR(200) NOT NULL,
    status          VARCHAR(10)  NOT NULL CHECK (status IN ('sent','failed','off')),
    sent_by         BIGINT UNSIGNED NULL,
    sent_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_operator_mails_quote (quote_id),
    KEY idx_operator_mails_email (email),
    KEY idx_operator_mails_company (company_id),
    CONSTRAINT fk_operator_mails_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_operator_mails_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_operator_mails_sent_by FOREIGN KEY (sent_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 업체 회신 (기존 operator-quotes-*.jsonl). 수정 회신은 새 줄, 같은 업체의 최신 줄이 유효
CREATE TABLE operator_quotes (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    company_id      BIGINT UNSIGNED NOT NULL,
    account_id      BIGINT UNSIGNED NULL,             -- 업체 계정으로 로그인해서 낸 경우 (어느 직원인지)
    source          VARCHAR(10)  NOT NULL CHECK (source IN ('form','partner','manual')),  -- manual = 관리자가 전화·카톡 내용을 대신 입력
    entered_by      BIGINT UNSIGNED NULL,             -- manual 입력한 관리자
    availability    VARCHAR(12)  NOT NULL CHECK (availability IN ('available','partial','unavailable')),
    vehicle_type    VARCHAR(10)  NULL,                -- VEHICLE_TYPES 키 또는 other
    vehicle_count   TINYINT UNSIGNED NULL CHECK (vehicle_count BETWEEN 1 AND 50),
    total_price     INT UNSIGNED NULL,
    incl_vat        TINYINT(1)   NOT NULL DEFAULT 0,
    valid_until     DATE         NULL,
    contact_name    VARCHAR(50)  NOT NULL,
    contact_phone   VARCHAR(30)  NOT NULL,
    contact_email   VARCHAR(200) NULL,
    fields          JSON         NOT NULL,            -- OPERATOR_SPEC 전체 (incl_*, base_hours, overtime_rate, cancel_policy …)
    received_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_operator_quotes_quote (quote_id, company_id, received_at),
    KEY idx_operator_quotes_company (company_id),
    CONSTRAINT fk_operator_quotes_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_operator_quotes_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_operator_quotes_account FOREIGN KEY (account_id) REFERENCES accounts (id),
    CONSTRAINT fk_operator_quotes_entered_by FOREIGN KEY (entered_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 고객에게 보낸 견적 (기존 offers[]). 기준 견적 = 가장 큰 seq
CREATE TABLE offers (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    seq             SMALLINT UNSIGNED NOT NULL,       -- 건 안에서 1, 2, 3 … (기존 offer id, 링크·결제가 사용)
    price           INT UNSIGNED NOT NULL,            -- 고객가, 부가세 포함
    vehicle_text    VARCHAR(200) NOT NULL,            -- 고객 언어 문구
    valid_until     DATE         NULL,
    note            TEXT         NULL,
    included        JSON         NOT NULL,            -- 비용 키 ["vehicle","driver","fuel",…]
    extra           JSON         NOT NULL,
    overtime_rate   INT UNSIGNED NULL,
    operator_quote_id BIGINT UNSIGNED NULL,           -- 근거가 된 업체 회신
    company_id      BIGINT UNSIGNED NULL,
    operator_price  INT UNSIGNED NULL,                -- 업체 원가 (권한 있는 관리자만 봄)
    operator_vat_included TINYINT(1) NULL,
    margin_percent  DECIMAL(5,2) NULL,
    source          VARCHAR(10)  NOT NULL DEFAULT 'staff' CHECK (source IN ('staff','instant')),
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_offers_quote_seq (quote_id, seq),
    CONSTRAINT fk_offers_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_offers_operator_quote FOREIGN KEY (operator_quote_id) REFERENCES operator_quotes (id),
    CONSTRAINT fk_offers_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_offers_created_by FOREIGN KEY (created_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE quote_requests
    ADD CONSTRAINT fk_quote_requests_offer FOREIGN KEY (accepted_offer_id) REFERENCES offers (id);

-- 고객과의 대화 + 단계 변경 기록 (기존 messages[])
CREATE TABLE messages (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    sender          VARCHAR(10)  NOT NULL CHECK (sender IN ('customer','staff','system')),
    type            VARCHAR(20)  NULL CHECK (type IN ('declined','reopened','booked','closed','accepted','rejected','refunded','paid')),  -- system 메시지 종류
    text            TEXT         NOT NULL,
    via             VARCHAR(10)  NOT NULL DEFAULT 'web' CHECK (via IN ('web','email')),  -- email = 담당자가 메일 내용을 대신 기록
    account_id      BIGINT UNSIGNED NULL,             -- 보낸·기록한·처리한 사람 (고객 계정 포함)
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_messages_quote (quote_id, created_at),
    CONSTRAINT fk_messages_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_messages_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 내부 메모 (기존 notes[]). 고객·업체에 안 보임
CREATE TABLE staff_notes (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    text            TEXT         NOT NULL,
    account_id      BIGINT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_staff_notes_quote (quote_id),
    CONSTRAINT fk_staff_notes_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_staff_notes_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 배차 정보 (기존 dispatch, 덮어쓰던 것을 이력으로). 최신 줄이 유효
CREATE TABLE dispatches (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    company_id      BIGINT UNSIGNED NULL,
    vehicles        VARCHAR(300) NOT NULL,            -- 차량번호들
    driver_name     VARCHAR(100) NOT NULL,
    driver_phone    VARCHAR(30)  NOT NULL,
    notes           TEXT         NULL,
    via             VARCHAR(10)  NOT NULL CHECK (via IN ('staff','partner')),
    account_id      BIGINT UNSIGNED NULL,             -- 입력한 관리자 또는 업체 직원
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_dispatches_quote (quote_id, created_at),
    CONSTRAINT fk_dispatches_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_dispatches_company FOREIGN KEY (company_id) REFERENCES companies (id),
    CONSTRAINT fk_dispatches_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
-- 3. 결제
-- ======================================================================

CREATE TABLE payments (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        BIGINT UNSIGNED NOT NULL,
    offer_id        BIGINT UNSIGNED NOT NULL,
    order_id        VARCHAR(40)  NOT NULL,            -- {ref}-{8hex}, 결제사에 넘기는 주문번호
    provider        VARCHAR(10)  NOT NULL CHECK (provider IN ('payverse','toss')),
    kind            VARCHAR(10)  NOT NULL CHECK (kind IN ('deposit','full','balance')),
    status          VARCHAR(20)  NOT NULL CHECK (status IN ('pending','processing','paid','failed','partial_refunded','refunded')),
    amount          INT UNSIGNED NOT NULL,
    currency        CHAR(3)      NOT NULL DEFAULT 'KRW',
    refunded_amount INT UNSIGNED NOT NULL DEFAULT 0,
    tid             VARCHAR(100) NULL,
    payment_key     VARCHAR(200) NULL,
    method          VARCHAR(50)  NULL,
    receipt_url     VARCHAR(500) NULL,
    card            JSON         NULL,
    error           VARCHAR(500) NULL,
    approved_at     DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_payments_order (order_id),
    KEY idx_payments_quote (quote_id),
    KEY idx_payments_status (status, created_at),
    CONSTRAINT fk_payments_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id),
    CONSTRAINT fk_payments_offer FOREIGN KEY (offer_id) REFERENCES offers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE refunds (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id      BIGINT UNSIGNED NOT NULL,
    amount          INT UNSIGNED NOT NULL,
    reason          VARCHAR(500) NULL,
    account_id      BIGINT UNSIGNED NULL,             -- 환불 처리한 관리자
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_refunds_payment (payment_id),
    CONSTRAINT fk_refunds_payment FOREIGN KEY (payment_id) REFERENCES payments (id),
    CONSTRAINT fk_refunds_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
-- 4. 설정 · 기록 · 보조
-- ======================================================================

-- 가격표 (기존 pricing.json + pricing-history/). 현재 값 = 가장 최근 줄
CREATE TABLE pricing_versions (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    data            JSON         NOT NULL,            -- clean_pricing() 결과 그대로
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_pricing_versions_created_by FOREIGN KEY (created_by) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 작업 기록: 로그인, 계정·역할·업체 변경, 가격표 저장, 단계 변경, 환불 등 "누가 언제 무엇을"
CREATE TABLE audit_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    account_id      BIGINT UNSIGNED NULL,
    action          VARCHAR(50)  NOT NULL,            -- login · login_failed · account.create · role.update · quote.close · payment.refund …
    quote_id        BIGINT UNSIGNED NULL,
    target          VARCHAR(100) NULL,                -- 대상 (account:12, company:3, role:2, quote:KBC-… )
    detail          JSON         NULL,                -- 바뀐 값 전/후 등
    ip              VARCHAR(45)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_log_account (account_id, created_at),
    KEY idx_audit_log_quote (quote_id),
    KEY idx_audit_log_created (created_at),
    CONSTRAINT fk_audit_log_account FOREIGN KEY (account_id) REFERENCES accounts (id),
    CONSTRAINT fk_audit_log_quote FOREIGN KEY (quote_id) REFERENCES quote_requests (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 요청 횟수 제한 (기존 ratelimit/ 파일). 오래된 줄은 접속 때 같이 지움
CREATE TABLE rate_limits (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bucket          VARCHAR(30)  NOT NULL,            -- quote · operator · thread · login · partner · geo · price …
    ip_hash         CHAR(40)     NOT NULL,            -- sha1(IP)
    hit_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rate_limits_lookup (bucket, ip_hash, hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ======================================================================
-- 5. 기본 데이터: 관리자 권한 목록과 기본 역할
-- ======================================================================

INSERT INTO permissions (perm_key, grp, label, sort) VALUES
    ('quote.view_all',      '견적', '모든 견적 보기 (없으면 내게 배정된 건만)', 10),
    ('quote.handle',        '견적', '견적 처리: 메시지·메모·업체 요청·대리 입력', 20),
    ('quote.status',        '견적', '단계 변경: 예약 확정·종료·다시 열기', 30),
    ('quote.assign',        '견적', '담당자 배정', 40),
    ('quote.contact',       '견적', '고객 연락처(이메일·전화) 보기', 50),
    ('offer.send',          '견적', '고객 견적 발송 (가격 결정)', 60),
    ('offer.cost',          '견적', '업체 원가·마진 보기', 70),
    ('payment.view',        '결제', '결제 내역 보기', 110),
    ('payment.refund',      '결제', '환불', 120),
    ('company.view',        '업체', '업체 목록·연락처 보기', 210),
    ('company.manage',      '업체', '업체 등록·수정, 업체 계정 발급·중지', 220),
    ('pricing.edit',        '설정', '표준 가격표 수정', 310),
    ('stats.view',          '설정', '지표·매출 보기', 320),
    ('admin.manage',        '관리자', '관리자 계정·역할 관리', 410),
    ('audit.view',          '관리자', '작업 기록 보기', 420);

INSERT INTO admin_roles (name, description, is_system) VALUES
    ('최고관리자', '모든 권한. 삭제·수정 불가', 1),
    ('운영 담당', '견적 처리와 고객 응대 전반', 0),
    ('상담 보조', '배정된 견적만 처리, 가격 결정·원가 보기 없음', 0);

INSERT INTO admin_role_permissions (role_id, permission_key)
SELECT r.id, p.perm_key FROM admin_roles r CROSS JOIN permissions p WHERE r.name = '최고관리자';

INSERT INTO admin_role_permissions (role_id, permission_key)
SELECT r.id, p.perm_key FROM admin_roles r JOIN permissions p ON p.perm_key IN
    ('quote.view_all','quote.handle','quote.status','quote.assign','quote.contact','offer.send','offer.cost',
     'payment.view','company.view','stats.view')
WHERE r.name = '운영 담당';

INSERT INTO admin_role_permissions (role_id, permission_key)
SELECT r.id, p.perm_key FROM admin_roles r JOIN permissions p ON p.perm_key IN
    ('quote.handle','quote.contact','company.view')
WHERE r.name = '상담 보조';
SQL;
