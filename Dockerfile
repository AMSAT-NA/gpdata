# The gpdata web container: the PHP site (web/), the bulletin generator
# (jobs/Bulletin.py) and the scheduler that runs it twice a day.
# The database is a separate container (mariadb, see docker-compose.yml).
FROM php:8.6-apache@sha256:17e914da4f48db2a395f3a9e69206cd311b2d8dfdebc802477a31a69a246ecff

RUN docker-php-ext-install mysqli \
    && apt-get update \
    && apt-get install -y --no-install-recommends curl python3 python3-venv \
    && rm -rf /var/lib/apt/lists/*

# mbstring: Parsedown (the site banner) needs it, and the PHP 8.6 images no
# longer include it (same fix as satellite-status).
RUN php -m | grep -qx mbstring \
    || { docker-php-ext-configure mbstring --disable-mbregex && docker-php-ext-install mbstring; }

# PHP's production settings: errors go to the container logs, not to
# visitors. The official image ships no php.ini.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# TLS ends at Traefik. Take Apache's own redirects' scheme and host from
# SITE_URL (as satellite-status does), and the visitor's address from
# X-Forwarded-For, so the sign-in log records the real client for
# fail2ban rather than Traefik's address. Only proxies on private
# networks (the Docker networks) are trusted to set the header.
RUN sed -i 's|^<VirtualHost \*:80>$|&\n\tServerName ${SITE_URL}\n\tUseCanonicalName On|' \
        /etc/apache2/sites-available/000-default.conf \
    && grep -q 'ServerName ${SITE_URL}' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
        'RemoteIPHeader X-Forwarded-For' \
        'RemoteIPInternalProxy 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16' \
        > /etc/apache2/conf-available/remoteip.conf \
    && a2enmod remoteip && a2enconf remoteip

# Serve .tle and .kvn as text: Apache has no type for either.
RUN echo 'AddType text/plain .tle .kvn' > /etc/apache2/conf-available/gpdata-types.conf \
    && a2enconf gpdata-types

# Scheduler: supercronic runs the crontab as a child of the entrypoint,
# passes the container's environment to jobs and logs each run to stdout.
# Same version and checksum as satellite-status.
ENV SUPERCRONIC_URL=https://github.com/aptible/supercronic/releases/download/v0.2.44/supercronic-linux-amd64 \
    SUPERCRONIC_SHA1SUM=6eb0a8e1e6673675dc67668c1a9b6409f79c37bc \
    SUPERCRONIC=supercronic-linux-amd64
RUN curl -fsSLO "$SUPERCRONIC_URL" \
    && echo "${SUPERCRONIC_SHA1SUM}  ${SUPERCRONIC}" | sha1sum -c - \
    && chmod +x "$SUPERCRONIC" \
    && mv "$SUPERCRONIC" "/usr/local/bin/${SUPERCRONIC}" \
    && ln -s "/usr/local/bin/${SUPERCRONIC}" /usr/local/bin/supercronic

# Bulletin generator, outside the web root.
COPY jobs/requirements.txt /opt/gpdata/jobs/requirements.txt
RUN python3 -m venv /opt/gpdata/venv \
    && /opt/gpdata/venv/bin/pip install --no-cache-dir -r /opt/gpdata/jobs/requirements.txt
COPY jobs/ /opt/gpdata/jobs/
COPY docker/bin/ /opt/gpdata/bin/
COPY docker/crontab /etc/gpdata/crontab
COPY docker/docker-entrypoint.sh /usr/local/bin/gpdata-entrypoint

# Shared PHP code outside the web root (/var/www/lib), then the site.
COPY lib/ /var/www/lib/
COPY web/ /var/www/html/
# The jobs run as www-data, whose home (/var/www) it can't write. The
# spacetrack library caches in $XDG_CACHE_HOME (platformdirs), so give it
# a directory of its own; without it gpupdate.py fails with
# "Permission denied: '/var/www/.cache'".
ENV XDG_CACHE_HOME=/var/cache/gpdata
RUN mkdir -p /var/www/html/tle/current /var/www/html/gpdata/current /var/log/gpdata /var/lib/gpdata /var/cache/gpdata \
    && chown -R www-data:www-data /var/www/html/tle /var/www/html/gpdata /var/log/gpdata /var/lib/gpdata /var/cache/gpdata

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS -o /dev/null http://localhost/verify.php || exit 1

ENTRYPOINT ["gpdata-entrypoint"]
CMD ["apache2-foreground"]
