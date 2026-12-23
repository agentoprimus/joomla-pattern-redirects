"""Two languages, English and a copy of it called German, with and without the default prefix. Usage: languages.py j5|j6"""
import hashlib, http.cookiejar, re, subprocess, sys, time, urllib.error, urllib.parse, urllib.request
s = sys.argv[1]; port = {'j5': 8095, 'j6': 8096}[s]; site = f'http://localhost:{port}'; bad = n = 0
def sh(*a, inp=None): return subprocess.run(['podman', '--cgroup-manager=cgroupfs', *a], input=inp, capture_output=True, text=True).stdout
pre = re.search(r"dbprefix = '([^']+)", sh('exec', f'pr-{s}', 'cat', '/var/www/html/configuration.php')).group(1)
def sql(q):
    q = q.replace('#__', pre)
    return sh('exec', '-i', 'pr-my', 'mariadb', '-uroot', '-pdevroot', '-N', 'joomla', inp=q) if s == 'j5' else sh('exec', '-i', 'pr-pg', 'psql', '-qAt', '-U', 'postgres', 'joomla', inp=q)
def conf(**k):
    for a, b in k.items(): sh('exec', '-u', 'www-data', f'pr-{s}', 'php', '/var/www/html/cli/joomla.php', 'config:set', f'{a}={b}')
    time.sleep(3)  # PHP keeps the old configuration for two seconds
def ok(what, got, want):
    global bad, n; n += 1
    if not (re.search(want, str(got)) if isinstance(want, str) else got == want): bad += 1; print(f'FAIL {what}\n  got  {str(got)[:500]}\n  want {want}')
def rules(*rs):
    sql('DELETE FROM #__patternredirects_rules;')
    for i, (t, a, b, *x) in enumerate(rs):
        key = hashlib.md5(urllib.parse.unquote(a).lower().rstrip('/').encode()).hexdigest() if t == 'exact' else ''
        sql(f"INSERT INTO #__patternredirects_rules (type,source,source_key,target,code,always,published,ordering,created) VALUES ('{t}','{a}','{key}','{b}',301,{int('always' in x)},1,{i+1},'2026-01-01 00:00:00');")
class No(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None
def browser(): return urllib.request.build_opener(No, urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def walk(path, host=None, most=20, o=None):
    """Follows redirects like a browser, with cookies. Returns the steps and the last status."""
    o = o or browser(); u, steps = site + path, []
    for _ in range(most):
        try: r = o.open(urllib.request.Request(u, headers={'Host': host} if host else {}))
        except urllib.error.HTTPError as e: r = e
        if r.status not in (301, 302, 303, 307, 308): return ' > '.join(steps + [str(r.status)])
        l = r.headers['Location']; steps.append(l.replace(site, ''))
        if not l.startswith((site, '/')): return ' > '.join(steps)
        u = urllib.parse.urljoin(u, l)
    return 'ENDLESS ' + ' > '.join(steps[:6])
# A public page at /members
sql("DELETE FROM #__menu WHERE alias='members'; ")
row = {'menutype': "'mainmenu'", 'title': "'Members'", 'alias': "'members'", 'note': "''", 'path': "'members'", 'link': "'index.php?option=com_users&view=login'", 'type': "'component'", 'published': '1', 'parent_id': '1', 'level': '1', 'component_id': "(SELECT extension_id FROM #__extensions WHERE element='com_users' AND type='component')", 'access': '1', 'img': "''", 'template_style_id': '0', 'params': "'{}'", 'lft': '900', 'rgt': '901', 'home': '0', 'language': "'*'", 'client_id': '0', 'browserNav': '0'}
c = list(row); quote = (lambda x: f'`{x}`') if s == 'j5' else (lambda x: f'"{x}"')
sql(f"INSERT INTO #__menu ({','.join(map(quote, c))}) VALUES ({','.join(row[k] for k in c)});")

sql("DELETE FROM #__menu WHERE alias IN ('members','mitglieder','start-de','start-en');")
def page(alias, lang, home=0, link='index.php?option=com_users&view=login'):
    r = dict(row, title=f"'{alias}'", alias=f"'{alias}'", path=f"'{alias}'", language=f"'{lang}'", home=str(home), link=f"'{link}'")
    c = list(r); sql(f"INSERT INTO #__menu ({','.join(map(quote, c))}) VALUES ({','.join(r[k] for k in c)});")
page('members','en-GB'); page('mitglieder','de-DE'); page('start-de','de-DE',1); page('start-en','en-GB',1)
L = {'lang_code':"'de-DE'",'title':"'Deutsch'",'title_native':"'Deutsch'",'sef':"'de'",'image':"'de_de'",'description':"''",'metadesc':"''",'sitename':"''",'published':'1','access':'1','ordering':'2','asset_id':'0'}
sql("DELETE FROM #__languages WHERE lang_code='de-DE';"); sql(f"INSERT INTO #__languages ({','.join(L)}) VALUES ({','.join(L.values())});")
E = {'package_id':'0','name':"'German'",'type':"'language'",'element':"'de-DE'",'folder':"''",'client_id':'0','enabled':'1','access':'1','protected':'0','manifest_cache':"'{}'",'params':"'{}'",'custom_data':"''"}
sql("DELETE FROM #__extensions WHERE element='de-DE';"); sql(f"INSERT INTO #__extensions ({','.join(E)}) VALUES ({','.join(E.values())});")
sh('exec', f'pr-{s}', 'sh', '-c', 'cd /var/www/html/language; rm -rf de-DE; cp -r en-GB de-DE; sed -i "s/en-GB/de-DE/g;s/English (en-GB)/German/" de-DE/langmetadata.xml; sed -i s/En_GBLocalise/De_DELocalise/ de-DE/localise.php; chown -R www-data de-DE')
bad = count = 0
for remove in (0, 1):
    sql("UPDATE #__extensions SET enabled=1, params='{\"remove_default_prefix\":\"%d\",\"automatic_change\":\"0\",\"detect_browser\":\"0\",\"lang_cookie\":\"0\"}' WHERE element='languagefilter';" % remove)
    where = f'{s}, default prefix ' + ('removed' if remove else 'kept')
    for always in ((), ('always',)):
        rules(('wildcard','/old/*','/en/members',*always), ('wildcard','/de/alt/*','/de/mitglieder',*always), ('wildcard','/en/x/*','/de/mitglieder',*always), ('exact','/de/swap','/en/members',*always))
        for a, page in (('/old/1','members'), ('/en/old/1','members'), ('/de/old/1','members'), ('/de/alt/1','/de/mitglieder'), ('/en/x/1','/de/mitglieder'), ('/de/swap','members'), ('/alt/1',None), ('/de/nothing',None)):
            for who, o in (('browser', None), ('crawler', urllib.request.build_opener(No))):
                count += 1; w = walk(a, o=o); steps = w.split(' > ')
                good = steps[-1] == '404' if page is None else steps[-1] == '200' and len(steps) > 1 and steps[-2].endswith(page) and len(steps) <= 5
                if not good: bad += 1; print('FAIL', where, 'always' if always else 'normal', who, a, '=>', w)
# Leave the site with one language again
rules(); sql("DELETE FROM #__menu WHERE alias IN ('members','mitglieder','start-de','start-en');"); sql("DELETE FROM #__languages WHERE lang_code='de-DE';"); sql("DELETE FROM #__extensions WHERE element='de-DE';"); sql("UPDATE #__extensions SET enabled=0 WHERE element='languagefilter';")
print(f'{s}: ' + (f'{bad} of {count} language cases FAILED' if bad else f'all {count} language cases ok')); sys.exit(bool(bad))
