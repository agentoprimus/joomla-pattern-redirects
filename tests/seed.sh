#!/bin/bash
# Rules and old-tool tables in both test sites. j6 gets the table of ReDJ 1.7.2, which had fewer columns. DB prefix is read from configuration.php.
P="podman --cgroup-manager=cgroupfs"
for s in j5 j6; do
pre=$($P exec pr-$s sh -c "grep -oP \"dbprefix = '\K[^']+\" /var/www/html/configuration.php")
if [ $s = j5 ]; then bs='\\'; q(){ $P exec -i pr-my mariadb -uroot -pdevroot joomla; }; else bs='\'; q(){ $P exec -i pr-pg psql -q -U postgres joomla; }; fi
q <<S
UPDATE ${pre}extensions SET enabled = 0 WHERE element = 'guidedtours';
DELETE FROM ${pre}patternredirects_rules;
DROP TABLE IF EXISTS ${pre}redj_redirects;
CREATE TABLE IF NOT EXISTS ${pre}redj_redirects (id int, fromurl varchar(255), tourl varchar(255), skip varchar(255), skip_usergroups text, redirect int, request_only int, comment varchar(255), ordering int, published int);
DELETE FROM ${pre}redj_redirects;
INSERT INTO ${pre}redj_redirects VALUES (1,'^/shop/(.*)','/index.php','','',301,1,'Old shop',1,1),(2,'^/kontakt${bs}.html\$','/contact','','',301,1,'',2,1),(3,'^/x\$','{path}','','',301,1,'',3,1),(4,'^/off\$','/y','','',301,1,'',4,0);
$([ $s = j6 ] && for c in skip skip_usergroups comment; do echo "ALTER TABLE ${pre}redj_redirects DROP COLUMN $c;"; done; :)
CREATE TABLE IF NOT EXISTS ${pre}sh404sef_aliases (id int, newurl varchar(255), alias varchar(255), type int, target_type int, ordering int, state int);
DELETE FROM ${pre}sh404sef_aliases;
INSERT INTO ${pre}sh404sef_aliases VALUES (1,'docs/{*}','wiki/{*}',1,0,1,1),(2,'canon','c',0,1,2,1);
CREATE TABLE IF NOT EXISTS ${pre}sh404sef_urls (id int, oldurl varchar(255), newurl varchar(255));
DELETE FROM ${pre}sh404sef_urls;
INSERT INTO ${pre}sh404sef_urls VALUES (1,'News/hello.html','index.php?option=com_content&id=1&lang=en&view=article'),(2,'wp-login.php','');
CREATE TABLE IF NOT EXISTS ${pre}sefmoved_bak (id int, old varchar(255), new varchar(255));
DELETE FROM ${pre}sefmoved_bak;
INSERT INTO ${pre}sefmoved_bak VALUES (1,'moved-a.html','contact');
S
done
