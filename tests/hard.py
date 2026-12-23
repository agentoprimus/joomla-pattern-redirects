"""Setups that once broke: circles, languages, no URL rewriting, .html, odd CSV files, 50,000 rules. Usage: hard.py j5|j6"""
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
conf(sef_rewrite=1, sef_suffix=0); login = 'index.php?option=com_users&view=login'
ok('page exists', walk('/members'), '^200$')
rules(('exact', '/old', '/members'), ('wildcard', '/*', '/' + login)); ok('catch-all', walk('/nothing'), r'^/\S* > 200$'); ok('catch-all, other rule', walk('/old'), '^/members > 200$')
rules(('wildcard', '/blog/*', f'http://127.0.0.1:{port}/blog/archive/$1'))
ok('no endless growth on another name', walk('/blog/x'), r'^http://127')
site2, site = site, f'http://127.0.0.1:{port}'; ok('ends there', walk('/blog/x'), '^/blog/archive/x > 404$'); site = site2
rules(('exact', '/p', '/q'), ('exact', '/q', '/p')); ok('circle ends', walk('/p'), r'404$'); ok('circle is short', walk('/p').count('>') <= 8, True)
rules(('exact', '/members', '/members-old'), ('exact', '/members-old', '/members')); ok('renamed back', walk('/members-old'), '^/members > 200$')
rules(('wildcard', '/old/*', '/members')); o = browser(); ok('40 old links quickly', {walk(f'/old/{i}', o=o) for i in range(40)}, {'/members > 200'}); ok('the same link 8 times', {walk('/old/x', o=o) for i in range(8)}, {'/members > 200'})
rules(('wildcard', '/oldimg/*', '/new/$1')); o = browser(); ok('40 missing pictures', {walk(f'/oldimg/{i}.png', o=o).count('>') for i in range(40)}, {1})
rules(('wildcard', '/*', 'https://www.site.test/$1', 'always')); ok('behind a TLS proxy', walk('/members', 'www.site.test'), '^200$'); ok('add www', walk('/members', 'site.test'), r'^https://www\.site\.test/members$')
rules(('exact', '/old', '/' + login)); ok('visitor cannot swap the page', walk('/old?view=remind'), r'^/\S* > 200$'); ok('strange parameter', walk('/old?id[]=1&foo[]=x'), r'200$')
rules(('exact', '/old', '/index.php?option=com_content&view=article&id=1')); ok('strange id', walk('/old?id[]=1'), r'(200|404)$')
conf(sef_suffix=1); rules(('wildcard', '/*.html', '/$1', 'always')); ok('suffix, crawler', walk('/members.html', o=urllib.request.build_opener(No)), r'^200$'); ok('suffix circle ends', walk('/members.html'), r'(200|404)$'); conf(sef_suffix=0)
crawler = lambda: urllib.request.build_opener(No)
# Languages: one content language, prefix on
sql("UPDATE #__extensions SET enabled=1, params='{\"remove_default_prefix\":\"0\",\"automatic_change\":\"0\",\"detect_browser\":\"0\"}' WHERE element='languagefilter';")
rules(('wildcard', '/old/*', '/members')); ok('language: old address without prefix', walk('/old/x'), r'/members( > \S+)* > 200$'); ok('language: with prefix', walk('/en/old/x'), r'/members( > \S+)* > 200$')
rules(('wildcard', '/en/*', '/$1')); ok('language: prefix taken off', walk('/en/nothing'), r'404$'); ok('the same, crawler', walk('/en/nothing', o=crawler()), r'404$')
rules(('wildcard', '/en/*', '/$1', 'always')); ok('language: prefix always taken off, crawler', walk('/en/members', o=crawler()), '200$')
rules(('exact', '/summer', '/members', 'always'), ('wildcard', '/win*', 'https://new.example/$1', 'always'), ('exact', '/', '/members', 'always'))
sql("UPDATE #__menu SET published=1 WHERE alias='members';")
for a in ('/summer', '/en/summer', '/'): ok(f'language: always {a}', walk(a), r'/members( > \S+)* > 200$')
ok('language: always, other site', walk('/winter'), r'https://new\.example/ter$')
rules(('exact', '/en/members', '/' + login, 'always')); ok('language: always', walk('/en/members'), r'200$'); ok('language: always, few steps', walk('/en/members').count('>') <= 1, True)
sql("UPDATE #__extensions SET params='{\"remove_default_prefix\":\"1\",\"automatic_change\":\"0\",\"detect_browser\":\"0\"}' WHERE element='languagefilter';")
rules(('exact', '/en/oa', '/members', 'always')); ok('language: default prefix removed', walk('/en/oa'), r'/members > 200$')
rules(('wildcard', '/shop/*', '/en/shop/$1')); ok('language: prefix put on', walk('/shop/x'), r'404$')
sql("UPDATE #__extensions SET enabled=0 WHERE element='languagefilter';")
# No URL rewriting
conf(sef_rewrite=0); rules(('wildcard', '/old/*', '/members'), ('exact', '/pic', '/images/joomla_black.png'), ('exact', '/o2', f'http://www.localhost:{port}/members'), ('exact', '/a', '/index.php/b'), ('exact', '/b', '/index.php/a'))
ok('no rewriting', walk('/index.php/old/x'), '^/index.php/members > 200$'); ok('no rewriting, file', walk('/index.php/pic'), '^/images/joomla_black.png > '); ok('no rewriting, other name of the site', walk('/index.php/o2'), r'^http://www\.localhost:\d+/index\.php/members$'); ok('no rewriting, circle', walk('/index.php/a'), '404$'); conf(sef_rewrite=1)
# Import through the admin
jar = http.cookiejar.CookieJar(); web = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)); admin = site + '/administrator/index.php'
def page(u, data=None, files=None):
    if files is None: body, h = (urllib.parse.urlencode(data).encode() if data else None), {}
    else:
        b = b'----x7'; body = b''.join(b'--' + b + b'\r\nContent-Disposition: form-data; name="' + k.encode() + b'"\r\n\r\n' + v.encode() + b'\r\n' for k, v in data.items())
        body += b''.join(b'--' + b + b'\r\nContent-Disposition: form-data; name="' + k.encode() + b'"; filename="r.csv"\r\nContent-Type: text/csv\r\n\r\n' + v + b'\r\n' for k, v in files.items()) + b'--' + b + b'--\r\n'; h = {'Content-Type': 'multipart/form-data; boundary=----x7'}
    return web.open(urllib.request.Request(u, body, h), timeout=300).read().decode()
def token(h): return re.search(r'name="([0-9a-f]{32})" value="1"', h).group(1)
def msg(h): return re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', ' ', h))
page(admin, {'username': 'dev', 'passwd': 'dev-password-12', 'option': 'com_login', 'task': 'login', token(page(admin)): 1}); imp = admin + '?option=com_patternredirects&view=import'; act = admin + '?option=com_patternredirects'
def preview(raw): return page(act, {'import_from': 'csv', 'import_text': '', 'task': 'import.preview', token(page(imp)): '1'}, {'import_file': raw})
def run(text): return page(act, {'import_from': 'csv', 'import_text': text, 'import_enable': '1', 'task': 'import.run', token(page(imp)): '1'}, {})
rules(); h = preview('/Å-page,/y\n/х,/z\n'.encode()); ok('CSV: Å and Cyrillic', 'Å-page' in h and '/х' in h and '2 rules can be imported' in h, True)
ok('CSV: headings are named', msg(preview(b'old1,new1\nold2,new2\n')), r'1 rules can be imported, 1 can.*old1,new1')

def shown(h):  # submits the form exactly as the browser received it
    import html; return html.unescape(re.search(r'<textarea name="import_text" class="hidden" hidden>(.*?)</textarea>', h, re.S).group(1))
for code in ('latin-1', 'utf-16', 'utf-8-sig'):
    rules(); h = preview('/für,/y\n/gut,/z\n'.encode(code)); ok(f'CSV: {code}', '/für' in h, True); ok(f'CSV: {code}, imported', msg(run(shown(h))), '2 rules added'); ok(f'CSV: {code}, used', walk('/f%C3%BCr'), '^/y > 404$')
rules()
ok('CSV: doubles', msg(preview(b'/A,/x\n/a,/y\n')), r'1 rules can be imported, 1 can.*earlier line')
ok('index.php/*', msg(preview(b'/index.php/*,https://a.org/$1\n')), r'0 rules can be imported, 1 can.*every page')
ok('file over the limit', msg(preview(b'/a,/b\n' * 500000)), r'accepts files up to|accepts at once'); ok('paste over the limit', msg(run('/a,/b\n' * 1700000)), 'accepts at once')
big = ''.join(f'/old/page-{i},/new/page-{i}\n' for i in range(50000)); t = time.time(); h = run(big); t = time.time() - t
ok('50,000 rules', msg(h), '50000 rules added'); ok(f'50,000 rules in {t:.0f} s', t < 20, True); ok('one of them', walk('/old/page-49999'), '^/new/page-49999 > 404$')
t = time.time(); walk('/old/page-7'); ok('fast with 50,000', time.time() - t < 1.5, True)
rules(); print(f'{s}: {bad} of {n} FAILED' if bad else f'{s}: all {n} hard cases ok'); sys.exit(bool(bad))
