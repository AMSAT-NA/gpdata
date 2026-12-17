# Moving off newark192

newark192 is a development server (Joe's); gpdata is its main use. Steps
to move the live service into containers:

1. **Deploy target chosen** and an AMSAT Space-Track account for
   `SPACETRACK_USERNAME` / `SPACETRACK_PASSWORD`.
2. **Fresh dump** on newark192, as a user with access to both databases:
   ```
   mysqldump -u <user> -p --single-transaction --no-tablespaces \
     --databases gpdata sat_tle | gzip > gpdata-dump-$(date +%F).sql.gz
   ```
   Keep it private: it holds user emails and password hashes.
3. **Start the new stack** with real secrets, then load the dump into the
   `db` container:
   ```
   gunzip -c gpdata-dump-*.sql.gz | docker compose exec -T db \
     sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"'
   ```
   The dump's `DROP TABLE IF EXISTS` lines replace the empty tables
   `db/init` created; its `CREATE DATABASE IF NOT EXISTS` keeps the
   databases and their grants.
4. **Check** the bulletins against newark192's (same satellites, epochs at
   least as new) and sign in as an existing admin.
5. **Switch DNS / proxy** for the public URLs, stop the newark192 cron
   jobs (Bulletin.py, bulletinPC32.py and gpupdate.py, the last in a user
   crontab) so the two don't diverge, and keep
   newark192's copy until the new one has run for a week.
6. **Rotate** the newark192 database login (it was `admin`/`password`) and
   the Space-Track credentials once the old copy is retired.
