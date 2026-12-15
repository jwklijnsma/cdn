#!/usr/bin/env bash
# End-to-end test of the whole CDN on one machine: the panel, a real PowerDNS, a real edge
# node and an origin (deploy/docker-compose.yml). Everything is driven the way a person
# would: through the panel's forms, then checked from the outside with dig and curl.
#
#   tests/e2e/run.sh          run the test (expects the images tagged :e2e, see docker.yml;
#                             locally: CDN_E2E_BUILD=1 tests/e2e/run.sh builds them first)
#   tests/e2e/run.sh logs     show the container logs
#   tests/e2e/run.sh down     remove the containers and volumes
set -euo pipefail
cd "$(dirname "$0")/../.."

export CDN_VERSION=e2e
export CDN_ADMIN_EMAIL=admin@example.com
export CDN_ADMIN_PASSWORD=e2e-test-password-123
export CDN_PDNS_API_KEY=e2e-api-key-0123456789abcdef
export CDN_PANEL_PORT=8080 CDN_DNS_PORT=5300 CDN_EDGE_PORT=8081
export CDN_EDGE_TOKEN="${CDN_EDGE_TOKEN:-}"
COMPOSE=(docker compose -f deploy/docker-compose.yml -f tests/e2e/compose.e2e.yml --profile edge)

PANEL=http://127.0.0.1:8080
EDGE=http://127.0.0.1:8081
EDGE_IP=172.30.53.10      # the edge container
DEAD_IP=172.30.53.99      # a node that does not exist: DNS must leave it out
ORIGIN_IP=172.30.53.20    # the origin container (listens on 8080)

case "${1:-}" in
  logs) "${COMPOSE[@]}" logs --no-color --tail 150; exit 0 ;;
  down) "${COMPOSE[@]}" down --volumes --remove-orphans; exit 0 ;;
esac

TMP="$(mktemp -d)"
JAR="$TMP/cookies"
PAGE="$TMP/page.html"

step() { printf '\n== %s\n' "$*"; }
fail() { printf 'FAILED: %s\n' "$*" >&2; exit 1; }

# wait_for SECONDS DESCRIPTION COMMAND...: repeats the command until it succeeds.
wait_for() {
  local seconds=$1 what=$2
  shift 2
  for _ in $(seq "$seconds"); do
    if "$@" >/dev/null 2>&1; then return 0; fi
    sleep 1
  done
  fail "timed out after ${seconds}s waiting for: $what"
}

# --- the panel, used like a browser -------------------------------------------------------
csrf() { curl -fsS -b "$JAR" -c "$JAR" "$PANEL$1" | grep -o 'name="_token" value="[^"]*"' | head -n1 | cut -d'"' -f4; }

# submit METHOD FORM_PAGE ACTION [curl --data-urlencode arguments]
# Posts a form, follows the redirect and fails on any error or warning the panel shows.
submit() {
  local method=$1 form=$2 action=$3 token result code target
  shift 3
  token="$(csrf "$form")"
  [ -n "$token" ] || fail "no form on $form"
  result="$(curl -sS -o /dev/null -w '%{http_code} %{redirect_url}' -b "$JAR" -c "$JAR" -X POST "$PANEL$action" \
    --data-urlencode "_token=$token" --data-urlencode "_method=$method" "$@")"
  code="${result%% *}"
  target="${result#* }"
  [ "$code" = 302 ] || fail "$method $action answered HTTP $code"
  curl -fsS -b "$JAR" -c "$JAR" -o "$PAGE" "$target"
  if grep -q 'class="flash \(bad\|warn\)"' "$PAGE"; then
    grep -A4 'class="flash \(bad\|warn\)"' "$PAGE" | sed 's/<[^>]*>//g' >&2
    fail "$method $action was refused"
  fi
}

# --- DNS and the edge, seen from outside --------------------------------------------------
lookup() { dig +short +norecurse +time=2 +tries=1 -p "$CDN_DNS_PORT" @127.0.0.1 "$@" | sort | paste -sd' ' -; }
answers() { [ "$(lookup "$1" "$2")" = "$3" ]; }
fetch() { curl -fsS --max-time 5 -H "Host: $1" "$EDGE/${2:-}"; }
cache_status() { curl -sS --max-time 5 -o /dev/null -D - -H "Host: $1" "$EDGE/" | tr -d '\r' | awk 'tolower($1) == "x-cache:" { print $2 }'; }
cache_is() { [ "$(cache_status "$1")" = "$2" ]; }
serves_origin() { fetch "$1" | grep -q 'demo origin'; }

# ------------------------------------------------------------------------------------------
step "Start the panel and PowerDNS"
"${COMPOSE[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true
if [ "${CDN_E2E_BUILD:-0}" = 1 ]; then "${COMPOSE[@]}" build control edge; fi
"${COMPOSE[@]}" up -d --no-build control scheduler powerdns
wait_for 120 "the panel to answer on $PANEL/up" curl -fsS "$PANEL/up"

step "The panel is closed to guests and sends its security headers"
[ "$(curl -s -o /dev/null -w '%{redirect_url}' "$PANEL/")" = "$PANEL/login" ] || fail "/ does not redirect to /login"
curl -fsS -D - -o /dev/null "$PANEL/login" | tr -d '\r' | grep -qi '^x-frame-options: DENY' || fail "no X-Frame-Options header"
[ "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$PANEL/api/edge/v1/sync")" = 401 ] || fail "the edge API answers without a token"
[ "$("${COMPOSE[@]}" exec -T control id -u)" = 1000 ] || fail "the panel runs as root"

step "Sign in as the first administrator"
submit POST /login /login --data-urlencode "email=$CDN_ADMIN_EMAIL" --data-urlencode "password=$CDN_ADMIN_PASSWORD"
grep -q 'Websites' "$PAGE" || fail "not signed in"

step "Add a provider and two edge nodes (one of them does not exist)"
submit POST /providers/create /providers --data-urlencode 'name=E2E cloud' --data-urlencode 'kind=vm'
submit POST /nodes/create /nodes --data-urlencode 'provider_id=1' --data-urlencode 'name=edge-1' --data-urlencode "ipv4=$EDGE_IP" \
  --data-urlencode 'weight=100' --data-urlencode 'priority=1' --data-urlencode 'state=active'
CDN_EDGE_TOKEN="$(grep -o 'cdn_[0-9a-f]\{64\}' "$PAGE" | head -n1)"
[ -n "$CDN_EDGE_TOKEN" ] || fail "the panel did not show a node token"
export CDN_EDGE_TOKEN
submit POST /nodes/create /nodes --data-urlencode 'provider_id=1' --data-urlencode 'name=dead-1' --data-urlencode "ipv4=$DEAD_IP" \
  --data-urlencode 'weight=1' --data-urlencode 'priority=2' --data-urlencode 'state=active'

step "Start the edge node with its token, and the origin"
"${COMPOSE[@]}" up -d --no-build edge origin
wait_for 60 "the edge node to answer its health check" curl -fsS "$EDGE/.cdn/health"
[ "$("${COMPOSE[@]}" exec -T edge id -u)" = 101 ] || fail "the edge runs as root"

step "Add a website with proxied and plain records"
submit POST /sites/create /sites --data-urlencode 'domain=e2e.example'
submit PUT /sites/1/tls /sites/1/tls --data-urlencode 'origin_scheme=http' --data-urlencode 'origin_port=8080'
submit POST /sites/1/dns /sites/1/dns --data-urlencode 'name=www' --data-urlencode 'type=A' --data-urlencode "content=$ORIGIN_IP" \
  --data-urlencode 'ttl=300' --data-urlencode 'proxied=1'
submit POST /sites/1/dns /sites/1/dns --data-urlencode 'name=app' --data-urlencode 'type=CNAME' --data-urlencode 'content=origin' \
  --data-urlencode 'ttl=300' --data-urlencode 'proxied=1'
submit POST /sites/1/dns /sites/1/dns --data-urlencode 'name=direct' --data-urlencode 'type=A' --data-urlencode 'content=198.51.100.7' --data-urlencode 'ttl=300'
submit POST /sites/1/dns /sites/1/dns --data-urlencode 'name=@' --data-urlencode 'type=MX' --data-urlencode 'content=mail.e2e.example' \
  --data-urlencode 'ttl=3600' --data-urlencode 'priority=10'
submit POST /sites/1/dns /sites/1/dns --data-urlencode 'name=@' --data-urlencode 'type=TXT' --data-urlencode 'content=v=spf1 -all' --data-urlencode 'ttl=3600'

step "PowerDNS serves the zone"
has_zone() { [ -n "$(lookup e2e.example SOA)" ]; }
wait_for 30 "the SOA record" has_zone
answers e2e.example NS 'ns1.example.net. ns2.example.net.' || fail "NS: $(lookup e2e.example NS)"
answers e2e.example MX '10 mail.e2e.example.' || fail "MX: $(lookup e2e.example MX)"
answers e2e.example TXT '"v=spf1 -all"' || fail "TXT: $(lookup e2e.example TXT)"
answers direct.e2e.example A '198.51.100.7' || fail "plain A: $(lookup direct.e2e.example A)"

step "The edge node serves the proxied names from the origin and caches"
wait_for 90 "www.e2e.example through the edge" serves_origin www.e2e.example
wait_for 30 "app.e2e.example (host name origin) through the edge" serves_origin app.e2e.example
wait_for 20 "a cache hit" cache_is www.e2e.example HIT
if fetch unknown.e2e.example >/dev/null 2>&1; then fail "the edge answers for a name it does not serve"; fi
if fetch direct.e2e.example >/dev/null 2>&1; then fail "the edge answers for a DNS-only name"; fi

step "Load balancing: only the node that passes the health check is handed out"
wait_for 120 "www to resolve to the healthy node only (all nodes)" answers www.e2e.example A "$EDGE_IP"
wait_for 30 "app to resolve to the healthy node only" answers app.e2e.example A "$EDGE_IP"
for policy in failover weighted; do
  submit PUT /sites/1/traffic /sites/1/traffic --data-urlencode "steering=$policy" --data-urlencode 'proxied_ttl=10'
  # twice, a few seconds apart: the answer has to stay right once PowerDNS' caches have turned over
  wait_for 90 "www with $policy steering" answers www.e2e.example A "$EDGE_IP"
  sleep 12
  answers www.e2e.example A "$EDGE_IP" || fail "$policy steering: $(lookup www.e2e.example A)"
done

step "The panel sees the node online with the current configuration"
curl -fsS -b "$JAR" "$PANEL/nodes/1" -o "$PAGE"
grep -q 'Online' "$PAGE" || fail "edge-1 is not shown as online"

step "Purge one URL, then everything"
wait_for 20 "a cache hit before the purge" cache_is www.e2e.example HIT
submit POST /sites/1/caching /sites/1/caching/purge --data-urlencode 'kind=urls' --data-urlencode 'urls=http://www.e2e.example/'
wait_for 60 "a cache miss after purging the URL" cache_is www.e2e.example MISS
wait_for 20 "a cache hit again" cache_is www.e2e.example HIT
submit POST /sites/1/caching /sites/1/caching/purge --data-urlencode 'kind=all'
wait_for 60 "a cache miss after purging everything" cache_is www.e2e.example MISS

step "Upload a certificate: the edge answers over HTTPS"
openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 2 -subj '/CN=www.e2e.example' \
  -addext 'subjectAltName=DNS:www.e2e.example' -keyout "$TMP/key.pem" -out "$TMP/cert.pem" 2>/dev/null
submit POST /sites/1/tls /sites/1/tls --data-urlencode 'label=e2e' --data-urlencode "cert_pem@$TMP/cert.pem" --data-urlencode "key_pem@$TMP/key.pem"
https_works() { curl -fsS -k --max-time 5 --resolve www.e2e.example:8443:127.0.0.1 https://www.e2e.example:8443/ | grep -q 'demo origin'; }
wait_for 60 "HTTPS on the edge" https_works
serves_origin app.e2e.example || fail "a name without certificate stopped working over HTTP"

step "A configuration nginx rejects is rolled back and reported"
# (nothing in the panel can produce one, so break a file nginx includes; the restart below repairs it)
"${COMPOSE[@]}" exec -T edge sh -c 'echo "broken" > /etc/nginx/cdn/cache.conf'
submit PUT /sites/1/caching /sites/1/caching --data-urlencode 'cache_enabled=1' --data-urlencode 'cache_ttl=120'
node_degraded() { curl -fsS -b "$JAR" "$PANEL/nodes/1" | grep -q 'Config error'; }
wait_for 60 "the panel to show the node's configuration error" node_degraded
serves_origin www.e2e.example || fail "the edge stopped serving after a rejected configuration"
"${COMPOSE[@]}" restart edge >/dev/null
wait_for 90 "the edge to recover after a restart" serves_origin www.e2e.example

step "Pause the website: DNS points at the origin, the edge stops serving it"
submit PUT /sites/1 /sites/1 --data-urlencode 'status=paused'
wait_for 90 "www to resolve to the origin" answers www.e2e.example A "$ORIGIN_IP"
edge_stopped() { ! fetch www.e2e.example; }
wait_for 60 "the edge to stop serving the paused website" edge_stopped

step "Delete the website: the zone is gone"
submit DELETE /sites/1 /sites/1 --data-urlencode 'confirm=e2e.example'
zone_gone() { [ -z "$(lookup e2e.example SOA)" ]; }
wait_for 30 "the zone to disappear" zone_gone

printf '\nAll end-to-end checks passed.\n'
