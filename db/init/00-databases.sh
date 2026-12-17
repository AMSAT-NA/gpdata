#!/bin/sh
# Runs once, on an empty data volume, before 01-schema.sql. The image has
# already created MARIADB_DATABASE (gpdata) and MARIADB_USER with access to
# it; this adds the element-history database and gives the same user
# access to it.
set -e
HISTORY_DB="${MYSQL_HISTORY_DATABASE:-sat_tle}"
mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS \`$HISTORY_DB\` DEFAULT CHARACTER SET utf8mb4;
GRANT ALL PRIVILEGES ON \`$HISTORY_DB\`.* TO '$MARIADB_USER'@'%';
SQL
