#!/bin/bash
# 로컬 확인용 서버: 배포본과 같은 구조로 .preview/ 에 빌드한 뒤 PHP 서버로 실행
# 견적 폼 → (가짜) Slack → 업체 회신 → 담당자 화면 → 고객 견적 페이지까지 전부 동작합니다.
# 메일은 실제로 보내지 않고 이 터미널에 출력합니다 (고객 견적 링크도 여기서 확인).
#
# 사용법:
#   ./scripts/dev-php.sh               # 가짜 Slack: 메시지를 이 터미널에 출력
#   ./scripts/dev-php.sh --real-slack  # dist/slack_webhook_config.php 의 실제 채널로 전송
#   ./scripts/dev-php.sh --no-db       # DB 없이 (예전 방식: 관리자 비밀번호 하나)
#   PORT=8080 ./scripts/dev-php.sh
#
# PHP 가 설치되어 있으면 그대로 쓰고, 없으면 Docker(php:8.2-cli + pdo_mysql)로 실행합니다.
# DB: Docker 로 MariaDB 10.6 (운영 Cloudways 와 같은 계열, 컨테이너 kbc-dev-db, 데이터는 볼륨 kbc-dev-dbdata 에 남음).
#   스키마는 첫 요청 때 자동 적용. 관리자가 없으면 "첫 최고관리자 만들기" 화면이 나옵니다 (확인용 비밀번호: admin).
#   DB 초기화: docker rm -f kbc-dev-db && docker volume rm kbc-dev-dbdata
# dist/ 는 건드리지 않습니다. 접수 데이터는 .preview/data/ 에 쌓이고 다시 실행해도 남습니다.

set -e
cd "$(dirname "$0")/.." || exit 1

PORT=${PORT:-8000}
PREVIEW=.preview
REAL_SLACK=0
USE_DB=1
for arg in "$@"; do
    [ "$arg" = "--real-slack" ] && REAL_SLACK=1
    [ "$arg" = "--no-db" ] && USE_DB=0
done

echo "📦 미리보기 빌드 중 (.preview/dist)..."
# 접수 데이터(.preview/data)는 다시 실행해도 남겨 둠 (실제 문의를 넣어 둔 경우가 있음)
find "$PREVIEW" -mindepth 1 -maxdepth 1 ! -name data -exec rm -rf {} + 2>/dev/null || true
mkdir -p "$PREVIEW/scripts" "$PREVIEW/mock" "$PREVIEW/data"
cp -R src public "$PREVIEW/"
cp scripts/build.sh "$PREVIEW/scripts/"
BUILD_CACHE_VER=dev "$PREVIEW/scripts/build.sh" > /dev/null

if [ $REAL_SLACK -eq 1 ]; then
    if [ ! -f dist/slack_webhook_config.php ]; then
        echo "❌ dist/slack_webhook_config.php 가 없어 실제 Slack 으로 보낼 수 없습니다."
        exit 1
    fi
    cp dist/slack_webhook_config.php "$PREVIEW/dist/"
    SLACK_ENV=""
    echo "⚠️  실제 Slack 채널로 전송됩니다."
else
    SLACK_ENV="http://127.0.0.1:9000/"
fi

# 가짜 Slack: 받은 메시지를 읽기 쉽게 터미널에 출력
cat > "$PREVIEW/mock/index.php" <<'PHP'
<?php
$d = json_decode((string) file_get_contents('php://input'), true) ?: [];
$out = "\n━━━━━━━━ Slack (로컬 가짜) ━━━━━━━━\n";
foreach ($d['blocks'] ?? [] as $b) {
    if (isset($b['text']['text'])) {
        $out .= $b['text']['text'] . "\n";
    }
    foreach ($b['fields'] ?? [] as $f) {
        $out .= str_replace("\n", ' / ', $f['text']) . "\n";
    }
    foreach ($b['elements'] ?? [] as $e) {
        $out .= ($e['text'] ?? '') . "\n";
    }
}
file_put_contents('php://stderr', $out . "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n");
echo 'ok';
PHP

# 로컬 DB (MariaDB 10.6): 꺼져 있으면 켜고, 없으면 만듦
DB_URL=""
if [ $USE_DB -eq 1 ]; then
    docker network inspect kbc-dev > /dev/null 2>&1 || docker network create kbc-dev > /dev/null
    if ! docker ps --format '{{.Names}}' | grep -qx kbc-dev-db; then
        if docker ps -a --format '{{.Names}}' | grep -qx kbc-dev-db; then
            docker start kbc-dev-db > /dev/null
        else
            echo "🗄  로컬 MariaDB 만드는 중 (kbc-dev-db)..."
            docker run -d --name kbc-dev-db --network kbc-dev -p 127.0.0.1:53306:3306 -v kbc-dev-dbdata:/var/lib/mysql \
                -e MARIADB_ROOT_PASSWORD=kbc-root -e MARIADB_DATABASE=kbc -e MARIADB_USER=kbc -e MARIADB_PASSWORD=kbc mariadb:10.6 > /dev/null
        fi
        for _ in $(seq 1 60); do docker exec kbc-dev-db mariadb -ukbc -pkbc -e 'SELECT 1' kbc > /dev/null 2>&1 && break; sleep 1; done
    fi
fi

echo ""
echo "🚀 http://localhost:$PORT/index_v2_ko.html  (en: index_v2.html · ja: index_v2_ja.html · zh: index_v2_zh.html)"
echo "   견적을 제출하면 Slack 메시지의 '업체 회신 폼' 링크로 업체 화면도 열어볼 수 있습니다."
if [ $USE_DB -eq 1 ]; then
    echo "   관리자 페이지: http://localhost:$PORT/admin.html  (DB 모드 · 처음이면 최고관리자 만들기, 확인용 비밀번호: admin)"
    echo "   초대·비밀번호 재설정 메일은 이 터미널에 찍힙니다."
else
    echo "   관리자 페이지: http://localhost:$PORT/admin.html  (DB 없이 · 로컬 비밀번호: admin)"
fi
echo "   업체 페이지: 관리자 화면에서 업체에 요청 메일을 보내면, 이 터미널에 찍히는 메일에 partner.html 링크가 나옵니다."
echo "   종료: Ctrl+C"
echo ""

if command -v php > /dev/null 2>&1; then
    php -S 127.0.0.1:9000 -t "$PREVIEW/mock" > /dev/null 2> >(grep --line-buffered -v -E 'Accepted|Closing|\[200\]' >&2) &
    MOCK_PID=$!
    trap 'kill $MOCK_PID 2>/dev/null' EXIT
    [ $USE_DB -eq 1 ] && DB_URL="mysql://kbc:kbc@127.0.0.1:53306/kbc"
    DATABASE_URL="$DB_URL" SLACK_WEBHOOK_URL="$SLACK_ENV" SITE_URL="http://localhost:$PORT" QUOTE_DATA_DIR="$PWD/$PREVIEW/data" MAIL_DRIVER=log ADMIN_PASSWORD=admin QUOTE_RATE_MAX=500 PAYMENT_DRIVER=toss TOSS_CLIENT_KEY=test_ck_D5GePWvyJnrK0W0k6q8gLzN97Eoq TOSS_SECRET_KEY=test_sk_zXLkKEypNArWmo50nX3lmeaxYG5R \
        php -S "127.0.0.1:$PORT" -t "$PREVIEW/dist"
else
    TTY_FLAG=""
    [ -t 0 ] && TTY_FLAG="-it"
    # php:8.2-cli 에는 MySQL 드라이버가 없어 한 번 만들어 둠
    if ! docker image inspect kbc-php-mysql > /dev/null 2>&1; then
        echo "🐳 PHP 이미지 만드는 중 (pdo_mysql 포함, 처음 한 번)..."
        docker build -q -t kbc-php-mysql - > /dev/null <<'DOCKER'
FROM php:8.2-cli
RUN docker-php-ext-install pdo_mysql
DOCKER
    fi
    NET_FLAG=""
    if [ $USE_DB -eq 1 ]; then
        NET_FLAG="--network kbc-dev"
        DB_URL="mysql://kbc:kbc@kbc-dev-db:3306/kbc"
    fi
    docker run --rm $TTY_FLAG $NET_FLAG -p "$PORT:8000" -v "$PWD/$PREVIEW":/app -e DATABASE_URL="$DB_URL" \
        -e SLACK_WEBHOOK_URL="$SLACK_ENV" -e SITE_URL="http://localhost:$PORT" -e QUOTE_DATA_DIR=/app/data -e MAIL_DRIVER=log -e ADMIN_PASSWORD=admin -e QUOTE_RATE_MAX=500 \
        -e PAYMENT_DRIVER=toss -e TOSS_CLIENT_KEY=test_ck_D5GePWvyJnrK0W0k6q8gLzN97Eoq -e TOSS_SECRET_KEY=test_sk_zXLkKEypNArWmo50nX3lmeaxYG5R \
        kbc-php-mysql sh -c "php -S 127.0.0.1:9000 -t /app/mock 2>&1 | grep --line-buffered -v -E 'Accepted|Closing|\[200\]|started' & php -S 0.0.0.0:8000 -t /app/dist"
fi
