# gpdata

AMSAT's orbital elements for amateur satellites, fetched from Space-Track
and published twice a day:

| Format | URL path |
|---|---|
| TLE bulletin | `/tle/current/daily-bulletin.txt` |
| TLE, no header ("NASA bare") | `/tle/current/nasabare.txt` (same file: `/tle/current/dailytle.txt`). Deprecated, will be removed in the future. |
| GP elements, JSON (Space-Track/CelesTrak style, OMM keyword names) | `/gpdata/current/daily-bulletin.json` |
| GP elements, XML (OMM element names, not a complete OMM) | `/gpdata/current/daily-bulletin.xml` |
| GP elements, KVN (OMM keywords, not a complete OMM) | `/gpdata/current/daily-bulletin.kvn` |
| CCSDS OMM XML with full metadata, in SatPC32's one-line layout | `/gpdata/current/daily-bulletinPC32.xml` |

The XML and KVN leave out OMM's required `CENTER_NAME`, `REF_FRAME`,
`TIME_SYSTEM` and `MEAN_ELEMENT_THEORY` (and the KVN leaves
`CREATION_DATE`/`ORIGINATOR` blank), so strict OMM readers may refuse
them; the SatPC32 file has them. All four add a non-standard `AMSAT_NAME`.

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

## Run it locally

Needs Docker.

```
docker compose up --build
```

Open http://localhost:8080. The database starts with the satellite list as
of 2026-12-16. Sign in at http://localhost:8080/login.php as
`dev@example.com` / `gpdata-dev`. `docker compose down -v` resets the
database.

Run the smoke test against the running stack:

```
tests/smoke.sh
```

## Layout

| Path | What |
|---|---|
| `web/` | The PHP site (Apache document root): `index.php` (landing page: source, schedule, files), `database.php` (satellite list), `health.php` |
| `lib/bootstrap.php` | Configuration, database connection and login checks shared by every page (outside the web root) |
| `jobs/` | `gpupdate.py` (new elements from Space-Track), `Bulletin.py` (bulletins: `--format tle\|json\|xml\|kvn`), `bulletinPC32.py` (SatPC32 XML) |
| `docker/` | Entrypoint, schedule (`crontab`) and job scripts (`bin/`) for the web container |
| `db/init/` | Database and schema, run on an empty database volume |
| `db/seed/` | Local development data |
| `deploy/` | Production compose file for azure193 ([docs/agents/deploy.md](docs/agents/deploy.md)) |
| `docs/agents/` | How it's built and why; start with [index.md](docs/agents/index.md) |

## Configuration

Environment variables, listed in [.env.example](.env.example). Never
commit credentials or database dumps: this repository is public.

## Contributing

Changes go through pull requests to `main`, each linked to an issue
(open one first if none exists); CI builds the image and runs
the smoke test. A merge to `main` deploys to https://orbdata.amsat.org. AMSAT-wide conventions are in
[AMSAT-NA/amsat-it-infra](https://github.com/AMSAT-NA/amsat-it-infra/tree/main/docs/agents).
