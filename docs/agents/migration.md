# Moving off newark192

newark192 is a development server (Joe's); gpdata is its main use. The
new home is azure193 at https://orbdata.amsat.org ([deploy.md](deploy.md)).
Consumers today read `https://newark192.amsat.org/...`, so newark192 and
azure193 can run side by side until the consumers move.

1. **DNS and secrets.** The `orbdata` record (AMSAT IT Internal repo, Terraform)
   is applied, and the repository has the variables and secrets in
   [deploy.md](deploy.md). Space-Track: newark192's login for now, an
   AMSAT-owned account before newark192 is retired.
2. **First deploy** (merge to `main`, or *Run workflow* on *Deploy*). It
   starts with empty tables, so the site works but the bulletins are
   empty and `gpupdate.py` has no satellites to update.
3. **Fresh dump** on newark192, as a user with access to both databases:
   ```
   mysqldump -u <user> -p --single-transaction --no-tablespaces \
     --databases gpdata sat_tle | gzip > gpdata-dump-$(date +%F).sql.gz
   ```
   Keep it private: it holds user emails and password hashes. Never
   commit it or put it in an issue.
4. **Load it on azure193**, then rebuild the bulletins:
   ```
   scp gpdata-dump-*.sql.gz azure193.amsat.org:
   ssh azure193.amsat.org
   cd /opt/services/gpdata
   gunzip -c ~/gpdata-dump-*.sql.gz | docker compose exec -T db \
     sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD"'
   docker compose restart web
   rm ~/gpdata-dump-*.sql.gz
   ```
   It loads as the `gpdata` user (root's password is random and unknown):
   the dump has no users, definers or GTID lines, only the two databases,
   which that user owns (checked 2026-12-19 with the 2026-12-16 dump). Its
   `DROP TABLE IF EXISTS` lines replace the empty tables `db/init`
   created; its `CREATE DATABASE IF NOT EXISTS` keeps the databases and
   their grants.
5. **Check** https://orbdata.amsat.org/tle/current/daily-bulletin.txt and
   `/gpdata/current/daily-bulletin.json` against newark192's (same
   satellites, epochs at least as new), and sign in as an existing admin.
   Both copies now update from Space-Track twice a day, so they stay in
   step; satellite edits made on newark192 after the dump are not copied
   (re-dump and re-load if there were any).
6. **Switch the consumers**: `GPDATA_FEED_URL` in satellite-status and
   satellite-pass-predictions becomes
   `https://orbdata.amsat.org/gpdata/current/daily-bulletin.json`; tell
   Joe and other users (SatPC32 users read
   `/gpdata/AMSAT-SatPC32.xml?GROUP`) the new address.
   Then redirect the legacy addresses here
   ([architecture.md](architecture.md#public-urls-are-an-interface)).
   The SatPC32 file, as of 2026-12-25:
   - SatPC32 downloads it correctly from both servers over plain HTTP
     (Joe Fitzgerald, 2026-12-24, with `?GROUP=amateur&FORMAT=xml` on the
     end), so its problems with either address no longer hold up the
     redirect. The redirect isn't in place yet.
   - Not tested: whether SatPC32 follows a redirect. Joe's test was of
     direct downloads, so test with SatPC32 when the redirect goes in.
   - newark192's copy still has one epoch with a space instead of a `T`
     (HADES-ICM, 2026-05-21). orbdata's copy doesn't list that satellite
     and has no such epoch.
7. **Stop newark192**: its cron jobs (Bulletin.py, bulletinPC32.py and
   gpupdate.py, the last in a user crontab) so admins only edit the new
   copy, and keep newark192's data until the new one has run for a week.
8. **Rotate** the newark192 database login (it was `admin`/`password`) and
   move Space-Track to an AMSAT-owned account (the two secrets, then
   re-run *Deploy*).
