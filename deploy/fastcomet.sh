#!/usr/bin/env bash
# Deploys Barind Post to FastComet cPanel hosting over SSH. Runs on your computer;
# the server needs no Composer or Git.
#
#   deploy/fastcomet.sh --find       list the account's domains and folders (changes nothing)
#   deploy/fastcomet.sh --check      show which files a deploy would change (changes nothing)
#   deploy/fastcomet.sh              back up, upload, migrate, clear the cache, check the site
#   deploy/fastcomet.sh --rollback   put back the code from the latest backup (not the database)
#   options: --yes (don't ask)  --no-migrate  --no-cron
#
# Deploys the last commit (HEAD), never uncommitted changes. Never touches the server's
# uploads, sessions or logs; in .env it only adds visitors.hashKey when that is missing.
# Settings: deploy/fastcomet.env (see fastcomet.env.example).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CONFIG="${DEPLOY_CONFIG:-$ROOT/deploy/fastcomet.env}"
# shellcheck disable=SC1090
if [ -f "$CONFIG" ]; then . "$CONFIG"; fi

MODE=deploy; ASSUME_YES=0; DO_MIGRATE=1; DO_CRON=1
for arg in "$@"; do
  case "$arg" in
    --find) MODE=find ;;
    --check) MODE=check ;;
    --rollback) MODE=rollback ;;
    --yes) ASSUME_YES=1 ;;
    --no-migrate) DO_MIGRATE=0 ;;
    --no-cron) DO_CRON=0 ;;
    *) echo "Unknown option: $arg" >&2; exit 2 ;;
  esac
done

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
die() { printf '\033[31m%s\033[0m\n' "$*" >&2; exit 1; }
confirm() {
  [ "$ASSUME_YES" = 1 ] && return
  printf '%s [y/N] ' "$1"; read -r answer
  case "$answer" in y|Y) ;; *) die "Stopped. Nothing was changed." ;; esac
}

: "${FASTCOMET_HOST:?Set FASTCOMET_HOST in deploy/fastcomet.env}"
: "${FASTCOMET_USER:?Set FASTCOMET_USER in deploy/fastcomet.env}"
APP_DIR="${APP_DIR:-}"
SITE_URL="${SITE_URL:-https://www.barindpost.com}"; SITE_URL="${SITE_URL%/}"
REMOTE_PHP="${REMOTE_PHP:-php}"
TARGET="$FASTCOMET_USER@$FASTCOMET_HOST"
if [ "$MODE" != find ]; then
  [ -n "$APP_DIR" ] || die "Set APP_DIR in deploy/fastcomet.env. Run deploy/fastcomet.sh --find to see the folders."
  case "/$APP_DIR/" in *[!A-Za-z0-9._/-]*|*/../*|//*) die "APP_DIR must be a plain folder path relative to the home folder." ;; esac
fi

for tool in git rsync ssh curl composer; do
  command -v "$tool" >/dev/null || die "$tool is needed on this computer."
done

# One SSH connection for every step, so the key's passphrase is asked for once.
# Short path: a Unix socket path must stay under 104 bytes.
SSH_CONTROL="$(mktemp -d /tmp/barind-ssh.XXXXXX)"
SSH_OPTS="-p ${FASTCOMET_PORT:-22} -o ServerAliveInterval=30 -o ConnectTimeout=20 -o ControlMaster=auto -o ControlPath=$SSH_CONTROL/%C -o ControlPersist=120"
BUILD=""
# shellcheck disable=SC2086
trap 'ssh $SSH_OPTS -O exit "$TARGET" >/dev/null 2>&1 || true; rm -rf "$SSH_CONTROL" ${BUILD:+"$BUILD"}' EXIT
if [ -n "${FASTCOMET_SSH_KEY:-}" ]; then
  KEY="${FASTCOMET_SSH_KEY/#\~/$HOME}"
  case "$KEY" in /*) ;; *) KEY="$ROOT/$KEY" ;; esac
  [ -f "$KEY" ] || die "SSH key not found: $KEY"
  case "$KEY" in *" "*) die "The SSH key path must not contain spaces." ;; esac
  SSH_OPTS="$SSH_OPTS -i $KEY -o IdentitiesOnly=yes"
fi
# shellcheck disable=SC2086
remote() { ssh $SSH_OPTS "$TARGET" "$@"; }
# Runs the script on stdin in the site's folder, with $PHP set.
remote_script() { remote "APP_DIR='$APP_DIR' PHP='$REMOTE_PHP' bash -s"; }
# --checksum: a fresh git export has new timestamps, so compare contents instead.
sync_to() { rsync -rlpz --checksum -e "ssh $SSH_OPTS" "$@"; }

step "Connecting to $TARGET"
remote true || die "Can't connect. Check the key and its passphrase, and that SSH is enabled for this account."

if [ "$MODE" = find ]; then
  step "Domains and their folders"
  remote "bash -s" <<'REMOTE'
uapi DomainInfo domains_data --output=json 2>/dev/null | tr ',{' '\n\n' | grep -E '"(domain|documentroot)"' \
  || echo "(cPanel's uapi gave no list)"
echo; echo "Folders that hold Barind Post:"
find "$HOME" -maxdepth 5 -path '*/app/Config/SiteInfo.php' 2>/dev/null | sed "s#^$HOME/##; s#/app/Config/SiteInfo.php##"
REMOTE
  echo; echo "Put the barindpost.com folder in APP_DIR in deploy/fastcomet.env."
  exit 0
fi

# Other sites share this account: refuse any folder that is not this one.
remote_script <<'REMOTE' || die "Stopped. Nothing was changed."
cd "$HOME/$APP_DIR" 2>/dev/null || { echo "~/$APP_DIR does not exist."; exit 1; }
[ -f app/Config/SiteInfo.php ] && [ -f index.php ] || { echo "~/$APP_DIR does not hold Barind Post."; exit 1; }
grep -Eq '^[[:space:]]*app\.baseURL[[:space:]]*=.*barindpost\.com' .env 2>/dev/null || { echo "~/$APP_DIR/.env is missing or is not barindpost.com's."; exit 1; }
grep -Eq '^[[:space:]]*CI_ENVIRONMENT[[:space:]]*=[[:space:]]*.?production' .env || { echo "Set CI_ENVIRONMENT = production in ~/$APP_DIR/.env first."; exit 1; }
$PHP -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' || { echo "The server's command line PHP is older than 8.1: set REMOTE_PHP."; exit 1; }
missing="$($PHP -r 'echo implode(" ", array_diff(["intl","mbstring","mysqli","curl","gd","json","zlib"], array_map("strtolower", get_loaded_extensions())));')"
[ -z "$missing" ] || { echo "Command line PHP lacks: $missing"; exit 1; }
REMOTE

check_site() {
  step "Checking $SITE_URL"
  local failed=0 article body code
  for path in / /sitemap.xml /news-sitemap.xml /robots.txt /search?q=test /login; do
    code="$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$SITE_URL$path" || true)"
    if [ "$code" = 200 ]; then echo "  OK    $path"; else echo "  FAIL  $path answered HTTP $code"; failed=1; fi
  done
  # No `| head`: it would close the pipe early and trip pipefail.
  article="$(curl -s -m 30 "$SITE_URL/sitemap.xml" | sed -n 's#.*<loc>\(.*/news/[^<]*\)</loc>.*#\1#p' | sed -n 1p || true)"
  body="$([ -z "$article" ] || curl -s -m 30 "$article" || true)"
  case "$body" in
    *'"NewsArticle"'*) echo "  OK    an article, with its structured data" ;;
    *) echo "  FAIL  the newest article (${article:-none found}) is missing or has no structured data"; failed=1 ;;
  esac
  code="$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$SITE_URL/.env" || true)"
  if [ "$code" = 200 ]; then echo "  FAIL  /.env is readable from the web!"; failed=1; else echo "  OK    /.env is not readable"; fi
  return "$failed"
}

if [ "$MODE" = rollback ]; then
  remote_script <<'REMOTE' || die "No backup to restore."
ls -1t "$HOME"/deploy-backups/barind-post/code-*.tar.gz 2>/dev/null | sed -n 1p | grep .
REMOTE
  confirm "Replace the live code with this backup? The database is not changed."
  remote_script <<'REMOTE'
set -euo pipefail
backup="$(ls -1t "$HOME"/deploy-backups/barind-post/code-*.tar.gz | sed -n 1p)"
cd "$HOME/$APP_DIR"
rm -rf .rollback && mkdir .rollback
tar -xzf "$backup" -C .rollback
for d in app vendor; do
  [ -d ".rollback/$d" ] || continue
  if [ -d "$d" ]; then mv "$d" ".rollback/$d.old"; fi
  mv ".rollback/$d" "$d"
done
for f in index.php .htaccess spark; do if [ -f ".rollback/$f" ]; then cp -p ".rollback/$f" "$f"; fi; done
if [ -d .rollback/public ]; then cp -Rp .rollback/public/. public/; fi
rm -rf .rollback
$PHP spark cache:clear || true
REMOTE
  check_site || echo "An older version may not pass every check above (structured data was added later)."
  exit 0
fi

COMMIT="$(git -C "$ROOT" rev-parse --short HEAD)"
if [ -n "$(git -C "$ROOT" status --porcelain)" ]; then
  echo "Note: uncommitted changes are NOT deployed; this uses the last commit, $COMMIT."
fi

step "Building $COMMIT"
BUILD="$(mktemp -d)"
git -C "$ROOT" archive HEAD app public writable index.php .htaccess spark composer.json composer.lock | tar -x -C "$BUILD"
# Only this computer's PHP version is ignored; the lock file decides the packages.
composer install --working-dir="$BUILD" --no-dev --optimize-autoloader --no-interaction --prefer-dist --ignore-platform-req=php --quiet
# Keep the PHP version block cPanel writes into .htaccess.
remote_script <<'REMOTE' > "$BUILD/.php-handler"
sed -n '/# php -- BEGIN cPanel-generated handler/,/# php -- END cPanel-generated handler/p' "$HOME/$APP_DIR/.htaccess" 2>/dev/null || true
REMOTE
if [ -s "$BUILD/.php-handler" ]; then { echo; cat "$BUILD/.php-handler"; } >> "$BUILD/.htaccess"; fi

DEST="$TARGET:$APP_DIR"
# $1 is empty or --dry-run. Libraries first, then the code that uses them.
# Files are deleted only inside app/ and vendor/, never in the site's own folder.
upload() {
  sync_to ${1:+"$1"} -v --delete --exclude=error_log "$BUILD/vendor/" "$DEST/vendor/"
  sync_to ${1:+"$1"} -v --exclude=/uploads/ --exclude=error_log "$BUILD/public/" "$DEST/public/"
  sync_to ${1:+"$1"} -v --delete --exclude=error_log "$BUILD/app/" "$DEST/app/"
  sync_to ${1:+"$1"} -v "$BUILD/index.php" "$BUILD/.htaccess" "$BUILD/spark" "$DEST/"
}

step "Files that differ from the server"
upload --dry-run > "$BUILD/.changes"
CHANGES="$(sed 's#^\./##' "$BUILD/.changes" | grep -Ev '/$|^$|^(sending|building|sent|total|Transfer|created|Skip)' || true)"
if [ -z "$CHANGES" ]; then echo "  none"; else
  printf '%s\n' "$CHANGES" | sed -n '1,80s/^/  /p'
  echo "  ($(printf '%s\n' "$CHANGES" | wc -l | tr -d ' ') files; the first 80 are listed)"
fi
if [ "$MODE" = check ]; then echo; echo "Nothing was changed."; exit 0; fi

confirm "Deploy $COMMIT to $SITE_URL (~/$APP_DIR)?"

step "Backing up the live code and database"
remote_script <<'REMOTE' || die "The backup failed, so nothing was deployed."
set -euo pipefail
umask 077
dir="$HOME/deploy-backups/barind-post"; stamp="$(date +%Y%m%d-%H%M%S)"
mkdir -p "$dir"
cd "$HOME/$APP_DIR"
items=(); for i in app vendor public index.php .htaccess spark .env; do if [ -e "$i" ]; then items+=("$i"); fi; done
tar -czf "$dir/code-$stamp.tar.gz.part" --exclude=public/uploads "${items[@]}"
mv "$dir/code-$stamp.tar.gz.part" "$dir/code-$stamp.tar.gz"

# The password goes through a private file, never the command line.
cnf="$(mktemp)"; trap 'rm -f "$cnf"' EXIT
db="$($PHP -r '
  $v = [];
  foreach (file(".env") as $l) {
    if (preg_match("/^\s*database\.default\.(\w+)\s*=\s*(.*?)\s*$/", $l, $m)) { $v[$m[1]] = preg_match("/^([\"\x27])(.*)\\1/", $m[2], $q) ? $q[2] : preg_replace("/\s+#.*$/", "", $m[2]); }
  }
  $q = fn ($s) => "\"" . addcslashes((string) $s, "\\\"") . "\"";
  file_put_contents($argv[1], "[client]\nhost=" . $q($v["hostname"] ?? "localhost") . "\nport=" . (int) ($v["port"] ?? 3306) . "\nuser=" . $q($v["username"] ?? "") . "\npassword=" . $q($v["password"] ?? "") . "\n");
  echo $v["database"] ?? "";
' "$cnf")"
[ -n "$db" ] || { echo "No database.default.database in .env"; exit 1; }
dump="$(command -v mysqldump || command -v mariadb-dump)" || { echo "mysqldump is not available"; exit 1; }
"$dump" --defaults-extra-file="$cnf" --single-transaction --quick --no-tablespaces "$db" | gzip > "$dir/db-$stamp.sql.gz.part"
mv "$dir/db-$stamp.sql.gz.part" "$dir/db-$stamp.sql.gz"
# Keep the five newest of each.
for kind in code db; do ls -1t "$dir/$kind-"*.gz | sed '1,5d' | while IFS= read -r old; do rm -f "$old"; done; done
ls -lh "$dir" | grep "$stamp"
REMOTE

step "Uploading"
upload "" > /dev/null
# New empty folders and their guards only; existing files here are never touched.
sync_to --ignore-existing "$BUILD/writable/" "$DEST/writable/"
if [ -d "$BUILD/public/uploads" ]; then sync_to --ignore-existing "$BUILD/public/uploads/" "$DEST/public/uploads/"; fi

FAILED=0
step "Settings, database and cache"
remote "APP_DIR='$APP_DIR' PHP='$REMOTE_PHP' DO_MIGRATE=$DO_MIGRATE DO_CRON=$DO_CRON bash -s" <<'REMOTE' || FAILED=1
set -euo pipefail
cd "$HOME/$APP_DIR"
status=0
if ! grep -Eq '^[[:space:]]*visitors\.hashKey[[:space:]]*=[[:space:]]*[^[:space:]]' .env; then
  key="$($PHP -r 'echo bin2hex(random_bytes(32));')"
  printf '\n# Readers'"'"' IPs are stored as a hash made with this secret (added by deploy)\nvisitors.hashKey = %s\n' "$key" >> .env
  echo "Added visitors.hashKey to .env."
fi
if [ "$DO_MIGRATE" = 1 ]; then
  # spark reports a failed migration in its output, not in its exit code.
  out="$($PHP spark migrate --no-header 2>&1)" || status=1
  printf '%s\n' "$out"
  if printf '%s' "$out" | grep -Eqi 'exception|error|unable to'; then status=1; fi
  [ "$status" = 0 ] || echo "The database update FAILED. The site keeps working without it; see DATABASE_UPDATES.md."
fi
if [ ! -f writable/geo/country.mmdb ]; then
  $PHP spark geo:update --no-header || echo "Country file not downloaded; views are counted without a country for now."
fi
if [ "$DO_CRON" = 1 ]; then
  php_bin="$(command -v "$PHP")"
  { crontab -l 2>/dev/null | grep -v '# barind-post-cron' || true
    echo "30 4 3 * * cd $HOME/$APP_DIR && $php_bin spark geo:update >> writable/logs/cron.log 2>&1 # barind-post-cron"
  } | crontab -
  crontab -l | grep '# barind-post-cron'
fi
$PHP spark cache:clear --no-header
exit "$status"
REMOTE

check_site || FAILED=1
if [ "$FAILED" = 1 ]; then
  die "Deployed $COMMIT, but something above failed. Server log: ~/$APP_DIR/writable/logs/. To undo: deploy/fastcomet.sh --rollback"
fi
step "Deployed $COMMIT"
