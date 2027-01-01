# What the tests of the panel need, for scripts/tests/panel.sh: PHP, MariaDB and rclone as Ubuntu 26.04
# has them, like a server of Mario, and an S3 to send copies to. A newer PHP than Ubuntu's (--build-arg PHP=8.6)
# comes from packages.sury.org: only here, to know that the panel is ready for it. Servers keep Ubuntu's.
FROM ubuntu:26.04
ARG PHP=8.5
ENV DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends ca-certificates curl >/dev/null \
    && if [ "$PHP" != 8.5 ]; then \
        curl -fsSLo /tmp/keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb && dpkg -i /tmp/keyring.deb >/dev/null \
        && echo 'deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ resolute main' > /etc/apt/sources.list.d/php.list \
        && apt-get update -qq; fi \
    && apt-get install -y -qq --no-install-recommends \
        git unzip openssh-client rclone mariadb-server mariadb-client composer python3-venv \
        "php$PHP-cli" "php$PHP-mysql" "php$PHP-sqlite3" "php$PHP-mbstring" "php$PHP-xml" "php$PHP-curl" "php$PHP-intl" "php$PHP-bcmath" "php$PHP-zip" "php$PHP-gmp" >/dev/null \
    && update-alternatives --set php "/usr/bin/php$PHP" >/dev/null \
    && rm -rf /var/lib/apt/lists/* \
    && python3 -m venv /opt/tools && /opt/tools/bin/pip install --quiet --no-cache-dir 'moto[server]>=5,<6' 'openapi-spec-validator>=0.7,<1'
WORKDIR /mario/panel
ENTRYPOINT ["/mario/scripts/tests/panel/run.sh"]
