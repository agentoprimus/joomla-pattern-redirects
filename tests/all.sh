#!/bin/bash
# Unit tests, then the browser test on both sites (start them with ./dev-up.sh)
cd "$(dirname "$0")/.."; P="podman --cgroup-manager=cgroupfs"; S=${SHOTS:-shots}; mkdir -p $S
$P run --rm -v $PWD:/x:ro --entrypoint sh docker.io/library/joomla:5-apache -c 'php /x/tests/engine.php && php /x/tests/converter.php && php /x/tests/translations.php' || exit 1
./build.sh >/dev/null || exit 1
for s in j5 j6; do $P cp dist/*.zip pr-$s:/tmp/p.zip; $P exec pr-$s sh -c 'cd /var/www/html && for id in $(php cli/joomla.php extension:list 2>/dev/null | awk "/Pattern Redirects .*package/{print \$3}"); do php cli/joomla.php extension:remove -n $id; done | grep -E "OK|ERROR"; php cli/joomla.php extension:install --path=/tmp/p.zip | grep -E "OK|ERROR"; chown -R www-data .'; done
tests/seed.sh 2>/dev/null; r=0; for p in 8095 8096; do node tests/site.mjs $p $S || r=1; done; for s in j5 j6; do python3 tests/hard.py $s || r=1; python3 tests/languages.py $s || r=1; tests/upgrade.sh $s || r=1; done; exit $r
