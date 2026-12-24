#!/bin/sh
# Web container entrypoint: makes sure the bulletins exist, starts the job
# scheduler in the background, then hands over to the official PHP image's
# entrypoint and Apache.
#
# Jobs run as www-data, which owns the bulletin output directories.
# GPDATA_SCHEDULER=off skips the scheduler (CI smoke tests).
set -e

mkdir -p /var/log/gpdata
chown www-data:www-data /var/log/gpdata
touch /var/log/gpdata/signin.log
chown www-data:www-data /var/log/gpdata/signin.log
# Last-success record of the Space-Track update (run-gpupdate.sh), read by
# health.php. A host mount on azure193, so it can arrive owned by root.
mkdir -p "${GPDATA_STATE_DIR:-/var/lib/gpdata}"
chown www-data:www-data "${GPDATA_STATE_DIR:-/var/lib/gpdata}"

# A new container has no bulletins until the next scheduled run, so write
# them now. Failure (e.g. the database still starting) isn't fatal: the
# schedule tries again.
setpriv --reuid=www-data --regid=www-data --init-groups \
    /opt/gpdata/bin/generate-bulletins.sh \
    || echo "entrypoint: first bulletin run failed; the schedule will retry" >&2

if [ "${GPDATA_SCHEDULER:-on}" != "off" ]; then
    setpriv --reuid=www-data --regid=www-data --init-groups \
        supercronic /etc/gpdata/crontab &
    # Download counts for the landing page's chart, so a new deployment
    # doesn't wait for the schedule. In the background: the site doesn't
    # depend on them.
    setpriv --reuid=www-data --regid=www-data --init-groups \
        /opt/gpdata/venv/bin/python /opt/gpdata/jobs/traffic.py &
fi

exec docker-php-entrypoint "$@"
