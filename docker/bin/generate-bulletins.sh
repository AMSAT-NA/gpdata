#!/bin/sh
# Writes the daily bulletins from the satellites table. Replaces the
# newark192 cron lines (Bulletin.py / bulletinPC32.py --format ... > file). Each file
# is written to a temporary name and moved into place only if Bulletin.py
# succeeded, so a failed run leaves yesterday's file instead of an empty
# or half-written one.
#
# Output paths are public URLs other tools fetch. /gpdata/AMSAT-* are the
# advertised names; the /current/ ones are deprecated but still read by
# other tools (satellite-status reads /gpdata/current/daily-bulletin.json,
# the AMSAT Discord bot reads /tle/current/nasabare.txt): keep them all.
set -eu

WEB=/var/www/html
PY=/opt/gpdata/venv/bin/python
JOBS=/opt/gpdata/jobs
status=0

# write <script> <format> <dest> [<second name for the same file>]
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
        wrote=no
        return
    fi
    wrote=yes
    if [ $# -ge 4 ]; then
        copy "$dest" "$4"
    fi
}

copy() {
    tmp="$2.tmp.$$"
    if cp "$1" "$tmp" && mv "$tmp" "$2"; then
        echo "generate-bulletins: wrote $2"
    else
        rm -f "$tmp"
        echo "generate-bulletins: could not copy $1 to $2, kept the previous one" >&2
        status=1
    fi
}

# The "NASA bare" file www.amsat.org has always served next to the
# bulletin (tle/current/nasabare.txt, and the same file as dailytle.txt),
# now also published as gpdata/AMSAT-GeneralPerturbations.tle:
# the bulletin's three-line element sets with no header and no /EX, names
# with trailing blanks trimmed, and a "+" exponent sign in line 1 written
# as a space, as the old files did.
bare() {
    src=$1
    dest=$2
    tmp="$dest.tmp.$$"
    if /opt/gpdata/bin/tle-bare.awk "$src" > "$tmp" && [ -s "$tmp" ]; then
        mv "$tmp" "$dest"
        echo "generate-bulletins: wrote $dest"
    else
        rm -f "$tmp"
        echo "generate-bulletins: could not derive $dest, kept the previous one" >&2
        status=1
    fi
}

write Bulletin.py     tle  "$WEB/tle/current/daily-bulletin.txt"
# Only from a bulletin written this run, so a failed run shows as stale.
if [ "$wrote" = yes ]; then
    bare "$WEB/tle/current/daily-bulletin.txt" "$WEB/tle/current/nasabare.txt"
    bare "$WEB/tle/current/daily-bulletin.txt" "$WEB/tle/current/dailytle.txt"
    bare "$WEB/tle/current/daily-bulletin.txt" "$WEB/gpdata/AMSAT-GeneralPerturbations.tle"
fi
# amsat.pdb, the same element sets for Palm handhelds, as on www.amsat.org.
if [ "$wrote" = yes ]; then
    tmp="$WEB/tle/current/amsat.pdb.tmp.$$"
    if "$PY" "$JOBS/tle_pdb.py" "$WEB/tle/current/nasabare.txt" > "$tmp"; then
        mv "$tmp" "$WEB/tle/current/amsat.pdb"
        echo "generate-bulletins: wrote $WEB/tle/current/amsat.pdb"
    else
        rm -f "$tmp"
        echo "generate-bulletins: could not derive amsat.pdb, kept the previous one" >&2
        status=1
    fi
fi
write Bulletin.py     json "$WEB/gpdata/current/daily-bulletin.json" "$WEB/gpdata/AMSAT-GeneralPerturbations.json"
write Bulletin.py     xml  "$WEB/gpdata/current/daily-bulletin.xml" "$WEB/gpdata/AMSAT-GeneralPerturbations.xml"
write Bulletin.py     kvn  "$WEB/gpdata/current/daily-bulletin.kvn" "$WEB/gpdata/AMSAT-GeneralPerturbations.kvn"
# SatPC32 reads its XML line by line, so it gets its own layout.
write bulletinPC32.py xml  "$WEB/gpdata/current/daily-bulletinPC32.xml" "$WEB/gpdata/AMSAT-SatPC32.xml"

exit $status
