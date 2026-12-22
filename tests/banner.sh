#!/bin/sh
# Checks the site banner against a running `docker compose up` stack:
# off without content/banner.md, on with one, off again when it's empty.
# Writes content/banner.md, so it won't run if you already have one.
set -eu
cd "$(dirname "$0")/.."
B=${BASE_URL:-http://localhost:8080}
FILE=content/banner.md
[ ! -e "$FILE" ] || { echo "$FILE exists; move it away first"; exit 1; }
trap 'rm -f "$FILE"' EXIT
LIST="$B/database.php?page=1&unit=25&filter=AMSAT_NAME&order=ASC&search="
fail=0
has() { # yes|no text url label
    if ! page=$(curl -sf "$3"); then got="an HTTP error"
    elif printf '%s' "$page" | grep -qF "$2"; then got=yes; else got=no; fi
    if [ "$1" = "$got" ]; then echo "ok   $4"; else echo "FAIL $4: expected $1, got $got"; fail=1; fi
}
FRAME='<iframe id="site-banner"'

has no "$FRAME" "$B/" "no banner on the landing page without a file"
has no "$FRAME" "$LIST" "no banner on the satellite list without a file"

# The unclosed <b> must not swallow what follows it.
printf '%s\n' '**CI banner:** the files – new names. [Link](https://www.amsat.org/) <b>unclosed' > "$FILE"
chmod 644 "$FILE"
has yes "$FRAME" "$B/" "banner on the landing page"
has yes "$FRAME" "$LIST" "banner on the satellite list"
has yes '<strong>CI banner:</strong>' "$B/banner.php" "Markdown is rendered"
has yes 'target="_blank" rel="noopener"' "$B/banner.php" "links open in a new tab"
has yes '</b>' "$B/banner.php" "unclosed tags are closed"
has no 'prefers-color-scheme' "$B/banner.php" "light by default"
has yes 'prefers-color-scheme' "$B/banner.php?theme=auto" "dark mode when asked"
S=$(curl -s -o /dev/null -w '%{http_code}' "$B/content/banner.md")
if [ "$S" = 404 ]; then echo "ok   the source is not served"; else echo "FAIL /content/banner.md: $S"; fail=1; fi

: > "$FILE"
has no "$FRAME" "$B/" "no banner when the file is empty"

# The template itself, as an admin would copy it.
cp content/banner.md.example "$FILE"
has yes 'background:#d9edf7' "$B/banner.php" "the template renders"
exit $fail
