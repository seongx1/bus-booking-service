# 서비스 DB 설계

지금은 견적·대화·결제를 서버 폴더의 파일(JSONL·JSON)에 저장합니다. 이것을 DB로 옮기고, 계정을 붙이기 위한 설계입니다. 계정은 세 종류입니다.

- **관리자**: 여러 명, 권한을 나눠서 줌
- **업체**: 업체당 여러 명
- **고객**: 원하는 사람만 가입하고, 가입하면 기존 견적이 연결됨

스키마 원본은 [public/migrations/0001_init.php](../public/migrations/0001_init.php)와 [0002_instant_booking_payments.php](../public/migrations/0002_instant_booking_payments.php)(표준가 즉시 예약·결제 기록·메일 기록, 11장)입니다. 첫 DB 접속 때 `db.php`가 안 된 것만 순서대로 자동 적용하고, 이후 변경도 `0003_…php`처럼 파일을 추가합니다. MariaDB 10.6과 MySQL 8.0에서 생성과 권한 조회까지 확인했습니다.

## 1. DB 선택: Cloudways 앱 DB (MariaDB/MySQL)

홈페이지(koreabuscharter.com)가 올라가 있는 **Cloudways 서버(DigitalOcean 싱가포르, 68.183.180.33)에 딸린 DB**를 씁니다. Cloudways는 앱마다 MariaDB(또는 MySQL) DB를 하나씩 제공합니다.

이 DB를 고른 이유는 다음과 같습니다.

- **추가 비용과 새 계정이 없습니다.** 이미 내고 있는 Cloudways 요금에 포함돼 있습니다.
- **가장 빠릅니다.** 웹 서버와 같은 서버에 있어서 쿼리마다 네트워크 왕복이 없습니다.
- **관리할 곳이 늘지 않습니다.** 백업도 Cloudways 앱 백업에 같이 들어갑니다.
- **이 설계에 필요한 기능이 다 있습니다.** JSON 컬럼(유형별 폼 입력), CHECK 제약(값 검증), 외래 키, 트랜잭션을 지원합니다.

처음에는 PostgreSQL로 설계했습니다(2026-10-19). 하지만 Cloudways에는 PostgreSQL이 없고 외부 관리형 서비스를 따로 둬야 해서 바꿨습니다. 스키마는 MariaDB 10.4 이상과 MySQL 8.0.16 이상 양쪽에서 동작하게 작성했습니다.

로컬 확인 서버(`scripts/dev-php.sh`)는 `mariadb:10.6` 컨테이너를 같이 띄웁니다.

## 2. 설계 원칙

- **컬럼과 JSON의 구분**
  - 목록에서 거르거나 정렬하는 값은 컬럼으로 둡니다. 단계, 날짜, 인원, 금액, 이메일이 여기에 해당합니다.
  - 유형마다 달라지고 자주 바뀌는 폼 입력 전체는 JSON 컬럼(`fields`)에 둡니다. 폼에 칸을 추가해도 DB를 바꿀 필요가 없습니다.
- **값 목록**: ENUM 대신 `VARCHAR + CHECK`로 정의합니다. 값을 하나 추가할 때 제약 한 줄만 바꾸면 됩니다. 목록 값(빠진 정보, 비용 항목, 보유 차종)은 JSON 배열로 둡니다.
- **식별자**: 공개 식별자는 지금처럼 `ref`(KBC-yymmdd-XXXX)를 씁니다. 내부 연결은 숫자 `id`로 합니다.
- **메일만으로 끝나는 흐름 유지**
  - 계정은 편의 기능입니다. 고객 견적 링크, 업체 회신 링크, 업체 페이지 링크는 로그인 없이 지금처럼 동작합니다.
  - 링크 토큰은 앞으로도 `secret.key` 기반 HMAC로 계산하므로 DB에 저장하지 않습니다.
- **누가 했는지 기록**
  - 지금은 "staff가 했다"까지만 남습니다.
  - 앞으로는 견적 발송, 메시지, 메모, 대리 입력, 단계 변경, 환불, 가격표 저장에 모두 처리한 `account_id`를 남깁니다.
  - 그 밖의 관리 작업은 `audit_log`에 남깁니다.
- **동시 수정**: 지금의 `threads/*.lock` 파일 잠금을 트랜잭션과 `SELECT … FOR UPDATE`로 바꿉니다.

## 3. 테이블 구성

```
admin_roles ─< admin_role_permissions >─ permissions
     └─< account_roles >─ accounts (kind=admin)

companies ─┬─< accounts (kind=operator, 업체당 여러 명)
           ├─< operator_quotes >─┐
           └─< operator_mails >──┤
customers ─┬─ accounts (kind=customer, 선택)
           └─< quote_requests ───┼─< offers ─< payments ─┬─< refunds
                                 │     └─ pricing_versions └─< payment_events
                                 ├─< messages
                                 ├─< staff_notes
                                 ├─< dispatches
                                 └─< mail_log
pricing_versions, audit_log, auth_tokens, rate_limits
```

| 영역 | 테이블 | 기존 저장 위치 |
|---|---|---|
| 계정·권한 | `accounts`, `auth_tokens` | 없음 (관리자 비밀번호 1개뿐) |
| | `permissions`, `admin_roles`, `admin_role_permissions`, `account_roles` | 없음 |
| | `companies` | 없음 (회신의 업체명·메일로 그때그때 판별) |
| | `customers` | 없음 (이메일로 묶어서 셈) |
| 견적 | `quote_requests` | `quotes-YYYY-MM.jsonl` + thread의 단계 정보 |
| | `operator_mails` | thread `operator_requests[]`, `operator_confirms[]` |
| | `operator_quotes` | `operator-quotes-YYYY-MM.jsonl` |
| | `offers` | thread `offers[]` |
| | `messages` | thread `messages[]` |
| | `staff_notes` | thread `notes[]` |
| | `dispatches` | thread `dispatch` (덮어쓰기 → 이력으로) |
| 결제 | `payments`, `refunds` | thread `payments[]`, `refunds[]` |
| | `payment_events` (0002) | 없음 (결제사 응답은 오류 문구만 남음) |
| 설정·기록 | `pricing_versions` | `pricing.json` + `pricing-history/` |
| | `mail_log` (0002) | 없음 (접수 확인 메일 결과만 `email_status`) |
| | `audit_log` | 없음 |
| | `rate_limits` | `ratelimit/` |

DB로 옮기지 않는 것도 있습니다.

| 항목 | 처리 |
|---|---|
| `secret.key` | 그대로 둡니다. 값이 바뀌면 이미 나간 링크가 모두 무효가 됩니다. |
| 지오·공휴일·환율 캐시 | 다시 받아오면 되는 캐시라 파일로 둡니다. 자세한 구분은 11장. |
| `quote-policy.json`, `quote-pricing.json` 기본값 | 정적 설정이라 파일로 둡니다. |
| 결제사·지도·메일 API 키 | `quote_config.php`(서버 설정)에 둡니다. DB에 비밀 키를 넣지 않습니다. |

## 4. 계정

관리자, 업체 직원, 고객을 **`accounts` 한 테이블**에 둡니다. 로그인, 초대, 비밀번호 재설정, 세션 처리를 한 번만 만들면 됩니다.

| kind | 로그인 | 권한 | 만드는 방법 |
|---|---|---|---|
| `admin` | 아이디(`login_id`) 또는 이메일 | 역할(여러 개 가능) | 권한 있는 관리자가 초대 |
| `operator` | 이메일 | 업체 안에서 `manager` 또는 `member` | 관리자가 업체를 등록하고 초대. 업체 manager도 자기 직원을 초대 |
| `customer` | 이메일 | 자기 견적만 | 고객이 원할 때 직접 가입 |

- **초대 방식**
  - 계정을 만들면 `status=invited`, 비밀번호 없음 상태로 생깁니다.
  - 초대 메일 링크(`auth_tokens.purpose=invite`, 유효 72시간)로 들어와 본인이 비밀번호를 정하면 `active`가 됩니다.
  - 관리자가 비밀번호를 대신 정해서 전달하는 과정은 없습니다.
- **비활성화**: `status=disabled`로 바꾸면 다음 요청부터 바로 막힙니다. 세션이 있어도 요청마다 상태와 권한을 다시 읽기 때문입니다.
- **업체 계정과 고객 계정**: 같은 이메일이라도 종류가 다르면 따로 가질 수 있습니다(`UNIQUE (kind, email)`).
- **로그인 보호**: 비밀번호는 `password_hash()`(bcrypt)로 저장합니다. 실패 횟수는 `rate_limits`로 제한하고, 성공과 실패를 `audit_log`에 남깁니다.

### 관리자 권한 (역할 기반)

권한은 세 단계로 구성됩니다.

```
permissions (권한 키, 코드에 고정)  →  admin_roles (권한 묶음, 관리센터에서 만들고 고침)  →  account_roles (관리자에게 역할 부여, 여러 개 가능)
```

- **권한 키(`permissions`)**: 코드가 `can('offer.send')`처럼 검사하는 단위입니다. 기능을 추가할 때 키도 같이 추가합니다.
- **역할(`admin_roles`)**: "운영 담당", "회계"처럼 권한을 묶은 것입니다. 관리센터에서 체크박스로 만들고 고칩니다.
- **관리자 권한 계산**: 관리자 한 명이 역할을 여러 개 가질 수 있고, 실제 권한은 그 역할들의 권한을 합친 것입니다.
- **최고관리자 역할(`is_system`)**
  - 모든 권한을 가지며, 삭제하거나 권한을 고칠 수 없습니다.
  - 최고관리자가 최소 한 명은 남도록 코드에서 막습니다. 마지막 최고관리자는 비활성화하거나 역할을 뺄 수 없습니다.
- **권한 변경 기록**: 역할과 권한을 바꾼 내역은 모두 `audit_log`에 남습니다. 변경 전후 값을 함께 남깁니다.

기본으로 들어가는 권한 키:

| 분류 | 키 | 내용 |
|---|---|---|
| 견적 | `quote.view_all` | 모든 견적 보기. 없으면 **내게 배정된 건만** 보입니다. |
| | `quote.handle` | 메시지, 메모, 업체 요청, 대리 입력 |
| | `quote.status` | 예약 확정, 종료, 다시 열기 |
| | `quote.assign` | 담당자 배정 |
| | `quote.contact` | 고객 이메일·전화 보기. 없으면 가려서 보입니다. |
| | `offer.send` | 고객 견적 발송 (가격 결정) |
| | `offer.cost` | 업체 원가·마진 보기 |
| | `booking.decide` | 표준가 예약 수락·거절. 거절하면 결제가 전액 자동 환불됩니다. (0002, 최고관리자·운영 담당에 기본 부여) |
| 결제 | `payment.view` | 결제 내역 보기 |
| | `payment.refund` | 환불 |
| 업체 | `company.view` | 업체 목록·연락처 보기 |
| | `company.manage` | 업체 등록·수정, 업체 계정 발급·중지 |
| 설정 | `pricing.edit` | 표준 가격표 수정 |
| | `stats.view` | 지표·매출 보기 |
| 관리자 | `admin.manage` | 관리자 계정·역할 관리 |
| | `audit.view` | 작업 기록 보기 |

기본 역할 3개는 예시입니다. 관리센터에서 자유롭게 바꿀 수 있습니다.

| 역할 | 권한 |
|---|---|
| 최고관리자 | 전부 |
| 운영 담당 | 환불, 가격표, 업체 관리, 관리자 관리, 작업 기록을 뺀 나머지 |
| 상담 보조 | 배정된 견적만 처리. 가격 결정과 원가 보기는 없음 |

**배정**: `quote_requests.assigned_to`를 새로 둡니다. `quote.view_all`이 없는 관리자는 자기에게 배정된 건만 봅니다.

### 업체 (`companies`, 업체당 계정 여러 개)

- 업체 계정이 없어도 업체는 등록할 수 있고, 메일로 견적 요청을 받을 수 있습니다. 계정은 그 위에 얹는 기능입니다.
- 한 업체에 직원 계정을 여러 개 둘 수 있습니다(`accounts.company_id`).
  - `manager`: 업체 정보 수정, 자기 업체 직원 초대·중지
  - `member`: 회신, 배차 입력
- 업체 페이지에는 그 업체로 온 요청, 회신, 확정 운행이 직원 모두에게 같이 보입니다. 회신·배차는 어느 직원이 했는지 `account_id`로 남습니다.
- 회신, 요청 메일, 배차가 모두 `company_id`로 묶입니다.
  - 지금은 업체명 정규화와 이메일로 추정합니다.
  - 그래서 같은 업체가 다른 메일을 쓰면 놓치는데, 앞으로는 등록된 업체 기준으로 확실히 모입니다.
- 등록되지 않은 업체가 회신 링크로 회신하면 업체를 자동 등록합니다. 이때 `name_key`가 같은 업체가 있으면 그 업체에 붙습니다.

### 고객과 기존 견적 연결 (`customers`)

견적은 계정이 아니라 **고객(이메일) 레코드**에 붙습니다.

1. 견적 요청이 들어오면 이메일로 `customers`를 찾고, 없으면 만듭니다. 계정은 필요 없습니다.
2. 고객이 나중에 가입해서 이메일 인증을 마치면, 같은 이메일의 `customers.account_id`에 계정이 연결됩니다. 그 이메일로 들어온 과거 견적이 모두 "내 견적"에 보입니다.
3. 다른 이메일로 냈던 견적을 가져오려면, 그 이메일로 확인 링크(`auth_tokens.purpose=claim`)를 받아서 열면 연결됩니다.
   - 하나의 계정에 여러 이메일이 붙을 수 있습니다.
   - 메일 소유를 확인한 경우에만 연결하므로, 남의 견적을 가져갈 수 없습니다.

`quote_requests`에는 접수 당시 연락처(`contact_*`)를 따로 저장합니다. 고객 정보가 나중에 바뀌어도 그 건의 기록은 변하지 않습니다.

## 5. 견적 진행

- **`quote_requests`**
  - 기존 접수 레코드에 thread의 단계 정보를 합친 테이블입니다.
  - 컬럼은 `status`, `closed_from`, `closed_reason`, `accepted_offer_id`, `payment_note`입니다.
  - 목록용 `trip_date`, `trip_end_date`, `pax`는 저장할 때 `fields`에서 뽑아 넣습니다.
- **단계 전환**: 지금 코드의 규칙을 그대로 따릅니다.
  - `requested → quoted → accepted → booked`, 그리고 어디서든 `closed`로 갈 수 있습니다.
  - 다시 열면 `closed_from`으로 돌아갑니다.
  - 전환할 때마다 `messages`에 system 메시지와 처리자를 남깁니다.
- **`offers.seq`**: 기존의 건별 견적 번호(1, 2, 3…)입니다. 링크와 결제가 이 번호를 쓰므로 그대로 유지합니다.
- **`offers.margin_percent`**: 지금은 저장되지 않던 마진을 남깁니다.
- **`operator_quotes`**
  - 업체가 수정 회신을 보내면 새 줄을 추가하고, 같은 업체의 최신 줄이 유효합니다.
  - 관리자가 전화나 카톡 내용을 대신 입력하면 `source=manual`, `entered_by`로 남깁니다.
- **`dispatches`**: 지금은 배차 정보를 덮어쓰지만 앞으로는 이력으로 쌓습니다. 최신 줄이 유효합니다.

## 6. 결제

- `payments`는 기존 `payments[]`를 그대로 옮긴 테이블입니다.
- `order_id`는 유일 키입니다. 결제사 웹훅이 이 값으로 행을 찾습니다.
- 환불은 `refunds`에 한 줄씩 쌓고, 처리한 관리자를 남깁니다. `payments.refunded_amount`는 그 합계입니다.

## 7. 기존 파일 데이터 옮기기

옮기는 스크립트는 한 번만 실행하며, 다시 실행해도 결과가 같게 만듭니다. `ref`와 `order_id`로 중복을 걸러냅니다.

1. `quotes-*.jsonl`을 읽어 `customers`(이메일로 합침)와 `quote_requests`를 만듭니다. 같은 ref가 여러 줄이면 마지막 줄을 씁니다.
2. `operator-quotes-*.jsonl`을 읽어 `companies`와 `operator_quotes`를 만듭니다. 업체는 `company_key`로 합칩니다.
3. `threads/*.json`을 읽어 단계와 하위 목록을 채웁니다.
   - 단계 정보는 `quote_requests`로 갑니다.
   - `offers`, `messages`, `staff_notes`, `operator_mails`, `dispatches`, `payments`, `refunds`는 같은 이름의 테이블로 갑니다.
   - 예전 기록에는 처리자가 없으므로 `account_id`는 NULL로 둡니다.
4. `pricing.json`과 `pricing-history/*.json`을 시간순으로 `pricing_versions`에 넣습니다.
5. Slack에서 가져온 실제 문의는 `source=slack_import`로 넣습니다.
6. 옮긴 뒤 건수와 금액 합계를 파일 기준과 대조합니다. 원본 파일은 지우지 않고 보관합니다.

## 8. 작업 순서 (제안)

1. **DB 연결과 관리자 계정·권한**
   - `db.php`(PDO mysql)를 만들고, 로컬 확인 서버에 MariaDB 컨테이너를 추가합니다. (완료)
   - 관리자 아이디 로그인과 첫 최고관리자 생성 명령을 만듭니다.
   - 관리센터에 관리자 초대, 역할 관리, 작업 기록 화면을 붙입니다.
   - API마다 `can()` 권한 검사를 넣습니다.
2. **견적 데이터 이전**
   - 7번 스크립트를 만들고, `quote-lib.php`의 읽기·쓰기 함수(`find_quote`, `load_thread`, `save_thread`, `append_jsonl` 등)를 DB 버전으로 바꿉니다.
   - 이 함수들만 바꾸면 화면 코드는 대부분 그대로 둘 수 있습니다.
3. **업체 등록과 업체 계정**: 업체 목록·등록, 직원 초대, 업체 페이지 로그인을 만듭니다. 기존 메일 링크도 계속 동작합니다.
4. **고객 계정**: 가입, 이메일 인증, "내 견적", 다른 이메일 견적 연결을 만듭니다. 필요할 때 진행합니다.

## 9. 정해야 할 것

- **운영 DB 접속 정보**
  - Cloudways 앱 Access Details의 MySQL 접속 정보(DB 이름, 사용자, 비밀번호)를 서버의 `quote_config.php`에 `'db' => [...]`로 넣으면 됩니다.
  - 첫 접속 때 테이블이 자동으로 만들어집니다.
- **기본 역할 구성**: 위 3개(최고관리자, 운영 담당, 상담 보조)로 시작할지, 실제로 줄 역할을 알려주시면 그에 맞춰 넣을지 정합니다.

## 10. 업체센터 (partner.html)

업체센터는 관리센터와 같은 화면 구성입니다. 상단바, 사이드바 보기, 요약 카드, 단계 탭, 필터 표가 있고, 행을 누르면 같은 자리에 상세(`#ref=`)가 열립니다. 다른 점은 **그 업체에 할당된 건만** 보인다는 것입니다.

### 할당 기준

| 할당 | 테이블 | 지금 (파일) |
|---|---|---|
| 견적 요청을 보낸 건 | `operator_mails` kind=`request` | thread `operator_requests[]` |
| 그 업체가 회신한 건 | `operator_quotes` | `operator-quotes-*.jsonl`의 `contact_email` |
| 확정 메일을 보낸 건 | `operator_mails` kind=`confirm` | thread `operator_confirms[]` |

- **고객 이름·전화와 배차 입력**은 확정 메일을 보낸 건에서만 열립니다.
  - 회신 폼의 업체명은 업체가 직접 적는 값이라, 업체명이 같은 것만으로는 "선정 · 확정 처리 중"까지만 보여줍니다.
  - 그래서 경쟁 업체가 선정 업체 이름을 적어 회신해도 고객 연락처를 볼 수 없습니다.
- 운행 완료·취소 뒤에는 현장 연락처를 다시 가립니다.
- 어떤 경우에도 보내지 않는 것: 다른 업체의 회신·가격, 우리 고객가와 마진(`offers.price`, `margin_percent`), 고객 이메일, 내부 메모, 고객 대화.
- 할당되지 않은 접수번호를 상세로 열면, 있는 건인지 없는 건인지 구분하지 않고 404를 돌려줍니다.

### 범위 단위: 지금은 메일 주소, DB 이후에는 업체

- **지금**: 업체센터 링크가 메일 주소마다 하나라서, 할당 범위도 그 메일 주소 기준입니다.
- **DB 이후**: 업체 직원 계정(`accounts.kind=operator`)으로 로그인하면 `accounts.company_id` 기준으로 넓어집니다. 같은 업체 직원은 같은 목록을 봅니다.
  - 메일 링크는 계속 동작합니다. 등록된 업체의 메일이면 그 업체 범위로 보여줍니다.
  - 업체 범위는 관리자가 등록한 `companies`와 계정 연결로만 정합니다. 업체가 폼에 적은 이름으로는 범위를 넓히지 않습니다(위의 연락처 문제와 같은 이유).

### 조회 (DB 이후)

```sql
-- 목록: 이 업체에 할당된 건
SELECT q.*
FROM quote_requests q
WHERE EXISTS (SELECT 1 FROM operator_mails m  WHERE m.quote_id = q.id AND m.company_id = :company_id)
   OR EXISTS (SELECT 1 FROM operator_quotes o WHERE o.quote_id = q.id AND o.company_id = :company_id);

-- 확정 운행 여부 (고객 연락처·배차 입력을 열지)
SELECT EXISTS (SELECT 1 FROM operator_mails
               WHERE quote_id = :quote_id AND company_id = :company_id AND kind = 'confirm');

-- 상세: 내 회신 이력(최신이 유효), 배차 이력(최신이 현재)
SELECT * FROM operator_quotes WHERE quote_id = :quote_id AND company_id = :company_id ORDER BY received_at DESC;
SELECT * FROM dispatches      WHERE quote_id = :quote_id AND company_id = :company_id ORDER BY created_at DESC;
```

### 업체 단계 (`partner_stage`)

| 단계 | 조건 | 업체 화면 |
|---|---|---|
| `waiting` | 요청 받음, 회신 없음 | 회신 필요 · [견적 보내기] |
| `replied` / `declined` | 회신함 (불가 포함) | 검토 중 · [견적 수정] |
| `selected` | 고객 견적에 이 업체명이 쓰였고 수락·확정됐지만, 확정 메일 전 | 선정 · 확정 처리 중 |
| `booked` | 확정 메일 받음 + `accepted`/`booked` | 확정 운행 · 현장 연락처 · 배차 입력 |
| `done` / `cancelled` | 확정 메일 받음 + 종료 (운행 완료 / 그 밖의 사유) | 지난 건 |
| `closed` | 다른 업체로 진행, 종료, 이용일 지남 | 마감 |

### 업체 직원 권한 (DB 이후)

| 권한 | `manager` | `member` |
|---|---|---|
| 목록·상세 보기, 회신, 배차 입력 | ✅ | ✅ |
| 업체 정보 수정, 직원 초대·중지 | ✅ | — |

### 지금 API 응답과 컬럼 이름

`partner-api.php`의 응답 필드 이름은 위 테이블 컬럼에 맞춰 두었습니다. DB로 옮길 때는 화면을 바꾸지 않고 `partner_refs()`와 `partner_stage()`만 위 쿼리로 바꾸면 됩니다.

- `trip_date`, `pax`: `quote_requests`
- `total_price`, `incl_vat`, `vehicle_type`, `valid_until`: `operator_quotes`
- `operator_price`, `operator_vat_included`: `offers`
- `vehicles`, `driver_name`, `driver_phone`, `notes`, `via`: `dispatches`
- 배차 정보는 파일에서도 이력(thread `dispatches[]`)으로 쌓습니다. `dispatch`는 최신본입니다.

## 11. 표준가 즉시 예약 · 결제 · 메일 기록 (0002)

공항 픽업·샌딩, 1회 이동, 하루 대절은 견적 대신 **표준가를 바로 보여주고 예약·결제**까지 받습니다. 담당자는 [수락] 또는 [거절(전액 자동 환불)]만 누릅니다. 이 흐름에서 생기는 데이터를 DB에 넣을 것과 파일·코드로 둘 것으로 나눴습니다.

### DB에 넣는 것

| 데이터 | 저장 위치 | 비고 |
|---|---|---|
| 고객이 고른 차종, 지역, 주소 검색 장소 ID | `quote_requests.fields` (JSON) | 0001 그대로. 키: `vehicle_pref`, `ap_zone`·`tr_from_zone`·`tr_to_zone`·`dy_zone`, `*_place_id` |
| 표준가 계산 결과 / 계산 못 한 이유 | `quote_requests.instant`, `instant_reason` | 0001 그대로. 이유: `type` `pax` `vehicles` `date` `zone` `island` `split` `wait` `price` |
| 표준가 견적 | `offers` (`source='instant'`) | 0001 그대로 |
| **어느 요금표로 계산했는지** | `offers.pricing_version_id` | **0002 추가.** NULL이면 기본 파일(`quote-pricing.json`) 기준 |
| **계산 내역** | `offers.breakdown` (JSON) | **0002 추가.** 편도·하루별 `date` `km` `km_source`(kakao·google·straight) `parts`(할증 `[{key, percent}]`) `price`, 그리고 `vat_percent`. "왜 이 금액이냐" 문의 대응용 |
| **고객에게 보여준 참고 환율** | `offers.usd_krw_rate` | **0002 추가.** 화면·메일의 "약 $382" 근거. 결제는 원화 |
| 수락·거절 | `quote_requests.status`·`closed_reason` + `messages`(system `accepted`·`rejected`) + `audit_log` | 0001 그대로. 처리한 관리자는 `messages.account_id` |
| 결제 (PayVerse·토스, 예약금·전액·잔금) | `payments` | 0001 그대로. `provider`, `tid`, `status='processing'`(결제사 확인 중) 포함 |
| **결제사 이벤트 원본** | `payment_events` | **0002 추가.** 결제창 복귀, 거래조회, 웹훅, 토스 승인, 취소. PayVerse는 결제창 복귀값에 서명이 없어 거래조회로 다시 확인하고, 웹훅은 최대 10번 다시 오므로 원본과 서명 검증 결과(`sign_ok`)를 남김 |
| **환불의 결제사 거래번호 · 중복 방지 키** | `refunds.provider_ref`, `refunds.idempotency_key` (유일) | **0002 추가.** 정산 대조, 같은 환불이 두 번 나가지 않게 |
| **고객·업체에게 보낸 메일 결과** | `mail_log` | **0002 추가.** 종류: `confirmation`(접수 확인) `instant`(표준가 안내) `offer` `message` `accepted` `booked` `paid` `refund` `rejected` `operator_request` `operator_confirm` `account`. 메일만으로 끝나는 흐름이라 "메일 못 받았다"를 확인할 근거 |
| 표준 요금표 | `pricing_versions.data` (JSON) | 0001 그대로. 아래 형식 |
| 표준가 수락·거절 권한 | `permissions` `booking.decide` | **0002 추가** |

`pricing_versions.data` 형식 (`clean_pricing()` 결과, 관리센터 > 표준 요금에서 저장할 때마다 한 줄):

```json
{
  "vehicles_order": ["sedan","van7","van9","mini15","prem20","mini25","limo28","bus45"],
  "rates": { "bus45": { "day": 400000, "one_way": 400000, "per_km": 1000 } },
  "surcharge": {
    "weekend_days": [6, 7], "weekend_percent": 10, "holidays": true,
    "seasons": [
      { "key": "shoulder", "name": "준성수기", "percent": 5,  "periods": [{ "from": "2027-04-01", "to": "2027-05-31" }] },
      { "key": "peak",     "name": "성수기",   "percent": 10, "periods": [] },
      { "key": "super",    "name": "극성수기", "percent": 20, "periods": [] }
    ]
  },
  "min_days_ahead": 2, "max_vehicles": 2, "round_to": 1000, "road_factor": 1.3, "vat_percent": 10
}
```

요금 = (하루 기본요금, 또는 편도 기본요금 + km × km당) × (1 + 시즌%) × (1 + 주말·공휴일%) × (1 + 부가세%), 천 원 단위 올림. 요금표 금액은 부가세 별도이고, 고객 화면·견적·결제 금액은 부가세 포함입니다.

### DB에 넣지 않는 것

| 데이터 | 두는 곳 | 이유 |
|---|---|---|
| 한국 공휴일 | 구글 대한민국 공휴일 캘린더를 7일마다 받아 `quote-data/holidays-kr.json`에 캐시, 못 받으면 `holidays-kr.json`(2021~2031 기본 목록) | 다시 받아오면 되는 공개 데이터. 날짜별 할증은 `offers.breakdown`에 남으므로 재현 가능 |
| 오늘 환율 (1달러 = ?원) | `quote-data/fx-usd.json`, 6시간 캐시 (open.er-api → 유럽중앙은행 고시) | 캐시. 고객에게 보여준 값은 `offers.usd_krw_rate`에 남김 |
| 주소 검색 결과·장소 좌표·운행 거리 | `quote-data/geo/` (7~30일 캐시) | 캐시. 견적에 쓴 거리는 `offers.breakdown`에 남김 |
| 지역·공항 좌표, 차종 목록(이름·좌석·짐칸) | `quote-pricing.json`, 코드 상수 `VEHICLE_TYPES` | 거의 안 바뀌는 정적 설정. 관리센터에서 편집하지 않음 |
| 결제사·지도·메일 키 | `quote_config.php` | 비밀 값은 DB에 두지 않음 |

### 파일 데이터 옮기기 (7장에 더해)

- thread `payments[]`의 `refunds[]`는 `refunds`로 옮깁니다. 예전 환불에는 결제사 거래번호가 없어서 `provider_ref`가 NULL이고, `idempotency_key`는 `{order_id}-r{n}`으로 채웁니다.
- 예전 결제에는 결제사 이벤트 기록이 없습니다. `payment_events`는 DB로 바꾼 뒤부터 쌓입니다.
- `offers.source='instant'`인 예전 견적은 `breakdown`을 `quote_requests.instant.legs`에서 채웁니다. `pricing_version_id`는 그 시점에 저장본이 있었으면 가장 가까운 이전 버전, 없으면 NULL입니다.
- `mail_log`도 DB로 바꾼 뒤부터 쌓입니다. 예전 접수 확인 메일 결과는 `quote_requests.email_status`에 남아 있습니다.

### 코드에서 바꿀 곳 (DB로 바꿀 때)

| 함수 (지금) | DB에 쓰는 곳 |
|---|---|
| `create_instant_offer()`, `send_offer()` | `offers` (+ `pricing_version_id`, `breakdown`, `usd_krw_rate`) |
| `start_payment()` | `payments` (pending) + `payment_events` (start) |
| `quote-pay.php` `finalize_payment()`, `payverse_return()`, `payverse_verify()` | `payments` + `payment_events` (return·lookup·confirm) |
| `payverse-webhook.php` | `payment_events` (webhook, `sign_ok`) → `payments` |
| `payment_refund()`, `refund_payment()`, `decide_booking()` | `refunds` (+ `provider_ref`, `idempotency_key`) + `payment_events` (cancel) + `audit_log` |
| `send_mail()` | `mail_log` (호출하는 쪽이 `quote_id`, `kind`를 넘김) |
| `admin-api.php` `pricing_save` | `pricing_versions` + `audit_log` (`pricing.save`) |
