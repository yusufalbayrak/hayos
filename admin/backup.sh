#!/bin/sh
# Veritabani + storage/uploads yedegi. Kullanim: sh admin/backup.sh [hedef-klasor]
set -eu
ADMIN_DIR=$(CDPATH= cd -- "$(dirname "$0")" && pwd)
DEST=${1:-"$HOME/panel-yedekler"}
STAMP=$(date +%Y%m%d-%H%M%S)
OUT="$DEST/$STAMP"
OPT=$(mktemp "${TMPDIR:-/tmp}/panel-mysql.XXXXXX")
SUCCESS=0
cleanup() {
  rm -f "$OPT"
  if [ "$SUCCESS" -ne 1 ]; then
    rm -f "$OUT/db.sql" "$OUT/uploads.tgz"
    rmdir "$OUT" 2>/dev/null || true
  fi
}
trap cleanup EXIT INT TERM
umask 077
mkdir -p "$OUT"

php -r '
require $argv[1];
$c = panel_config();
if (!$c) { fwrite(STDERR, "yapilandirma yok\n"); exit(1); }
foreach (["db_host","db_user","db_pass"] as $k) {
  if (preg_match("/[\r\n]/", (string)$c[$k])) { fwrite(STDERR, "gecersiz yapilandirma\n"); exit(1); }
}
$q = static fn(string $v): string => "\"" . str_replace(["\\", "\""], ["\\\\", "\\\""], $v) . "\"";
$text = "[client]\nuser=" . $q((string)$c["db_user"]) . "\npassword=" . $q((string)$c["db_pass"]) . "\nhost=" . $q((string)$c["db_host"]) . "\n";
file_put_contents($argv[2], $text, LOCK_EX);
' "$ADMIN_DIR/lib/config-loader.php" "$OPT"
chmod 600 "$OPT"
DB=$(php -r 'require $argv[1]; $c=panel_config(); if (!$c) exit(1); echo $c["db_name"];' "$ADMIN_DIR/lib/config-loader.php")
mysqldump --defaults-extra-file="$OPT" --single-transaction --skip-lock-tables --no-tablespaces --set-gtid-purged=OFF --skip-masking-policies --triggers "$DB" > "$OUT/db.sql"
test -s "$OUT/db.sql"

ROOT_DIR=$(CDPATH= cd -- "$ADMIN_DIR/.." && pwd)
if [ -d "$ROOT_DIR/storage/uploads" ]; then
  tar -czf "$OUT/uploads.tgz" -C "$ROOT_DIR/storage" uploads
else
  tar -czf "$OUT/uploads.tgz" --files-from /dev/null
fi
gzip -t "$OUT/uploads.tgz"
SUCCESS=1
echo "yedek ok: $OUT"
