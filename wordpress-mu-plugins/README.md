# WTE 한글 라벨 (mu-plugin)

WP Travel Engine의 영어 라벨(Transportation, Accommodation 등)을 **코드 한 번**으로 한글로 바꿉니다. Loco Translate에서 일일이 번역할 필요 없음.

## 서버에 올리는 방법

### 1. SFTP로 접속

- **호스트:** Cloudways 서버 Public IP (또는 `.env`의 `CLOUDWAYS_SFTP_HOST`)
- **사용자/비밀번호:** Master Credentials 또는 Application Credentials
- **경로:** `applications/auxegfkuug/public_html` (앱 6265412 기준)

### 2. 파일 업로드

- 로컬 파일: **`wte-korean-labels.php`** (이 폴더 안에 있음)
- 서버 경로: **`wp-content/mu-plugins/wte-korean-labels.php`**

즉, 서버의 `public_html/wp-content/` 안에 **mu-plugins** 폴더가 없으면 만들고, 그 안에 `wte-korean-labels.php` 하나만 넣으면 됨.

### 3. 확인

- WordPress는 `wp-content/mu-plugins/` 안의 **루트에 있는 .php 파일**을 자동으로 로드함. 플러그인 메뉴에서 활성화할 필요 없음.
- 사이트 접속 후 트립 상세 페이지에서 "Transportation" → "교통편" 등으로 바뀌었는지 확인.

## 추가로 바꾸고 싶은 문구

`wte-korean-labels.php` 안의 `$labels` 배열에 한 줄 추가하면 됨.

```php
'영어 원문' => '한글',
```

저장 후 서버에 다시 업로드(덮어쓰기).

## 참고

- Cloudways 접속 정보: `docs/CLOUDWAYS_ACCESS_APP_6265412.md`
- SFTP 원격 경로: `.env`의 `CLOUDWAYS_SFTP_REMOTE_PATH=applications/auxegfkuug/public_html` 이면, mu-plugins 경로는 `applications/auxegfkuug/public_html/wp-content/mu-plugins/`
