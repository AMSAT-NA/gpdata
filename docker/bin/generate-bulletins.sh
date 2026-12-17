#!/bin/sh
# Writes the daily bulletins from the satellites table. Replaces the
# newark192 cron lines (Bulletin.py / bulletinPC32.py --format ... > file). Each file
# is written to a temporary name and moved into place only if Bulletin.py
# succeeded, so a failed run leaves yesterday's file instead of an empty
# or half-written one.
#
# Output paths are public URLs other tools fetch (satellite-status reads
# /gpdata/current/daily-bulletin.json): keep them.
set -eu

WEB=/var/www/html
PY=/opt/gpdata/venv/bin/python
JOBS=/opt/gpdata/jobs
status=0

write() {
    script=$1
    format=$2
    dest=$3
    mkdir -p "$(dirname "$dest")"
    tmp="$dest.tmp.$$"
    if "$PY" "$JOBS/$script" --format "$format" > "$tmp"; then
        mv "$tmp" "$dest"
        echo "generate-bulletins: wrote $dest"
    else
        rm -f "$tmp"
        echo "generate-bulletins: $format failed, kept the previous $dest" >&2
        status=1
    fi
}

write Bulletin.py     tle  "$WEB/tle/current/daily-bulletin.txt"
write Bulletin.py     json "$WEB/gpdata/current/daily-bulletin.json"
write Bulletin.py     xml  "$WEB/gpdata/current/daily-bulletin.xml"
write Bulletin.py     kvn  "$WEB/gpdata/current/daily-bulletin.kvn"
# SatPC32 reads its XML line by line, so it gets its own layout.
write bulletinPC32.py xml  "$WEB/gpdata/current/daily-bulletinPC32.xml"

exit $status
