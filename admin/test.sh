#!/bin/sh
# Kendi gecici sunucusunu acan, sir saklamayan smoke test.
# Kimlikli kontrol: PANEL_TEST_USER ve PANEL_TEST_PASS ortam degiskenlerini verin.
# Yeni admin: public/admin (Vite+TS+Tabler build). Eski admin kaldirildi.
set -eu
ADMIN_DIR=$(CDPATH= cd -- "$(dirname "$0")" && pwd)
ROOT_DIR=$(dirname "$ADMIN_DIR")
PORT=${PANEL_TEST_PORT:-8789}
BASE="http://127.0.0.1:$PORT"
LOG_FILE=$(mktemp "${TMPDIR:-/tmp}/panel-test-log.XXXXXX")
COOKIE_FILE=$(mktemp "${TMPDIR:-/tmp}/panel-test-cookie.XXXXXX")
SERVER_PID=''
cleanup() {
  [ -z "$SERVER_PID" ] || kill "$SERVER_PID" 2>/dev/null || true
  rm -f "$LOG_FILE" "$COOKIE_FILE"
}
trap cleanup EXIT INT TERM

cd "$ROOT_DIR"
FAIL=0
find admin app config database public tests -name '*.php' | while IFS= read -r file; do php -l "$file" >/dev/null || exit 1; done || { echo "HATA: PHP lint"; FAIL=1; }
npx tsc --noEmit || { echo "HATA: TypeScript"; FAIL=1; }

php -S "127.0.0.1:$PORT" -t "$ROOT_DIR/public" "$ROOT_DIR/public/router.php" >"$LOG_FILE" 2>&1 &
SERVER_PID=$!
i=0
while ! curl -fsS "$BASE/admin/login.php" >/dev/null 2>&1; do
  i=$((i + 1)); [ "$i" -lt 30 ] || { echo "HATA: test sunucusu acilmadi"; cat "$LOG_FILE"; exit 1; }
  sleep 0.1
done

expect_code() {
  expected=$1; url=$2; shift 2
  actual=$(curl -sS -o /dev/null -w '%{http_code}' "$@" "$url")
  if [ "$actual" = "$expected" ]; then echo "ok: $url -> $expected"; else echo "HATA: $url -> $actual (beklenen $expected)"; FAIL=1; fi
}

expect_code 401 "$BASE/admin/api/posts_list.php"
expect_code 401 "$BASE/admin/api/settings_get.php"
expect_code 403 "$BASE/admin/install.php"
expect_code 404 "$BASE/admin/lib/sitegen-run.php"
expect_code 422 "$BASE/api/contact" -X POST -H 'Content-Type: application/json' -d '{}'
# Yeni admin giris noktalari
expect_code 200 "$BASE/admin/login.php"
expect_code 302 "$BASE/admin/"
expect_code 404 "$BASE/missing.css"
expect_code 404 "$BASE/site/index.html"

LOGIN_HTML=$(curl -fsS "$BASE/admin/login.php")
echo "$LOGIN_HTML" | grep -q '<script type="module"' && echo "ok: login ES module" || { echo "HATA: login module degil"; FAIL=1; }
# Login React mount noktasidir: <div id="hayos-login"> + ES module. Onceki
# surumde server-tarafi <form method="post" action="login.php"> vardi ve JS
# kapali kalinca giris yapilamiyordu; artik form React icinde uretiliyor.
# Bu yuzden POST-fallback KAPISI yerine mount noktasi + modul baglantisi
# dogrulanir (JS kapali kalinca gosterilecek mesaj icin login.php icinde
# <noscript> olmali).
echo "$LOGIN_HTML" | grep -q 'id="hayos-login"' && echo "ok: login mount noktasi" || { echo "HATA: login mount noktasi yok"; FAIL=1; }
echo "$LOGIN_HTML" | grep -qi '<noscript' && echo "ok: login noscript uyarisi" || { echo "HATA: login noscript yok (JS kapali giris yapilamaz)"; FAIL=1; }
APP_JS=$(printf '%s' "$LOGIN_HTML" | sed -n 's/.*src="assets\/\([^"]*\.js\)".*/\1/p' | tail -1)
[ -n "$APP_JS" ] && expect_code 200 "$BASE/admin/assets/$APP_JS"

# Site CSS: tema dosya adi degisebilir; sunucudan gelen <link rel="stylesheet">
# yolunu izleyip MIME tipini dogrula (sabit 'style.css' varsayimi yaniltiyordu).
SITE_CSS=$(printf '%s' "$LOGIN_HTML" >/dev/null; curl -sS "$BASE/admin/login.php" | sed -n 's/.*href="\(\/admin\/assets\/[^"]*\.css\)".*/\1/p' | head -1)
if [ -n "$SITE_CSS" ]; then
  CSS_MIME=$(curl -sS -o /dev/null -w '%{content_type}' "$BASE$SITE_CSS")
  case "$CSS_MIME" in text/css*) echo "ok: admin CSS MIME ($SITE_CSS)" ;; *) echo "HATA: admin CSS MIME $CSS_MIME ($SITE_CSS)"; FAIL=1 ;; esac
fi

if [ -n "${PANEL_TEST_USER:-}" ] && [ -n "${PANEL_TEST_PASS:-}" ]; then
  AUTH_BODY=$(php -r 'echo json_encode(["username" => getenv("PANEL_TEST_USER"), "password" => getenv("PANEL_TEST_PASS")]);')
  LOGIN=$(curl -sS -c "$COOKIE_FILE" -X POST "$BASE/admin/api/auth_login.php" -H 'Content-Type: application/json' -d "$AUTH_BODY")
  echo "$LOGIN" | grep -q '"ok":true' && echo "ok: login" || { echo "HATA: login"; FAIL=1; }
  curl -sS -b "$COOKIE_FILE" "$BASE/admin/api/posts_list.php" | grep -q '"ok":true' && echo "ok: posts_list" || { echo "HATA: posts_list"; FAIL=1; }
  curl -sS -b "$COOKIE_FILE" "$BASE/admin/" -o /dev/null -w '%{http_code}' | grep -q '200' && echo "ok: yeni panel" || { echo "HATA: yeni panel"; FAIL=1; }
  curl -sS -b "$COOKIE_FILE" "$BASE/admin/index.php" -o /dev/null -w '%{http_code}' | grep -q '200' && echo "ok: login hedefi" || { echo "HATA: login hedefi"; FAIL=1; }
else
  echo "bilgi: kimlikli test atlandi (PANEL_TEST_USER/PANEL_TEST_PASS verilmedi)"
fi

[ "$FAIL" -eq 0 ] && echo "SMOKE OK" || { echo "SMOKE HATA"; exit 1; }
