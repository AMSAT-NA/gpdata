#!/bin/sh
# Checks the landing page's download chart against a running
# `docker compose up` stack: left out without counts, there with them.
# Writes traffic.json in the web container, so it won't run if there is one.
set -eu
cd "$(dirname "$0")/.."
B=${BASE_URL:-http://localhost:8080}
FILE=/var/lib/gpdata/traffic.json
web() { docker compose exec -T web "$@"; }
web test ! -e "$FILE" || { echo "$FILE exists in the web container; move it away first"; exit 1; }
trap 'web rm -f "$FILE"' EXIT
fail=0
has() { # yes|no text label
    if ! page=$(curl -sf "$B/"); then got="an HTTP error"
    elif printf '%s' "$page" | grep -qF "$2"; then got=yes; else got=no; fi
    if [ "$1" = "$got" ]; then echo "ok   $3"; else echo "FAIL $3: expected $1, got $got"; fail=1; fi
}
SECTION='<section id="migration">'

has no "$SECTION" "no chart without counts"

echo '{"days": {"2026-12-21": {"legacy": 30000, "orbdata": 0}, "2026-12-22": {"legacy": 26789, "orbdata": 1500}}}' \
    | web sh -c "cat > $FILE"
has yes "$SECTION" "chart with counts"
has yes '<tr><td>2026-12-22</td><td>1,500</td><td>26,800</td><td>5%</td></tr>' "the day's numbers are in the table"
has yes 'Counted through 2026-12-22' "says how far the counts go"
S=$(curl -s -o /dev/null -w '%{http_code}' "$B/traffic.json")
if [ "$S" = 404 ]; then echo "ok   the state file is not served"; else echo "FAIL /traffic.json: $S"; fail=1; fi

echo '{broken' | web sh -c "cat > $FILE"
has no "$SECTION" "no chart when the file is unreadable"
exit $fail
