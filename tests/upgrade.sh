#!/bin/bash
# From the first release to the package in dist: rules, options and a switched-off plugin stay; removing it leaves nothing. Usage: upgrade.sh j5|j6 (removes the extension and its rules!)
cd "$(dirname "$0")/.."; P="podman --cgroup-manager=cgroupfs"; s=$1; port=$([ $s = j5 ] && echo 8095 || echo 8096); bad=0
J(){ $P exec pr-$s sh -c "cd /var/www/html; $1"; }
pre=$(J "grep -oP \"dbprefix = '\K[^']+\" configuration.php")
q(){ if [ $s = j5 ]; then $P exec pr-my mariadb -uroot -pdevroot -N joomla -e "$1" | tr '\t' '|'; else $P exec pr-pg psql -U postgres -qAt joomla -c "$1"; fi; }
is(){ [ "$2" = "$3" ] || { bad=1; echo "FAIL $s $1: got '$2', want '$3'"; }; }
rm_ext(){ id=$(q "SELECT extension_id FROM ${pre}extensions WHERE element='pkg_patternredirects'"); [ -n "$id" ] && J "php cli/joomla.php extension:remove -n $id >/dev/null"; }
go(){ sleep 3; curl -s -o /dev/null -w '%{http_code} %{redirect_url}' localhost:$port/wiki/a; }
rm_ext; J "php cli/joomla.php extension:install --url=https://github.com/agentoprimus/joomla-pattern-redirects/releases/download/v0.1.0/pkg_patternredirects_v0.1.0.zip >/dev/null; chown -R www-data ."
q "INSERT INTO ${pre}patternredirects_rules (type,source,source_key,target,code,always,published,ordering,comment,created) VALUES ('wildcard','/wiki/*','','/docs/\$1',301,0,1,1,'my note','2026-01-01 00:00:00')"
q "UPDATE ${pre}extensions SET params='{\"mine\":\"1\"}' WHERE element='com_patternredirects'"
is 'before' "$(go)" "301 http://localhost:$port/docs/a"
$P cp dist/*.zip pr-$s:/tmp/p.zip; up(){ J "php cli/joomla.php extension:install --path=/tmp/p.zip >/dev/null; chown -R www-data ."; }; up
is 'after' "$(go)" "301 http://localhost:$port/docs/a"
is 'rule' "$(q "SELECT source,target,comment FROM ${pre}patternredirects_rules")" '/wiki/*|/docs/$1|my note'
is 'options' "$(q "SELECT params FROM ${pre}extensions WHERE element='com_patternredirects'")" '{"mine":"1"}'
q "UPDATE ${pre}extensions SET enabled=0 WHERE element='patternredirects'"; up
is 'plugin stays off' "$(q "SELECT enabled FROM ${pre}extensions WHERE element='patternredirects'")" 0
rm_ext
for t in "extensions WHERE element" "menu WHERE link" "assets WHERE name"; do is "left in $t" "$(q "SELECT count(*) FROM ${pre}$t LIKE '%patternredirects%'")" 0; done
is 'tables left' "$(q "SELECT count(*) FROM information_schema.tables WHERE table_name LIKE '%patternredirects%'")" 0
is 'files left' "$(J "find . -iname '*patternredirects*' -not -path './administrator/cache/*' | wc -l")" 0; is 'removed' "$(go)" '404 '
[ $bad = 0 ] && echo "$s: update and removal ok"; exit $bad
