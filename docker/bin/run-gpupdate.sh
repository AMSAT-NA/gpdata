#!/bin/sh
# Runs jobs/gpupdate.py (new elements from Space-Track) and, when it
# succeeds, records when it finished and how many element sets it got in
# $GPDATA_STATE_DIR/gpupdate.json. web/health.php reads that file, so
# Uptime Kuma can tell when the twice-daily update has stopped working.
#
# The state directory is a host mount on azure193 (data/state), so the
# record survives redeploys.
set -u

STATE=${GPDATA_STATE_DIR:-/var/lib/gpdata}
out=$(mktemp)

/opt/gpdata/venv/bin/python /opt/gpdata/jobs/gpupdate.py >"$out" 2>&1
rc=$?
cat "$out"

if [ "$rc" -ne 0 ]; then
    rm -f "$out"
    echo "run-gpupdate: gpupdate.py failed (exit $rc); last success not updated" >&2
    exit "$rc"
fi

sets=$(sed -n 's/^gpupdate: \([0-9][0-9]*\) new element sets.*/\1/p' "$out")
rm -f "$out"
mkdir -p "$STATE"
printf '{"finished": "%s", "element_sets": %s}\n' \
    "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "${sets:-0}" >"$STATE/gpupdate.json.tmp"
mv "$STATE/gpupdate.json.tmp" "$STATE/gpupdate.json"
