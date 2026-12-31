# The local demo of Mario: MariaDB, the panel and an SFTP destination in one container.
# Not for production: scripts/autoinstall.sh sets up a server.
FROM ubuntu:26.04

ENV DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends \
        ca-certificates curl git unzip openssh-client rclone mariadb-server mariadb-client composer supervisor \
        php8.5-cli php8.5-mysql php8.5-sqlite3 php8.5-mbstring php8.5-xml php8.5-curl php8.5-intl php8.5-bcmath php8.5-zip php8.5-gmp \
    && rm -rf /var/lib/apt/lists/*

COPY panel/composer.json panel/composer.lock /mario/panel/
RUN cd /mario/panel && composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader

COPY . /mario
RUN cd /mario/panel && composer install --no-dev --no-interaction --no-progress --optimize-autoloader

EXPOSE 8098 3306
VOLUME /state
CMD ["/mario/demo/start.sh"]
