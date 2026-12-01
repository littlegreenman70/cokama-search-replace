#!/usr/bin/env bash
#
# Smoke the built plugin in WordPress with WP_CONTENT_DIR, WP_PLUGIN_DIR
# and uploads moved outside ABSPATH. Dry-run only: load the screen and run
# a preview job. Do not apply a replace.
#
# Usage:
#   bin/smoke-custom-layout.sh <wordpress-docker-image> <built-plugin-dir> [wp-core-dir]
#
set -euo pipefail

IMAGE="${1:?image}"
BUILD="$(cd "${2:?built plugin dir}" && pwd)"
CORE="${3:-}"
WPCLI_PHAR="${WPCLI_PHAR:-$(dirname "$0")/wp-cli.phar}"

NAME="cokama-sr-layout-$$"
NET="${NAME}-net"
DB="${NAME}-db"
WP="${NAME}-wp"
WORK="$(mktemp -d)"
FAILS=0
SLUG="cokama-search-replace"

pass() { echo "  PASS  $*"; }
fail() { echo "  FAIL  $*"; FAILS=$((FAILS + 1)); }

cleanup() {
	docker rm -f "$WP" "$DB" >/dev/null 2>&1 || true
	docker network rm "$NET" >/dev/null 2>&1 || true
	rm -rf "$WORK"
}
trap cleanup EXIT

wp() { docker exec -u www-data -w /var/www/html "$WP" php -d memory_limit=512M /usr/local/bin/wp "$@"; }

echo "== custom-layout $IMAGE"

docker network create "$NET" >/dev/null
docker run -d --name "$DB" --network "$NET" \
	-e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wp mariadb:10.11 >/dev/null

docker create --name "$WP" --network "$NET" \
	-e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root -e WORDPRESS_DB_NAME=wp \
	-e WORDPRESS_DEBUG=1 \
	-e WORDPRESS_CONFIG_EXTRA="define( 'WP_DEBUG_LOG', '/tmp/wp-debug.log' ); define( 'WP_DEBUG_DISPLAY', false ); define( 'WP_ENVIRONMENT_TYPE', 'production' ); define( 'AUTOMATIC_UPDATER_DISABLED', true ); define( 'WP_AUTO_UPDATE_CORE', false );" \
	"$IMAGE" >/dev/null
if [ -n "$CORE" ]; then
	docker cp "$CORE/." "$WP:/var/www/html/"
fi
docker start "$WP" >/dev/null
docker cp "$WPCLI_PHAR" "$WP:/usr/local/bin/wp"

for _ in $(seq 1 60); do
	if docker exec "$WP" test -f /var/www/html/wp-config.php && wp db check >/dev/null 2>&1; then
		break
	fi
	sleep 2
done
docker exec "$WP" chown -R www-data:www-data /var/www/html

PHPV="$(docker exec "$WP" php -r 'echo PHP_VERSION;')"
wp core install --url=http://localhost --title=Smoke --admin_user=smokeadmin --admin_password=smoke-pass-123 \
	--admin_email=smoke@example.com --skip-email >/dev/null
echo "   WordPress $(wp core version), PHP $PHPV"

docker exec "$WP" bash -s <<'EOS'
set -euo pipefail
mkdir -p /var/www/content /var/www/plugins /var/www/uploads
cp -a /var/www/html/wp-content/. /var/www/content/
if [ -d /var/www/content/plugins ]; then
	find /var/www/content/plugins -mindepth 1 -maxdepth 1 -exec mv {} /var/www/plugins/ \;
	rm -rf /var/www/content/plugins
fi
mkdir -p /var/www/content/plugins
if [ -d /var/www/content/uploads ]; then
	find /var/www/content/uploads -mindepth 1 -maxdepth 1 -exec mv {} /var/www/uploads/ \; || true
	rm -rf /var/www/content/uploads
fi
mkdir -p /var/www/uploads /var/www/content/themes
chown -R www-data:www-data /var/www/content /var/www/plugins /var/www/uploads
EOS

wp config set WP_CONTENT_DIR /var/www/content --type=constant >/dev/null
wp config set WP_CONTENT_URL http://localhost/content --type=constant >/dev/null
wp config set WP_PLUGIN_DIR /var/www/plugins --type=constant >/dev/null
wp config set WP_PLUGIN_URL http://localhost/plugins --type=constant >/dev/null
wp option update upload_path /var/www/uploads >/dev/null
wp option update upload_url_path http://localhost/uploads >/dev/null

docker exec "$WP" bash -s <<'EOS'
set -euo pipefail
rm -rf /var/www/html/wp-content
cat > /etc/apache2/conf-available/custom-layout.conf <<'CONF'
Alias /content /var/www/content
Alias /plugins /var/www/plugins
Alias /uploads /var/www/uploads
<Directory /var/www/content>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
<Directory /var/www/plugins>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
<Directory /var/www/uploads>
	Options FollowSymLinks
	AllowOverride All
	Require all granted
</Directory>
CONF
a2enmod alias >/dev/null
a2enconf custom-layout >/dev/null
apache2ctl graceful >/dev/null 2>&1 || apachectl graceful >/dev/null 2>&1 || true
mkdir -p /var/www/content/upgrade /var/www/plugins /var/www/uploads
chown -R www-data:www-data /var/www/content /var/www/plugins /var/www/uploads
EOS

( cd "$(dirname "$BUILD")" && python3 -m zipfile -c "$WORK/${SLUG}.zip" "$(basename "$BUILD")" )
docker cp "$WORK/${SLUG}.zip" "$WP:/tmp/${SLUG}.zip"
docker exec "$WP" php -r '
$zip = new ZipArchive();
if (true !== $zip->open("/tmp/'"$SLUG"'.zip")) { fwrite(STDERR, "zip open failed\n"); exit(1); }
$zip->extractTo("/var/www/plugins");
$zip->close();
'
docker exec "$WP" bash -c "mkdir -p /var/www/content/upgrade /var/www/content/upgrade-temp-backup /var/www/uploads /var/www/plugins && chown -R www-data:www-data /var/www/plugins /var/www/content /var/www/uploads"
if wp plugin activate "$SLUG" >/dev/null; then
	pass "installs and activates from zip"
else
	fail "install/activate"
fi

IP="$(docker inspect -f "{{(index .NetworkSettings.Networks \"$NET\").IPAddress}}" "$WP")"
C=(curl -sS --resolve "localhost:80:$IP" -b "$WORK/jar" -c "$WORK/jar")
docker exec "$WP" rm -f /var/www/html/.maintenance
wp option delete auto_updater.lock >/dev/null 2>&1 || true
for _ in $(seq 1 30); do
	if [ "$("${C[@]}" -o /dev/null -w '%{http_code}' http://localhost/wp-login.php || true)" = "200" ]; then
		break
	fi
	sleep 1
done
"${C[@]}" -o /dev/null http://localhost/wp-login.php
"${C[@]}" -o /dev/null -d "log=smokeadmin&pwd=smoke-pass-123&testcookie=1&rememberme=forever&wp-submit=Log+In&redirect_to=http%3A%2F%2Flocalhost%2Fwp-admin%2F" http://localhost/wp-login.php
dash="$("${C[@]}" -o /dev/null -w '%{http_code}' -L http://localhost/wp-admin/)"
if [ "$dash" = "200" ]; then pass "wp-admin dashboard HTTP 200"; else fail "wp-admin dashboard HTTP $dash"; fi

code="$("${C[@]}" -o "$WORK/page.html" -w '%{http_code}' -L 'http://localhost/wp-admin/admin.php?page=cokama-search-replace')"
if [ "$code" = "200" ] && grep -q "Search" "$WORK/page.html"; then
	pass "renders search-replace screen"
else
	fail "admin screen (HTTP $code)"
fi

python3 - "$WORK/page.html" "$WORK/nonces.txt" <<'PY'
import re, sys
html = open(sys.argv[1], encoding='utf-8', errors='replace').read()
nonce = re.search(r'cokama_srAdmin\s*=\s*\{.*?"nonce":"([^"]+)"', html, re.S)
jobs = re.search(r'cokama_srAdmin\s*=\s*\{.*?"jobsNonce":"([^"]+)"', html, re.S)
open(sys.argv[2], 'w').write(
	(nonce.group(1) if nonce else '') + '\n' + (jobs.group(1) if jobs else '') + '\n'
)
PY
NONCE="$(sed -n '1p' "$WORK/nonces.txt")"
JOBS_NONCE="$(sed -n '2p' "$WORK/nonces.txt")"
TABLE="$(wp eval 'global $wpdb; echo $wpdb->options;')"

if [ -n "$NONCE" ] && [ -n "$JOBS_NONCE" ]; then
	prep_code="$("${C[@]}" -o "$WORK/prep.json" -w '%{http_code}' -X POST \
		--data-urlencode "action=cokama_sr_prepare" \
		--data-urlencode "nonce=$NONCE" \
		--data-urlencode "what=preview" \
		--data-urlencode "mode=plain" \
		--data-urlencode "search=CokamaSmokePreviewTokenNeverMatches" \
		--data-urlencode "replace=x" \
		--data-urlencode "tables[]=$TABLE" \
		"http://localhost/wp-admin/admin-ajax.php")"
	TOKEN="$(python3 - "$WORK/prep.json" <<'PY'
import json, sys
data = json.load(open(sys.argv[1], encoding='utf-8'))
print((data.get('data') or {}).get('token') or '')
PY
)"
	if [ "$prep_code" = "200" ] && [ -n "$TOKEN" ]; then
		pass "prepare preview"
	else
		fail "prepare preview (HTTP $prep_code) $(head -c 300 "$WORK/prep.json")"
	fi
	if [ -n "$TOKEN" ]; then
		start_code="$("${C[@]}" -o "$WORK/start.json" -w '%{http_code}' -X POST \
			--data-urlencode "action=cokama_sr_job_start" \
			--data-urlencode "nonce=$JOBS_NONCE" \
			--data-urlencode "job_id=search_replace" \
			--data-urlencode "params[token]=$TOKEN" \
			"http://localhost/wp-admin/admin-ajax.php")"
		done_job=0
		for _ in $(seq 1 200); do
			step_code="$("${C[@]}" -o "$WORK/step.json" -w '%{http_code}' -X POST \
				--data-urlencode "action=cokama_sr_job_step" \
				--data-urlencode "nonce=$JOBS_NONCE" \
				--data-urlencode "job_id=search_replace" \
				"http://localhost/wp-admin/admin-ajax.php")"
			if python3 - "$WORK/step.json" <<'PY'
import json, sys
try:
	data = json.load(open(sys.argv[1], encoding='utf-8'))
except Exception:
	sys.exit(2)
sys.exit(0 if data.get('success') and (data.get('data') or {}).get('done') else 1)
PY
			then
				done_job=1
				break
			fi
			if [ "$step_code" != "200" ]; then
				fail "preview step HTTP $step_code"
				break
			fi
		done
		if [ "$done_job" = "1" ]; then pass "preview job finished (no apply)"; else fail "preview job did not finish (start HTTP $start_code)"; fi
	fi
else
	fail "missing search-replace nonces"
fi

docker exec "$WP" sh -c 'cat /tmp/wp-debug.log 2>/dev/null || true' > "$WORK/debug.log"
if grep -E 'cokama-search-replace|cokama_sr' "$WORK/debug.log" > "$WORK/ours.log"; then
	fail "PHP notices from this plugin:"
	head -20 "$WORK/ours.log"
else
	pass "no PHP notices from this plugin"
fi

echo "   Result: $FAILS failure(s)"
exit "$FAILS"
