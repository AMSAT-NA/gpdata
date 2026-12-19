# Monitoring (Uptime Kuma)

gpdata's jobs run on a fixed schedule, so "the site is up" isn't enough:
a broken Space-Track login or a failed bulletin run leaves the site up
and serving old elements. Uptime Kuma at kuma.amsat.org checks both
uptime and freshness through `web/health.php`.

## The schedule the checks follow

From `docker/crontab` (supercronic in the `web` container, UTC):

| UTC | Job | Writes |
|---|---|---|
| 11:46, 23:46 | `docker/bin/run-gpupdate.sh` (runs `jobs/gpupdate.py`) | `satellites` rows, `sat_tle.sat_<objnum>` history, `/var/lib/gpdata/gpupdate.json` |
| straight after, whether or not the update succeeded | `docker/bin/generate-bulletins.sh` | The five bulletin files |
| container start | `docker/bin/generate-bulletins.sh` | The five bulletin files |

Both normally finish within a minute or two, so the files are new by
00:00 and 12:00 UTC, the times AMSAT can announce. Until 2026-12-19 the
bulletins ran separately at 01:15 and 13:15 (copied from newark192), and
satellite-pass-predictions fetched at 00:41 and 12:41, just before them.
Consumers should fetch a few minutes after 00:00 and 12:00, not on the
hour. A failed update is not made
up later: `gpupdate.py` only asks Space-Track for element sets created in
the last day, so two missed runs in a row leave a gap in the history.
That's why a missed run should alert.

## What health.php reports

`https://orbdata.amsat.org/health.php`, JSON, never cached:

| Field | Meaning |
|---|---|
| `status` | `ok`; `stale` (still HTTP 200) when the update or a bulletin is older than `stale_after_minutes`; `down` (HTTP 503) when the database is unreachable |
| `reasons` | Why it isn't `ok`: `database_unavailable`, `update_stale`, `update_never_recorded`, `bulletins_stale`, `bulletin_missing` |
| `update.last_success`, `update.age_minutes`, `update.fresh` | From `gpupdate.json`, written by `run-gpupdate.sh` only when `gpupdate.py` exited 0. `element_sets` is how many sets that run got |
| `bulletins.oldest_written`, `bulletins.age_minutes`, `bulletins.fresh` | The oldest modification time of the five public files. `generate-bulletins.sh` replaces a file only when its run succeeded, so one failing format shows up here |
| `stale_after_minutes` | `HEALTH_STALE_AFTER_MINUTES`, default 780 (13 hours: the 12-hour interval plus an hour) |

With the default, a missed run turns stale about an hour after it should
have finished:

| Missed run | Stale from (UTC) |
|---|---|
| 11:46 (update, bulletins or both) | about 12:47 |
| 23:46 | about 00:47 |

`gpupdate.json` lives in `data/state/` on azure193 (mounted at
`/var/lib/gpdata`), so it survives redeploys. Right after the first
deploy that adds it, `update` says `update_never_recorded` until the next
11:46 or 23:46 run. To record one straight away:

```
cd /opt/services/gpdata
docker compose exec -u www-data web /opt/gpdata/bin/run-gpupdate.sh
```

The deploy workflow only checks that `health.php` answers 200: a stale
status doesn't fail a deploy.

## Kuma monitors

Set up by hand at kuma.amsat.org (Kuma's monitors are not in any repo;
amsat-it-infra `docs/runbooks/deploy-service.md`). Interval 5 minutes and
1 retry unless noted, so a single slow answer doesn't page anyone.

| Name | Type | URL | Check |
|---|---|---|---|
| gpdata - site | HTTP(s) | `https://orbdata.amsat.org/login.php` | 200 (interval 1 minute). Apache, Traefik, DNS and certificate |
| gpdata - health | HTTP(s) - Json Query | `https://orbdata.amsat.org/health.php` | `status` == `ok`. Fails on the database, a stale update or stale bulletins |
| gpdata - Space-Track update fresh | HTTP(s) - Json Query | `https://orbdata.amsat.org/health.php` | `update.fresh` == `true` |
| gpdata - bulletins fresh | HTTP(s) - Json Query | `https://orbdata.amsat.org/health.php` | `bulletins.fresh` == `true` |
| gpdata - JSON bulletin served | HTTP(s) - Keyword | `https://orbdata.amsat.org/gpdata/current/daily-bulletin.json` | Keyword `AMSAT_NAME`. The file satellite-status and satellite-pass-predictions read |

`gpdata - health` alone covers everything; the two freshness monitors
make the alert say which job stopped. If `update` is stale but
`bulletins` is fresh, the bulletins are being rewritten from old data:
look at the update first (usually the Space-Track login).

When a freshness monitor fires: `docker compose logs web` on azure193
shows each job's output (supercronic logs it), including
`run-gpupdate: gpupdate.py failed` or
`generate-bulletins: <format> failed`.

## Changing the schedule

Change `docker/crontab`, the tables above, the README's schedule, the landing page (`web/index.php`) and, if
the interval changes, `HEALTH_STALE_AFTER_MINUTES` and the
`schedule_utc` values in `web/health.php`, in the same PR.
