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
| straight after, whether or not the update succeeded | `docker/bin/generate-bulletins.sh` | The twelve bulletin files (new and deprecated names) |
| container start | `docker/bin/generate-bulletins.sh` | The twelve bulletin files (new and deprecated names) |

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
| `bulletins.oldest_written`, `bulletins.age_minutes`, `bulletins.fresh` | The oldest modification time of the twelve public files. `generate-bulletins.sh` replaces a file only when its run succeeded, so one failing format shows up here |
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
AMSAT IT Internal repo, `docs/runbooks/deploy-service.md`). Two monitors cover
everything: one for uptime, one for freshness. Retries 1 on both, so a
single slow answer doesn't page anyone.

| Name | Type | URL | Check | Interval |
|---|---|---|---|---|
| gpdata - site | HTTP(s) | `https://orbdata.amsat.org` | 200 (the landing page). Certificate Expiry Notification on | 1 minute |
| gpdata - health | HTTP(s) - Json Query | `https://orbdata.amsat.org/health.php` | Fields below | 5 minutes |

`gpdata - site` covers DNS, the certificate, Traefik, Apache and PHP.
`gpdata - health` covers the bulletin files being there and fresh.

`gpdata - health` fields (Kuma 2). Kuma compares the expected value
exactly, with no trimming: a copied leading or trailing space makes the
monitor fail on a healthy site, so type `ok` by hand. The query has no
`"ok"` literal of its own for the same reason (a stray space inside one
gave `comparing ok: == ok` on a healthy site); it returns `status`
itself when there are no reasons. Tested against Kuma 2.5.13's
`server/jsonata-sandbox.js` and jsonata 2.2.0.

Json Query (JSONata):

```
$count(reasons) = 0 ? status : status & ": " & $join(reasons, ", ")
```

Condition: `==`

Expected Value (two letters, no spaces or quotes):

```
ok
```

It passes only on `ok`. Otherwise Kuma's alert shows the result, so it
says which job stopped, for example
`JSON query does not pass (comparing stale: update_stale == ok)`. A
database outage answers 503, which Kuma reports as a failed request.
If `update_stale` shows without `bulletins_stale`, the bulletins are
being rewritten from old data: look at the update first (usually the
Space-Track login).

When `gpdata - health` fires: `docker compose logs web` on azure193
shows each job's output (supercronic logs it), including
`run-gpupdate: gpupdate.py failed` or
`generate-bulletins: <format> failed`.

## Changing the schedule

Change `docker/crontab`, the tables above, the README's schedule, the landing page (`web/index.php`) and, if
the interval changes, `HEALTH_STALE_AFTER_MINUTES` and the
`schedule_utc` values in `web/health.php`, in the same PR.
