#!/bin/sh
# Runs once, on an empty data volume, before 01-schema.sql. The image has
# already created MARIADB_DATABASE (gpdata) and MARIADB_USER with access to
# it; this adds the element-history database and gives the same user
# access to it.
#
# Connect over the init server's socket. The deploy's .env (shared by both
# containers) sets MYSQL_HOST=db, which the mariadb client reads as its
# default host; the init server has no network, so without -hlocalhost
# this fails, the container restarts and MariaDB treats the half-made
# database as finished (no sat_tle). Password through MYSQL_PWD: the
# random root password can hold any symbol.
set -e
HISTORY_DB="${MYSQL_HISTORY_DATABASE:-sat_tle}"
MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -hlocalhost <<SQL
CREATE DATABASE IF NOT EXISTS \`$HISTORY_DB\` DEFAULT CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON \`$HISTORY_DB\`.* TO '$MARIADB_USER'@'%';
SQL
