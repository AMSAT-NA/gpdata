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
SECTION='<section id="statistics">'

has no "$SECTION" "no chart without counts"

FORMATS='<h3>GP and TLE formats</h3>'
echo '{"days": {"2026-12-21": {"legacy": 30000, "orbdata": 0}}}' | web sh -c "cat > $FILE"
has no "$FORMATS" "no format chart without counts by file"

echo '{"days": {"2026-12-21": {"legacy": 30000, "orbdata": 0}, "2026-12-22": {"legacy": 26789, "redirected": 123, "orbdata": 1500,
    "redirected_files": {"www.amsat.org/tle/current": 120, "www.amsat.org/tle/current/nasabare.txt": 3}, "files": {
    "www.amsat.org/tle/current/nasabare.txt": 26789, "orbdata.amsat.org/tle/current/nasabare.txt": 900,
    "orbdata.amsat.org/gpdata/AMSAT-GeneralPerturbations.tle": 300, "orbdata.amsat.org/gpdata/AMSAT-SatPC32.xml": 300}}}}' \
    | web sh -c "cat > $FILE"
# The 123 are the legacy server's own redirects, not to orbdata: ignored.
has yes "$SECTION" "chart with counts"
has yes 'data-tip="2026-12-22|Direct to orbdata.amsat.org: 1,500|Via legacy servers: 26,800|Moved: 5%"' "the day's numbers are on its bar"
has yes '<summary>Totals for 2026-12-21 to 2026-12-22</summary>' "the table names the chart's period"
has yes '<tr><td>Via legacy servers</td><td>56,800</td><td>28,400</td><td>97%</td></tr>' "totals for the period"
has yes 'data-tip="2026-12-22|GP: 300|TLE: 1,200|GP percentage of total: 20%"' "the day's formats are on its bar"
has yes 'using the new file names</div><div class="value">40%</div>' "share of the new file names"
has no 'legacy servers redirect to' "nothing about redirects before there are any"

# The legacy server redirects. orbdata's nasabare.txt is then nearly all
# redirected clients, and its JSON has a few.
echo '{"days": {"2026-12-22": {"legacy": 0, "redirected": 20000, "orbdata": 20500, "files": {
    "orbdata.amsat.org/tle/current/nasabare.txt": 19500, "orbdata.amsat.org/gpdata/current/daily-bulletin.json": 400,
    "orbdata.amsat.org/gpdata/AMSAT-SatPC32.xml": 200, "orbdata.amsat.org/gpdata/AMSAT-GeneralPerturbations.tle": 400},
    "redirected_files": {"www.amsat.org/tle/current/nasabare.txt": 19900, "newark192.amsat.org/gpdata/current/daily-bulletin.json": 100}}}}' \
    | web sh -c "cat > $FILE"
has yes '<tr><td>Via legacy servers</td><td>20,000</td><td>20,000</td><td>96%</td></tr>' "redirected downloads count as via legacy"
has yes '<tr><td>GP</td><td>500</td><td>500</td><td>56%</td></tr>' "formats of the direct downloads"
has yes 'using the new file names</div><div class="value">3%</div>' "share of the new file names, redirected downloads included"
S=$(curl -s -o /dev/null -w '%{http_code}' "$B/traffic.json")
if [ "$S" = 404 ]; then echo "ok   the state file is not served"; else echo "FAIL /traffic.json: $S"; fail=1; fi

echo '{broken' | web sh -c "cat > $FILE"
has no "$SECTION" "no chart when the file is unreadable"
exit $fail
