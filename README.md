# gpdata

AMSAT's orbital elements for amateur satellites, fetched from Space-Track
and published twice a day:

| Format | URL path | What it is |
|---|---|---|
| TLE | `/gpdata/AMSAT-GeneralPerturbations.tle` | Two-line elements with a name line above each set and no header text. Works with nearly every tracking program. Catalog numbers up to 69999 only. |
| JSON | `/gpdata/AMSAT-GeneralPerturbations.json` | A list with one record per satellite, using the field names of Space-Track's GP data, plus the AMSAT name. Includes period, apogee, perigee and country. |
| KVN | `/gpdata/AMSAT-GeneralPerturbations.kvn` | Keyword = value text, one block per satellite. Uses CCSDS OMM keywords, but leaves out some fields a complete OMM requires. |
| XML | `/gpdata/AMSAT-GeneralPerturbations.xml` | One segment per satellite. Uses CCSDS OMM element names, but leaves out some fields a complete OMM requires. |
| XML for SatPC32 | `/gpdata/AMSAT-SatPC32.xml?GROUP` | One CCSDS OMM per satellite with the full metadata, in the line layout SatPC32 reads. In SatPC32, enter the address with `http://` (it can't use https) and `?GROUP` on the end, so it reads the file as XML. |

The older addresses (`/gpdata/current/daily-bulletin.*`,
`/gpdata/current/daily-bulletinPC32.xml`, `/tle/current/nasabare.txt`,
`/tle/current/dailytle.txt` and `/tle/current/daily-bulletin.txt`) still
work. They are deprecated and will be removed in the future. The contents
are the same, except that `daily-bulletin.txt` is the TLE file with a
bulletin header on top.

## Schedule

The `web` container runs two jobs (`docker/crontab`). Times are UTC:

| UTC | Job |
|---|---|
| 11:46 | New element sets from Space-Track (`gpupdate.py`), then the bulletins rewritten |
| 23:46 | New element sets from Space-Track (`gpupdate.py`), then the bulletins rewritten |

So the published files are updated **by 00:00 and 12:00 UTC** (the run
takes a minute or two). The bulletins are also rewritten whenever the
container starts. Space-Track has no release time of its own: 18 SDS
updates elements through the day, and asks API users to query at most
once an hour, not at the top or bottom of the hour.

`/health.php` reports when each job last succeeded, and Uptime Kuma
alerts about an hour after a missed run
([docs/agents/monitoring.md](docs/agents/monitoring.md)).

## Site banner

To show an announcement at the top of the landing page (a change
to the files, for example), create `content/banner.md` on
the server: `/opt/services/gpdata/content/banner.md` on azure193. Start
from `content/banner.md.example` beside it, which has the same light blue
box as status.amsat.org and predict.amsat.org:

```
cd /opt/services/gpdata/content
cp banner.md.example banner.md
nano banner.md
```

It needs no restart or deploy. New visitors see it at once; someone who
just had the landing page open may see the old one for up to 5 minutes
(the page is cached that long). Delete or empty the file to remove the
banner. Markdown and HTML both work, and links open in a new tab. The file
is never committed, and a deploy never touches it.

The banner is on the landing page only. Programs that download the files
don't see it.

## Download counts

The landing page shows how many downloads still come from legacy locations
(www.amsat.org and newark192) and how many have moved here. `jobs/traffic.py` asks Cloudflare
for the daily totals every six hours. It needs a read-only Cloudflare API
token; without one the page leaves the section out. What is counted:
[docs/agents/architecture.md](docs/agents/architecture.md#download-counts).

## Run it locally

Needs Docker.

```
docker compose up --build
```

Open http://localhost:8080. The database starts with the satellite list as
of 2026-12-16. Sign in at http://localhost:8080/login.php as
`dev@example.com` / `gpdata-dev`. `docker compose down -v` resets the
database.

Run the tests against the running stack:

```
tests/smoke.sh
tests/banner.sh
tests/traffic.sh
python3 tests/test_traffic.py   # doesn't need the stack
```

## Layout

| Path | What |
|---|---|
| `web/` | The PHP site (Apache document root): `index.php` (landing page: source, schedule, files), `database.php` (satellite list), `health.php` |
| `lib/bootstrap.php` | Configuration, database connection and login checks shared by every page (outside the web root) |
| `lib/banner.php`, `web/banner.php`, `content/` | The [site banner](#site-banner) |
| `lib/traffic.php` | The landing page's [download counts](#download-counts) |
| `jobs/` | `gpupdate.py` (new elements from Space-Track), `Bulletin.py` (bulletins: `--format tle\|json\|xml\|kvn`), `bulletinPC32.py` (SatPC32 XML), `traffic.py` (download counts from Cloudflare) |
| `docker/` | Entrypoint, schedule (`crontab`) and job scripts (`bin/`) for the web container |
| `db/init/` | Database and schema, run on an empty database volume |
| `db/seed/` | Local development data |
| `deploy/` | Production compose file for azure193 ([docs/agents/deploy.md](docs/agents/deploy.md)) |
| `CHANGELOG`, `ACKNOWLEDGMENTS.md` | What changed and when, and credits; both linked from the page footer |
| `docs/agents/` | How it's built and why; start with [index.md](docs/agents/index.md) |

## Configuration

Environment variables, listed in [.env.example](.env.example). Never
commit credentials or database dumps: this repository is public.

## Contributing

Contributions are welcome from the community via issues and pull requests.
Please ensure any pull requests reference the appropriate issue(s).
