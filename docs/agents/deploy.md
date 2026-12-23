# Deploying to azure193

gpdata runs on azure193 behind Traefik at **https://orbdata.amsat.org**,
in `/opt/services/gpdata/`. Same pattern as satellite-pass-predictions and
satellite-status: this repo owns its CD; the AMSAT IT Internal repo owns only
the DNS record (`orbdata` CNAME to azure193, proxied, in
`terraform/resources/servers/azure193/dns.tf`).

## What the workflow does

`.github/workflows/deploy.yml`, on a push to `main` or *Run workflow*
(and when `dependabot-automerge.yml` merges an update):

1. Runs `ci.yml` as its gate.
2. Builds the web image and pushes `amsatorg.azurecr.io/gpdata:<sha>` and
   `:latest` (OIDC login, `AZURE_ACR_CLIENT_ID`).
3. Writes `.env`, `deploy/docker-compose.yml`, `db/init/` and
   `content/banner.md.example` to
   `/opt/services/gpdata/` over SSH, then `docker compose pull` and
   `up -d --wait`.
4. Checks the public URL: login page served, files that must not be
   served give 404, an anonymous write gives 401, `health.php` gives 200
   (`stale` is allowed: Kuma watches freshness, [monitoring.md](monitoring.md)).
5. Posts the result to Discord (`notify`).

`ci.yml` runs on PRs only; on `main` it runs inside the deploy.

## One-time Azure setup

The ACR push logs in over OIDC as `amsat-github-acr-push`, which must
have a federated credential for this repo with the subject
`repo:AMSAT-NA@95930023/gpdata@1497783712:ref:refs/heads/main` (AMSAT IT
Internal repo, `docs/runbooks/add-oidc-repo.md`). Without it *Push to ACR* fails with
`AADSTS700213`, as the first deploy did on 2026-12-19.

## Variables and secrets

The `.env` follows the AMSAT convention modelled on satellite-status
(AMSAT IT Internal repo, `docs/agents/CONVENTIONS.md`, "App .env and MariaDB"):
non-secret names in repository variables, passwords in secrets, root
password random, `MARIADB_AUTO_UPGRADE=1`, `APP_COMMIT_SHA` and
`APP_DEPLOYED_AT` from the run.

Repository settings → Secrets and variables → Actions. Variables that
are already organization variables need nothing.

| Name | Kind | Value |
|---|---|---|
| `AZURE_ACR_CLIENT_ID`, `AZURE_TENANT_ID`, `AZURE_SUBSCRIPTION_ID`, `AZURE_ACR_NAME` | variable (org) | ACR push over OIDC; also the ACR pull user on the server |
| `HOST_ADDRESS`, `HOST_USER` | variable | `azure193.amsat.org`, `github-deploy` (as in satellite-pass-predictions) |
| `SITE_URL` | variable | `https://orbdata.amsat.org` |
| `MYSQL_HOST` | variable | `db` |
| `MYSQL_USER` | variable | `gpdata` |
| `MYSQL_DATABASE` | variable | `gpdata` (must match: the newark192 dump says `USE gpdata`) |
| `MYSQL_HISTORY_DATABASE` | variable | `sat_tle` (must match: the dump says `USE sat_tle`) |
| `GPDATA_SCHEDULER` | variable, optional | `off` stops the twice-daily jobs; default `on` |
| `HEALTH_STALE_AFTER_MINUTES` | not set | `health.php` default 780 is right for the 12-hour schedule; set it in `.env.example` and the deploy only if the schedule changes |
| `CLOUDFLARE_ZONE_ID` | variable, optional | Zone ID of amsat.org (Cloudflare, the zone's *Overview* page), for the landing page's download counts |
| `CLOUDFLARE_ANALYTICS_TOKEN` | secret, optional | Cloudflare API token with one permission, *Zone > Analytics > Read*, on the amsat.org zone only. Don't reuse a token that can change anything |
| `HOST_DEPLOY_KEY` | secret | Private key of `github-deploy` (as in satellite-pass-predictions) |
| `AZURE_ACR_CLIENT_SECRET` | secret | ACR pull on the server (as in satellite-pass-predictions) |
| `MYSQL_PASSWORD` | secret | New password for the app user, which owns both databases |
| `SPACETRACK_USERNAME`, `SPACETRACK_PASSWORD` | secret | Space-Track login for `gpupdate.py` |
| `DISCORD_WEBHOOK_URL` | secret (org), Actions **and** Dependabot | Deploy and auto-merge posts; optional |

The deploy stops before touching the server if any of these but the
optional ones is empty. Compose reads `.env` values literally:
values must not contain quotes, spaces or newlines.

There is no root password secret: MariaDB gives root a random password
nobody knows when it creates the database (`MARIADB_RANDOM_ROOT_PASSWORD`),
and loading or dumping data uses the app user. `MYSQL_PASSWORD` only
takes effect on an **empty** `db-data` volume (the first deploy);
changing it later also needs an `ALTER USER` in the database.

The `db` healthcheck in `deploy/docker-compose.yml` connects over TCP to
127.0.0.1 as the app user, because `healthcheck.sh` is refused on
azure193; the local compose file uses the same check.

Space-Track: the first deploy uses the login newark192 uses today (a
personal account from the student project). Move to an AMSAT-owned
account before newark192 is retired, by changing the two secrets and
re-running the deploy.

## On the server

| Path | What |
|---|---|
| `/opt/services/gpdata/docker-compose.yml`, `.env`, `db/init/` | Written by every deploy |
| `/opt/services/gpdata/data/log/signin.log` | Admin sign-ins, kept across deploys (fail2ban can read it) |
| `/opt/services/gpdata/data/state/gpupdate.json` | When the Space-Track update last succeeded, for `health.php`; kept across deploys |
| `/opt/services/gpdata/data/state/traffic.json` | Daily download counts for the landing page; the only copy of days older than 31, kept across deploys |
| `/opt/services/gpdata/content/banner.md` | The [site banner](../../README.md#site-banner), if there is one. Edited by hand, never touched by a deploy |
| volume `gpdata_db-data` | Both databases (`gpdata`, `sat_tle`) |

The bulletins live inside the web container and are rebuilt at every
start, so losing the container loses nothing. Apart from
`traffic.json`, the database is the only state, and **it is not backed up yet** (no backups exist on azure193; see
`docs/backups.md` in the AMSAT IT Internal repo). Until there is a backup job, take a
dump before anything risky:

```
cd /opt/services/gpdata
docker compose exec -T db sh -c \
  'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" --single-transaction --databases gpdata sat_tle' \
  | gzip > ~/gpdata-$(date +%F).sql.gz
```

Moving the live service from newark192: [migration.md](migration.md).
