# What the tests of the panel need, for scripts/tests/panel.sh: PHP, MariaDB and rclone as Ubuntu 26.04
# has them, like a server of Mario, and an S3 to send copies to.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends \
        ca-certificates curl git unzip openssh-client rclone mariadb-server mariadb-client composer python3-venv \
        php8.5-cli php8.5-mysql php8.5-sqlite3 php8.5-mbstring php8.5-xml php8.5-curl php8.5-intl php8.5-bcmath php8.5-zip php8.5-gmp >/dev/null \
    && rm -rf /var/lib/apt/lists/* \
    && python3 -m venv /opt/tools && /opt/tools/bin/pip install --quiet --no-cache-dir 'moto[server]>=5,<6' 'openapi-spec-validator>=0.7,<1'
WORKDIR /mario/panel
ENTRYPOINT ["/mario/scripts/tests/panel/run.sh"]
