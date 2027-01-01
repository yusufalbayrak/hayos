#!/usr/bin/env bash
# HayOS backend testleri — tek komut.
#
# Kullanım:
#   ./tests/smoke.sh            # hepsini koş
#   ./tests/smoke.sh run        # sadece birim testleri
#   PHP=/yol/php ./tests/smoke.sh
#
# NE YAPAR
#   1) Atılır bir VT kurar (adı "smoke" içermeli — testler bunu şart koşar
#      ve "smoke|_ci" içermeyen VT ile KÖKÜNÜ YUTAR, casus grev yok).
#   2) PANEL_DB_* ortamını verir.
#   3) Test dosyalarını sırayla koşar, özet basar.
#
# DİKKAT: testler gerçek veritabanında DDL çalıştırır (CREATE TABLE,
# ALTER, DROP); hayos_smoke DIŞINDA bir VT adıyla ÇALIŞTIRMAYIN.
set -uo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$HERE/.." && pwd)"
DB_NAME="${HAYOS_SMOKE_DB:-hayos_smoke}"
DB_USER="${HAYOS_SMOKE_USER:-hayos_smoke}"
DB_PASS="${HAYOS_SMOKE_PASS:-smoke-parola}"
MYSQL_BIN="${MYSQL_BIN:-}"
HOST="${HAYOS_SMOKE_HOST:-127.0.0.1}"

# --- PHP ikilisi ------------------------------------------------------------
PHP="${PHP:-}"
if [[ -z "$PHP" ]]; then
  if command -v php >/dev/null 2>&1; then PHP="$(command -v php)"
  elif [[ -x "$HOME/hayos-local/php" ]]; then PHP="$HOME/hayos-local/php"
  else echo "PHP bulunamadı. PHP=/yol/php ./tests/smoke.sh şeklinde verin." >&2; exit 2; fi
fi

# --- mysql ikilisi ----------------------------------------------------------
if [[ -z "$MYSQL_BIN" ]]; then
  if command -v mysql >/dev/null 2>&1; then MYSQL_BIN="$(command -v mysql)"
  elif [[ -x "$HOME/hayos-local/mysql/bin/mysql" ]]; then MYSQL_BIN="$HOME/hayos-local/mysql/bin/mysql"
  else echo "mysql bulunamadı. VT'yi elle oluşturun: $DB_NAME + $DB_USER" >&2
       MYSQL_BIN=""; fi
fi

# --- atılır VT (yoksa kur) --------------------------------------------------
if [[ -n "$MYSQL_BIN" ]]; then
  # root şifresiz denemesi (yerel geliştirme); olmazsa kullanıcıdan sorun
  if "$MYSQL_BIN" --no-defaults -h "$HOST" -u root -e "SELECT 1" >/dev/null 2>&1; then
    "$MYSQL_BIN" --no-defaults -h "$HOST" -u root <<SQL >/dev/null 2>&1
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'$HOST' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'$HOST';
FLUSH PRIVILEGES;
SQL
    echo "  atılır VT hazır: $DB_NAME ($DB_USER)"
  else
    echo "  uyarı: root ile VT kurulamadı; $DB_NAME hazır varsayılıyor." >&2
  fi
fi

export PANEL_DB_HOST="$HOST"
export PANEL_DB_NAME="$DB_NAME"
export PANEL_DB_USER="$DB_USER"
export PANEL_DB_PASS="$DB_PASS"

echo "PHP: $PHP"
echo "VT : $DB_NAME@$HOST"
echo

declare -a TESTS=(run.php fresh-install-smoke.php publish-rollback-smoke.php
                  preview-isolation-check.php e2e-flows.php)
ONLY="${1:-all}"
pass=0; fail=0; failed=()

for t in "${TESTS[@]}"; do
  if [[ "$ONLY" != "all" && "$ONLY" != "$t" ]]; then continue; fi
  if [[ ! -f "$HERE/$t" ]]; then echo "  yok: $t"; continue; fi
  # fresh-install-smoke GERÇEKTEN temiz bir VT ister: onceki koşulardan kalan
  # şema varsa migrations=0 olur ve test zinciri doğrulamaz. Bu yüzden bu tek
  # testten önce VT sıfırlanır (yalnızca "smoke|_ci" adındayken — testler de
  # aynı kuralı uyguluyor).
  if [[ "$t" == "fresh-install-smoke.php" ]]; then
    if [[ "$DB_NAME" =~ (smoke|_ci)$ ]]; then
      "$MYSQL_BIN" --no-defaults -h "$HOST" -u "$DB_USER" -p"$DB_PASS" -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" >/dev/null 2>&1 \
        || echo "  (VT sıfırlanamadı, mevcut şema üzerinde koşuluyor)"
    else
      echo "  (güvenlik: $DB_NAME 'smoke' ile bitmiyor, sıfırlanmadı)"
    fi
  fi
  printf '%-28s ' "$t"
  out="$("$PHP" "$HERE/$t" 2>&1)"
  if [[ $? -eq 0 ]]; then
    printf '\033[32mGeçti\033[0m'
    summary="$(printf '%s' "$out" | grep -E 'geçti|ok;|TAMAM|E2E' | tail -1)"
    [[ -n "$summary" ]] && printf ' — %s' "$summary"
    printf '\n'
    pass=$((pass+1))
  else
    printf '\033[31mKALDI\033[0m\n'
    printf '%s\n' "$out" | tail -6 | sed 's/^/    /'
    fail=$((fail+1)); failed+=("$t")
  fi
done

echo
if [[ $fail -eq 0 ]]; then
  echo "Sonuç: $pass test geçti, kalan yok."
  exit 0
fi
echo "Sonuç: $pass geçti, $fail kaldı: ${failed[*]}"
exit 1
