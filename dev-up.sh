#!/bin/bash
# Test sites on 127.0.0.1: Joomla 5 (MariaDB) :8095, Joomla 6 (PostgreSQL) :8096. "./dev-up.sh down" removes them. "./dev-up.sh nginx": the Joomla 5 site on nginx + PHP-FPM instead of Apache. "DB=docker.io/library/mysql:8.4 ./dev-up.sh": Joomla 5 on MySQL.
P="podman --cgroup-manager=cgroupfs"
$P rm -f -v -t 1 pr-ng pr-j5 pr-j6 pr-my pr-pg >/dev/null 2>&1; $P network rm pr >/dev/null 2>&1; $P volume rm pr-www >/dev/null 2>&1
[ "$1" = down ] && exit
$P network create pr >/dev/null
$P run -d --rm --name pr-my --network pr -e MARIADB_ROOT_PASSWORD=devroot -e MARIADB_DATABASE=joomla -e MYSQL_ROOT_PASSWORD=devroot -e MYSQL_DATABASE=joomla ${DB:-docker.io/library/mariadb:11.4} >/dev/null
$P run -d --rm --name pr-pg --network pr -e POSTGRES_PASSWORD=devroot -e POSTGRES_DB=joomla docker.io/library/postgres:16-alpine >/dev/null
sleep 12
case $DB in *mysql*) sleep 25; $P exec pr-my ln -s /usr/bin/mysql /usr/local/bin/mariadb;; esac  # the tests call the client "mariadb"
A="-e JOOMLA_SITE_NAME=Test -e JOOMLA_ADMIN_USER=Dev -e JOOMLA_ADMIN_USERNAME=dev -e JOOMLA_ADMIN_PASSWORD=dev-password-12 -e JOOMLA_ADMIN_EMAIL=dev@example.com -e JOOMLA_DB_NAME=joomla -e JOOMLA_DB_PASSWORD=devroot"
if [ "$1" = nginx ]; then
  $P run -d --rm --name pr-j5 --network pr -v pr-www:/var/www/html $A -e JOOMLA_DB_HOST=pr-my -e JOOMLA_DB_USER=root docker.io/library/joomla:5-php8.3-fpm >/dev/null
  $P run -d --rm --name pr-ng --network pr -p 127.0.0.1:8095:80 -v pr-www:/var/www/html:ro -v "$PWD/tests/nginx.conf:/etc/nginx/conf.d/default.conf:ro" docker.io/library/nginx:alpine >/dev/null; exit
fi
$P run -d --rm --name pr-j5 --network pr -p 127.0.0.1:8095:80 $A -e JOOMLA_DB_HOST=pr-my -e JOOMLA_DB_USER=root docker.io/library/joomla:5-apache >/dev/null
$P run -d --rm --name pr-j6 --network pr -p 127.0.0.1:8096:80 $A -e JOOMLA_DB_TYPE=pgsql -e JOOMLA_DB_HOST=pr-pg -e JOOMLA_DB_USER=postgres docker.io/library/joomla:6-apache >/dev/null
