#!/bin/sh
# Smoke test against a running `docker compose up` stack (CI runs it; you
# can too). Checks that the site and bulletins work, that the pages which
# change data refuse visitors who aren't signed in, and that a signed-in
# admin can add a satellite.
set -eu
B=${BASE_URL:-http://localhost:8080}
JAR=$(mktemp)
fail=0
check() { # expected actual label
    if [ "$1" = "$2" ]; then echo "ok   $3"; else echo "FAIL $3: expected $1, got $2"; fail=1; fi
}
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }

# Public pages and bulletins
check 200 "$(code "$B/")" "home page"
if curl -s "$B/" | grep -q "AMSAT-GeneralPerturbations.json"; then echo "ok   home page lists the files"; else echo "FAIL home page lists no files"; fail=1; fi
if curl -s "$B/" | grep -q "GP Data Current"; then echo "ok   home page says the data is current"; else echo "FAIL home page doesn't say current"; fail=1; fi
check 302 "$(code "$B/gpdata/current/")" "bulletin directory redirects to the file list"
if curl -s -L "$B/database.php" | grep -q "AO-07"; then echo "ok   satellite list lists satellites"; else echo "FAIL satellite list lists no satellites"; fail=1; fi
LIST=$(curl -s -L "$B/database.php")
for x in tle json; do
    if echo "$LIST" | grep -q "/gpdata/AMSAT-GeneralPerturbations.$x'"; then echo "ok   satellite list links to the .$x file"; else echo "FAIL satellite list doesn't link to the .$x file"; fail=1; fi
done
for p in /gpdata/AMSAT-GeneralPerturbations.tle /gpdata/AMSAT-GeneralPerturbations.json \
         /gpdata/AMSAT-GeneralPerturbations.xml /gpdata/AMSAT-GeneralPerturbations.kvn \
         '/gpdata/AMSAT-SatPC32.xml?GROUP' \
         /tle/current/daily-bulletin.txt /tle/current/nasabare.txt \
         /tle/current/dailytle.txt /gpdata/current/daily-bulletin.json \
         /gpdata/current/daily-bulletin.xml /gpdata/current/daily-bulletin.kvn \
         /gpdata/current/daily-bulletinPC32.xml \
         /json-download.php /xml-download.php /kvn-download.php /plaintext-download.php; do
    check 200 "$(code "$B$p")" "GET $p"
done
# The new names carry the same content as the deprecated ones.
same() { # new old
    if [ "$(curl -sf "$B$1" | sha256sum)" = "$(curl -sf "$B$2" | sha256sum)" ]; then
        echo "ok   $1 matches $2"; else echo "FAIL $1 differs from $2"; fail=1; fi
}
same /gpdata/AMSAT-GeneralPerturbations.tle  /tle/current/dailytle.txt
same /gpdata/AMSAT-GeneralPerturbations.json /gpdata/current/daily-bulletin.json
same /gpdata/AMSAT-GeneralPerturbations.xml  /gpdata/current/daily-bulletin.xml
same /gpdata/AMSAT-GeneralPerturbations.kvn  /gpdata/current/daily-bulletin.kvn
same /gpdata/AMSAT-SatPC32.xml               /gpdata/current/daily-bulletinPC32.xml
# The legacy servers' addresses: the redirects from them keep the path.
for f in nasabare.txt dailytle.txt daily-bulletin.txt nasa.all amsat.pdb; do
    check 200 "$(code "$B/tle/current/$f")" "GET /tle/current/$f"
    same "/amsat/ftp/keps/current/$f" "/tle/current/$f"
done
same /tle/current/nasa.all      /tle/current/daily-bulletin.txt
same /tle/dailytle.txt          /tle/current/dailytle.txt
same /tle/daily-bulletin.txt    /tle/current/daily-bulletin.txt
check "text/plain" "$(curl -s -o /dev/null -w '%{content_type}' "$B/tle/current/nasa.all" | cut -d';' -f1)" "nasa.all is served as text"
if curl -s "$B/tle/current/amsat.pdb" | head -c 68 | tail -c 8 | grep -q "iTLEpSat"; then
    echo "ok   amsat.pdb is a Palm database"; else echo "FAIL amsat.pdb"; fail=1; fi
check "text/plain" "$(curl -s -o /dev/null -w '%{content_type}' "$B/gpdata/AMSAT-GeneralPerturbations.tle" | cut -d';' -f1)" "TLE file is served as text"
if curl -s "$B/gpdata/current/daily-bulletin.json" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert len(d) > 50, len(d)'; then
    echo "ok   JSON bulletin parses"; else echo "FAIL JSON bulletin"; fail=1; fi
if curl -s "$B/tle/current/daily-bulletin.txt" | grep -q "^1  7530U"; then
    echo "ok   TLE bulletin has AO-07"; else echo "FAIL TLE bulletin"; fail=1; fi
if curl -s "$B/tle/current/nasabare.txt" | head -2 | grep -q "^1  7530U"; then
    echo "ok   bare TLE file starts with AO-07"; else echo "FAIL bare TLE file"; fail=1; fi

# Health: 200 with a status. CI runs without the schedule or Space-Track,
# so the update is never recorded and the status is "stale", not "ok".
check 200 "$(code "$B/health.php")" "GET /health.php"
if curl -s "$B/health.php" | python3 -c 'import json,sys; d=json.load(sys.stdin); assert d["status"] in ("ok","stale"), d; assert d["database"]["ok"], d; assert d["bulletins"]["oldest_written"], d'; then
    echo "ok   health reports database and bulletins"; else echo "FAIL health"; fail=1; fi

# Files that must not be served
for p in /reset-db.php /signin-log.log /website_settings.conf /../lib/bootstrap.php; do
    check 404 "$(code "$B$p")" "GET $p is not served"
done

# Writes refuse visitors who aren't signed in, and forged cookies
check 401 "$(code -X POST -d 'AMSAT_NAME=X&csrf_token=x' "$B/add-sat.php")" "add-sat without login"
check 401 "$(code -X POST -d 'id=1&token=x' "$B/edit-sat-api.php")" "edit-sat-api without login"
check 401 "$(code -X POST -d 'email=a@b.cc&password=x&csrf_token=x' "$B/sign-up.php")" "sign-up without login"
check 401 "$(code -b 'userEmail=dev@example.com; sessionId=forged' -X POST -d 'AMSAT_NAME=X' "$B/add-sat.php")" "add-sat with a forged session"
check 302 "$(code "$B/add-sat-form.php")" "add-sat form redirects to login"

# Signed-in admin (db/seed/20-dev-admin.sql)
check 500 "$(curl -s -c "$JAR" -d 'email=dev@example.com&password=wrong' "$B/sign-in.php")" "wrong password refused"
check 200 "$(curl -s -c "$JAR" -d 'email=dev@example.com&password=gpdata-dev' "$B/sign-in.php")" "sign in"
check 300 "$(curl -s -b "$JAR" "$B/verify.php")" "session verifies"
TOKEN=$(curl -s -b "$JAR" -c "$JAR" "$B/add-sat-form.php" | sed -n 's/.*id="token" value="\([^"]*\)".*/\1/p')
check 300 "$(curl -s -b "$JAR" -c "$JAR" --data-urlencode "AMSAT_NAME=SMOKE-TEST-$(date +%s)" --data-urlencode sec_name=SMOKE \
    --data-urlencode website= --data-urlencode tle= --data-urlencode objnum=99999 --data-urlencode note= \
    --data-urlencode 'status=Pre Launch' --data-urlencode "csrf_token=$TOKEN" "$B/add-sat.php")" "add a satellite"
check 200 "$(curl -s -b "$JAR" -c "$JAR" -X POST "$B/logout.php")" "log out"
check 500 "$(curl -s -b "$JAR" "$B/verify.php")" "session ends at logout"

rm -f "$JAR"
exit $fail
