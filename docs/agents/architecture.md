# Architecture and decisions

gpdata publishes AMSAT's orbital elements for amateur satellites as
TLE, JSON, KVN, XML and an XML file for SatPC32, and gives admins web
pages to manage the satellite list. Only the SatPC32 file carries the full
CCSDS OMM metadata: the KVN and XML use OMM names but leave out
`CENTER_NAME`, `REF_FRAME`, `TIME_SYSTEM` and `MEAN_ELEMENT_THEORY`, and
the KVN's `CREATION_DATE` and `ORIGINATOR` are blank. Keep the file table in
the README the same as the one in `web/index.php`. Joe Fitzgerald (AMSAT
Orbital Elements Manager) owns gpdata. Until December 2026 it ran directly on newark192 (called orbdata
on the old GitLab); this repository is its first home in git.

## What runs

Two containers (`docker-compose.yml` locally, `deploy/docker-compose.yml` on azure193 at orbdata.amsat.org):

| Container | What | Notes |
|---|---|---|
| `web` | `Dockerfile`: PHP 8.6 + Apache serving `web/`, plus the Python jobs in `jobs/` and the scheduler (supercronic) | One image, same pattern as satellite-status's API container |
| `db` | `mariadb:12.3` | Two databases: `gpdata` (satellites, users) and `sat_tle` (element history, one table per satellite) |

Jobs (`docker/crontab`, UTC):

| When | Job | What |
|---|---|---|
| 11:46, 23:46 | `docker/bin/run-gpupdate.sh` | Runs `jobs/gpupdate.py`: asks Space-Track for element sets created in the last day for every satellite with an object number; updates its `satellites` row and appends to `sat_tle.sat_<objnum>` (created on first use). On success, records the time in `/var/lib/gpdata/gpupdate.json` |
| Straight after each update, and at container start | `docker/bin/generate-bulletins.sh` | Runs `Bulletin.py` for each format and `bulletinPC32.py` for SatPC32's XML, moving each file into place only if it succeeded |
| 00:20, 06:20, 12:20, 18:20, and at container start | `jobs/traffic.py` | Adds yesterday's download counts from Cloudflare to `/var/lib/gpdata/traffic.json` ([Download counts](#download-counts)). Not in `health.php`: a stale chart shouldn't page anyone |

`web/health.php` reports how old the last successful update and the
bulletins are, for Uptime Kuma: [monitoring.md](monitoring.md).

## Public URLs are an interface

The advertised files are `/gpdata/AMSAT-GeneralPerturbations.{tle,json,xml,kvn}`
and `/gpdata/AMSAT-SatPC32.xml` (names agreed by Joe Fitzgerald and David
Spoelstra, 2026-12-22: descriptive, with AMSAT in front so the origin is
clear once downloaded, no `/current/`). Advertise the SatPC32 one with
`?GROUP` on the end: the server ignores it, SatPC32 takes it as "this is
XML".

**Legacy addresses.** The current element files under `/tle/` on
www.amsat.org, and `/tle/` and `/gpdata/` on newark192.amsat.org, are here
at the same path, so the legacy servers can redirect by changing only the
hostname, never the file name (Matt, 2026-12-24). Besides the older names
below, that is `/tle/current/nasa.all` (the same as `daily-bulletin.txt`),
`/tle/dailytle.txt` and `/tle/daily-bulletin.txt`: symlinks made in the
`Dockerfile`, as on www.amsat.org. Not here, so not to be redirected:
`amsat.pdb` (for Palm handhelds) and `/amsat/ftp/keps/`, which are not
being kept (Matt, 2026-12-24), and the archives in `/tle/historical/` and
`/tle/hist.bak/`.

**Plain HTTP.** SatPC32 and other old programs can't use HTTPS (Matt,
2026-12-23), so `/gpdata/AMSAT-SatPC32.xml`,
`/gpdata/AMSAT-GeneralPerturbations.tle` and every legacy address are
served over plain HTTP as well. A redirect to them must point to `http://`
for a request that came over HTTP. Everything else is redirected to HTTPS
by Traefik. The exception is the `gpdata-http` router in
`deploy/docker-compose.yml`; it works only
while its priority is above the redirect's (1000, set in the AMSAT IT
Internal repo's Traefik config) and Cloudflare's *Always Use HTTPS* is
off for the zone. The deploy checks the files and the redirect.

Cloudflare's Browser Integrity Check answers 403 (error 1010) to the names
some old Windows programs send, such as `Microsoft URL Control`. A rule in
the Cloudflare dashboard must turn it off for these addresses. To test:
`curl -A 'Microsoft URL Control - 6.00.8862' <address>`. The SatPC32
file answers 200 to that on orbdata and newark192 (checked 2026-12-25), and
SatPC32 itself downloads it from both (Joe Fitzgerald, 2026-12-24).

The older names are deprecated but still published, because other tools read them. No removal date is set; don't drop one
without Joe's and Matt's say. `generate-bulletins.sh` writes both names in
the same run and `tests/smoke.sh` checks they match
(`daily-bulletin.txt` differs by its header).

`/tle/current/daily-bulletin.txt` (the TLE with a bulletin header; also
deprecated, replaced by the headerless `.tle`; Matt, 2026-12-22) and `/gpdata/current/daily-bulletin.{json,xml,kvn}`
and `/gpdata/current/daily-bulletinPC32.xml` (SatPC32 reads it line by
line, so its layout matters) are fetched by other tools; satellite-status's
daily gpdata sync reads the JSON. Don't move or rename them.

`/tle/current/nasabare.txt` and `/tle/current/dailytle.txt` (identical,
and the same as `AMSAT-GeneralPerturbations.tle`) are the bulletin's element sets with no header, the "NASA bare" files
www.amsat.org has served for years; the AMSAT Discord bot's `/tle get`
reads `nasabare.txt`. `generate-bulletins.sh` derives them from the TLE
bulletin with `docker/bin/tle-bare.awk`, in the old files' layout (checked
byte for byte against www.amsat.org's): no header or `/EX`, names with
trailing blanks trimmed, a `+` in line 1 written as a space. They are
rewritten only when the TLE bulletin was written in the same run.

`/` (`web/index.php`) is the public landing page: data source, schedule,
these files and a link to the satellite list (`database.php`, which used
to be `/`). It reads no database, so it answers when the database is
down. The bulletin directories (`/tle/`, `/gpdata/`, `.../current/`) have
an `index.php` that redirects to its file list. Keep its schedule and file
list in step with `docker/crontab` and `generate-bulletins.sh`.

## Landing page footer

The same footer as satellite-status and satellite-pass-predictions,
without their API link: gpdata has no API. *Last updated* and the commit come from `APP_DEPLOYED_AT` and
`APP_COMMIT_SHA`, set by the deploy.

## Site banner

`content/banner.md` (Markdown or HTML) shows at the top of the landing
page (and only there: Matt, 2026-12-22); no file, or an empty one, means no banner.
How to use it is in the [README](../../README.md#site-banner). Same design
as satellite-status and satellite-pass-predictions, so announcements work
and look the same on all three; keep the colours in
`content/banner.md.example` the same in the three repositories.

- **In an iframe** (`web/banner.php`), so a broken banner can't break the
  page. `lib/banner.php` prints the frame, or nothing without a banner.
- **Raw HTML is allowed** because only server admins can write the file.
  Don't reuse the renderer for anything users submit.
- **Outside the web root** (`/var/www/content`, mounted read-only), so the
  source is never served. The other two keep it in the web root and block
  it in Apache.
- **No database**, so the landing page can carry a notice during a
  database outage.
- `lib/Parsedown.php` is the vendored renderer, the same version as in the
  other two. It needs `mbstring`, which the Dockerfile installs.

## Download counts

The landing page's "Server Statistics" section shows the AMSAT
Board and the community how far users have moved from the legacy
servers (Matt, 2026-12-23). It compares servers, not file names, so say
"legacy servers", not "old addresses" or "legacy locations" (Matt,
2026-12-24). `jobs/traffic.py` saves daily
totals, `lib/traffic.php` draws the last 90 days from them.

- **Source:** Cloudflare's GraphQL Analytics API
  (`httpRequestsAdaptiveGroups`), since all the hostnames are proxied in the
  amsat.org zone. Every plan has at least 31 days of it, 30 days per
  query, 300 queries per 5 minutes. It is sampled, so the counts are
  estimates and the page rounds them; it doesn't say so in words (Matt,
  2026-12-24). One query per day of data: 30 on the
  first run, then 2.
- **Legacy** is the current elements on `www.amsat.org`: `/tle/current/`,
  `/tle/dailytle.txt`, `/tle/daily-bulletin.txt` and
  `/amsat/ftp/keps/current/` (an old folder that gets no copy here and will
  stop working; Matt, 2026-12-24). `/tle/historical/` is left out: it has no
  copy here, so nobody can move away from it. Also `/gpdata/` and `/tle/`
  on `newark192.amsat.org`, which has been behind Cloudflare only since
  about 2026-12-24, so earlier days leave it out.
- **New** is everything under `/gpdata/` and `/tle/` on
  `orbdata.amsat.org`, including the deprecated names. The landing page
  and `health.php` (polled by Uptime Kuma) aren't downloads.
- **Formats** (second chart, orbdata only, two lines because stacked bars
  were misread; Matt, 2026-12-24): GP is the
  JSON, KVN and XML files, TLE is `.tle` and the `.txt` files, `nasa.all` and
  `amsat.pdb`. Moving off
  TLE is a separate change from moving off the legacy servers, so it has
  its own chart. New file names are `/gpdata/AMSAT-*`. The legacy servers
  aren't in it: www.amsat.org has TLE files only, and with about 100,000
  downloads a day it would hide everything else. `traffic.json` has the
  count of every file on every server (`files`), so other splits can be
  drawn later. Days counted before this were counted again.
- **Redirected** (Matt, 2026-12-24): the legacy servers will redirect to
  orbdata with a 308 or 301 (not decided; both count), and then everything
  is served by orbdata. Those redirects are counted by the server and file
  first asked for (`redirected`), and count as via the legacy servers: these
  users still have the old address. Matt doesn't want a mark on the
  redirected addresses, so orbdata can't tell who was redirected.
  `lib/traffic.php` takes the redirects off orbdata's file of the same name;
  when they are most of that file's downloads, none of it counts as direct,
  because sampling error on 100,000 redirects is more than all the direct
  downloads. So direct users of an old name such as `nasabare.txt` on
  orbdata aren't seen any more once it is redirected to. The page doesn't explain this (Matt, 2026-12-24:
  users won't care). The redirects keep the file names and folders (Matt,
  2026-12-24); one that led to a new name
  (`AMSAT-GeneralPerturbations.tle`) would count as direct.
- The legacy servers have redirects of their own, about 100 to 200 a day;
  `gpdata_traffic_redirects()` leaves them out. `amsat.org` isn't counted in
  `redirected`: it redirects to www, which is. For another status, change
  `REDIRECTED` in `jobs/traffic.py`.
- The first chart has two categories (Matt, 2026-12-24): direct, and via the
  legacy servers, which is `redirected` plus what they still serve.
- Otherwise only answers with status 200, 206 or 304 count.
- Under each chart is a table of totals for the days it shows, not a list
  of days (Matt, 2026-12-24); a day's numbers are on its bar.
- **Only daily totals**, by server and file, are requested, stored and shown. Don't add
  anything about clients (addresses, user agents, countries).
- **`traffic.json` is the only copy** of days older than Cloudflare's 31.
  The job never overwrites a file it can't read; repair it or move it away
  by hand. Changing what is counted only changes the days counted from
  then on.
- The page never calls Cloudflare, so visitors can't use up the token's
  quota, and the token isn't in anything the web server sends.

## Configuration

Everything comes from the environment (`.env.example`); `lib/bootstrap.php`
reads it for PHP and `Bulletin.py` reads the same `MYSQL_*` variables.
newark192 used `/home/kgolda/tle_settings.conf`, `website_settings.conf`,
`stauth.py` (Space-Track login) and a second database login typed into
`gpupdate.py`. The bulletin scripts still fall back to a
`tle_settings.conf` beside them. Space-Track credentials are
`SPACETRACK_USERNAME` / `SPACETRACK_PASSWORD`. No credentials in the repo: the repo is
public.

## Login model

Admins sign in at `login.php` (bcrypt hashes in `users`, 15-minute sliding
session in two cookies matched against `users.sessionId` and
`users.expiry_time`).

On newark192 the server never checked the session: the pages hid the admin
controls in JavaScript, so `add-sat.php`, `edit-sat-api.php`, `sign-up.php`
and `reset-db.php` worked for anyone. Now:

- Every endpoint that changes data calls `gpdata_require_login()` (401) and
  every admin page calls `gpdata_require_login_page()` (redirect to login).
  New endpoints must do the same; `tests/smoke.sh` checks the existing ones.
- A session counts only while `expiry_time` is in the future.
- `sign-up.php` needs a signed-in user (login.php only ever offered it to
  one). The first admin comes from the database dump, or locally from
  `db/seed/20-dev-admin.sql`.
- `reset-db.php` (empties `satellites`, drops every `sat_tle` table) was
  removed.
- The sign-in log moved out of the web root to `/var/log/gpdata/signin.log`;
  Apache takes the client address from `X-Forwarded-For` (mod_remoteip,
  private proxies only) so the log names the visitor, not Traefik.

## Database

The newark192 dump (MySQL 8.0) imports into MariaDB 12.3 unchanged
(checked 2026-12-16, including the `utf8mb4_0900_ai_ci` collation).
`db/init/` creates both databases and the `gpdata` tables on an empty
volume. `db/seed/` (satellites as of 2026-12-16, a dev admin) is mounted by
the local compose file only. Dumps hold user emails and password hashes:
never commit one (`.gitignore` blocks `*.sql` at the root and `*.sql.gz`).

## Testing

`.github/workflows/ci.yml`: PHP/Python syntax, shellcheck, then the whole
stack with the seed data and `tests/smoke.sh` (bulletins, files that must
not be served, login enforcement, an admin round trip) and
`tests/banner.sh` (the site banner on, empty and off).

## Repository security

Per `REPO-SECURITY.md` in the AMSAT IT Internal repo: `dependabot.yml` (docker,
docker-compose, github-actions, pip), CodeQL for `actions` and `python`
(PHP isn't supported), SHA-pinned actions, digest-pinned images. The
admin settings (Dependabot alerts and security updates, secret scanning,
push protection) are a step for a repo admin. Per `IMAGE-UPDATES.md`:
`dependabot-automerge.yml` (checks `ci.yml`, deploys with `deploy.yml`),
`daily-digest.yml` and the deploy's `notify` job.

## Still to do

- **Space-Track account.** newark192 uses a personal account from the
  student project, and the first azure193 deploy uses the same one
  (Matt, 2026-12-19). Switch the secrets to an AMSAT-owned account before
  newark192 is retired.
- **Backups** of the `db-data` volume on azure193 (none exist on azure193
  yet). Deploying is in [deploy.md](deploy.md).
- Carried over from newark192, unchanged: `edit-sat-api.php` refers to an
  undefined `$mode`, so its history-log insert never runs;
  `satpc32-download.php` warns on satellites without a TLE; `gpupdate.py`
  only takes element sets created in the last day, so a missed run leaves
  a gap in the history.
- `gpupdate.py` never succeeded on azure193 until 2026-12-19: the
  spacetrack library caches under `~/.cache`, and www-data's home
  (`/var/www`) isn't writable. The image sets `XDG_CACHE_HOME=/var/cache/gpdata`.
  Found by the first manual `run-gpupdate.sh` ([monitoring.md](monitoring.md)).
- `gpupdate.py` on newark192 overwrote its database password with the
  Space-Track one before opening the history connection; it only worked
  because that connection had its own login. Fixed here.
- Not brought over: `TLEUPD.py` and `orbdata/refresh.py` (older versions
  of the updater, against a test database), `oliver-website/` (an old
  satellite-status prototype), `kepbul.py` (the weekly Keplerian bulletin,
  still run by hand from newark192).
