# Cloudways 앱 6265412 — Access Details 작업 가이드

이 문서는 [Access Details](https://unified.cloudways.com/apps/6265412/access_detail) 페이지 기준으로 **앱 6265412** 작업 시 필요한 접근 정보를 정리합니다.

---

## 1. 대시보드 링크

| 항목 | 값 |
|------|-----|
| **Access Details 페이지** | https://unified.cloudways.com/apps/6265412/access_detail |
| **서버 ID** | 1574100 (wordpress-1574100-6265412) |

---

## 2. Application URL

- **Application URL:** `wordpress-1574100-6265412.cloudwaysapps.com`  
  (Cloudways에서 복사한 정확한 URL로 교체 가능)

---

## 3. Admin Panel (WordPress)

| 항목 | 값 |
|------|-----|
| **관리자 페이지 (바로 열기)** | https://wordpress-1574100-6265412.cloudwaysapps.com/wp-admin/ |
| **Username** | `cafedeers@gmail.com` |
| **Password** | 로컬 파일 `dev/CLOUDWAYS_APP_6265412_CREDENTIALS.env` 참고 (Git 제외) |

> 실제 URL이 `wordpress-1674100-6265412.cloudwaysapps.com` 이면 `https://wordpress-1674100-6265412.cloudwaysapps.com/wp-admin/` 로 접속하면 됨.

### 관리자 화면에서 여는 곳 (용도별)

| 하고 싶은 일 | 왼쪽 메뉴에서 열기 |
|--------------|-------------------|
| 여행·투어 예약 설정 | **WP Travel Engine** → Trips 등 |
| 페이지/글 편집 (Elementor) | **Elementor** → 글, 페이지, 미디어 |
| 테마·메뉴·위젯 | **모양** (Appearance) |
| 플러그인 설치·설정 | **플러그인** |
| 사이트 전역 설정 | **설정** |
| 캐시 비우기 (Object Cache Pro) | 알림판 위젯 "Object Cache Pro" → Flush Cache |

---

## 4. Database

| 항목 | 값 |
|------|-----|
| **DB Name** | `auxegfkuug` |
| **Username** | `auxegfkuug` |
| **Password** | 로컬 파일 `dev/CLOUDWAYS_APP_6265412_CREDENTIALS.env` 참고 (Git 제외) |
| **Launch Database Manager** | 대시보드 해당 버튼으로 phpMyAdmin 등 접속 |

---

## 5. Redis

| 항목 | 값 |
|------|-----|
| **Prefix** | `auxegfkuug:` |
| **Username** | `auxegfkuug` |
| **Password** | 로컬 파일 `dev/CLOUDWAYS_APP_6265412_CREDENTIALS.env` 참고 (Git 제외) |

---

## 6. SSH / SFTP (배포·파일 작업)

- **Master Credentials:** 서버 1574100과 동일  
  Cloudways 대시보드 → **서버** → **Master Credentials** 에서 Public IP, Username, Password 확인.
- **Application Credentials (선택):**  
  Access Details 하단 "Application Credentials"에서 이 앱 전용 SFTP/SSH 계정을 추가로 만들 수 있음.

**이 앱으로 배포할 때** `.env` 예시:

```bash
CLOUDWAYS_SERVER_ID=1574100
# 앱 6265412 전용 경로 (DB/시스템 유저명이 auxegfkuug 인 경우)
CLOUDWAYS_SFTP_REMOTE_PATH=applications/auxegfkuug/public_html
# 나머지: CLOUDWAYS_SFTP_HOST, CLOUDWAYS_SFTP_USER, CLOUDWAYS_SFTP_PASSWORD 는 Master Credentials 또는 Application Credentials 값
```

---

## 7. 로컬 셋팅 체크리스트

1. **.env**  
   - `CLOUDWAYS_EMAIL`, `CLOUDWAYS_API_KEY` (API·서버 IP 조회용)  
   - `CLOUDWAYS_SFTP_HOST`, `CLOUDWAYS_SFTP_USER`, `CLOUDWAYS_SFTP_PASSWORD`  
   - `CLOUDWAYS_SFTP_REMOTE_PATH=applications/auxegfkuug/public_html` (앱 6265412용)

2. **Admin / DB / Redis 비밀번호**  
   - `dev/CLOUDWAYS_APP_6265412_CREDENTIALS.env`에 저장됨 (Git 제외). 사용 시 `source dev/CLOUDWAYS_APP_6265412_CREDENTIALS.env` 또는 필요한 변수만 참고.

3. **배포**  
   - `./scripts/deploy-to-cloudways.sh` 사용 시 위 `.env` 설정이 적용됨.

---

## 8. 참고 문서

- [CLOUDWAYS_API_CLI_GUIDE.md](CLOUDWAYS_API_CLI_GUIDE.md) — API 키·스크립트 사용법  
- [CLOUDWAYS_DOMAIN_SETUP.md](CLOUDWAYS_DOMAIN_SETUP.md) — 도메인·SSL  
- [CLOUDWAYS_DEPLOY_SUMMARY.md](CLOUDWAYS_DEPLOY_SUMMARY.md) — 배포 요약  
