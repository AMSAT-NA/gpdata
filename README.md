# gpdata

AMSAT's orbital elements for amateur satellites, fetched from Space-Track
and published twice a day:

| Format | URL path |
|---|---|
| TLE | `/gpdata/AMSAT-GeneralPerturbations.tle` |
| CCSDS OMM, JSON | `/gpdata/AMSAT-GeneralPerturbations.json` |
| CCSDS OMM, KVN | `/gpdata/AMSAT-GeneralPerturbations.kvn` |
| CCSDS OMM, XML | `/gpdata/AMSAT-GeneralPerturbations.xml` |
| CCSDS OMM, XML for SatPC32 | `/gpdata/AMSAT-SatPC32.xml?GROUP` (`?GROUP` tells SatPC32 to read it as XML) |

The older addresses (`/gpdata/current/daily-bulletin.*`,
`/gpdata/current/daily-bulletinPC32.xml`, `/tle/current/nasabare.txt`,
`/tle/current/dailytle.txt` and `/tle/current/daily-bulletin.txt`) still
work. They are deprecated and will be removed in the future. The contents
are the same, except that `daily-bulletin.txt` is the TLE file with a
bulletin header on top.

plus a browsable satellite list with per-satellite downloads, and admin
pages for adding and editing satellites. Maintained by Joe Fitzgerald
(AMSAT Orbital Analysis).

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
```

## Layout

| Path | What |
|---|---|
| `web/` | The PHP site (Apache document root): `index.php` (landing page: source, schedule, files), `database.php` (satellite list), `health.php` |
| `lib/bootstrap.php` | Configuration, database connection and login checks shared by every page (outside the web root) |
| `lib/banner.php`, `web/banner.php`, `content/` | The [site banner](#site-banner) |
| `jobs/` | `gpupdate.py` (new elements from Space-Track), `Bulletin.py` (bulletins: `--format tle\|json\|xml\|kvn`), `bulletinPC32.py` (SatPC32 XML) |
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

Changes go through pull requests to `main`; CI builds the image and runs
the smoke test. Every pull request adds a line to `CHANGELOG`
([how](docs/agents/changelog-convention.md)). A merge to `main` deploys to https://orbdata.amsat.org. AMSAT-wide conventions are in
[AMSAT-NA/amsat-it-infra](https://github.com/AMSAT-NA/amsat-it-infra/tree/main/docs/agents).
