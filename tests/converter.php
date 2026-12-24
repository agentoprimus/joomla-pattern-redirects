<?php
define('_JEXEC', 1);
foreach (['Engine', 'Converter'] as $c) require __DIR__ . "/../com_patternredirects/src/Engine/$c.php";
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\{Converter, Engine};
$bad = 0; $n = 0;
function is(string $what, mixed $got, mixed $want): void { global $bad, $n; $n++; if ($got !== $want) { $bad++; echo "FAIL $what\n  got  ", json_encode($got, 320), "\n  want ", json_encode($want, 320), "\n"; } }
function s(array|string $r): string { return is_string($r) ? $r : "$r[type] $r[source] > $r[target] $r[code]"; }
function redj(string $from, string $to, array $x = []): string { return s(Converter::redj($x + ['fromurl' => $from, 'tourl' => $to, 'skip' => '', 'skip_usergroups' => '', 'request_only' => 1, 'redirect' => 301, 'comment' => ''])); }
function sh(string $a, string $to, array $x = []): array|string { return Converter::sh404Alias($x + ['alias' => $a, 'newurl' => $to]); }
function run(array|string $r, string $address): ?string { if (is_string($r)) return $r; if ($r['target'][0] !== '/') $r['target'] = '/' . $r['target']; if ($r['type'] !== 'regex') $r['source'] = '/' . ltrim($r['source'], '/'); $x = (new Engine([$r + ['id' => 1, 'order' => 1, 'always' => false]]))->resolve($address); return $x['location'] ?? null; }
is('csv', s(Converter::csv(['/a', '/b'])), 'exact /a > /b 301');
is('csv wildcard', s(Converter::csv(['/a/*', '/b/$1', '302'])), 'wildcard /a/* > /b/$1 302');
is('csv type', s(Converter::csv(['^/a$', '/b', '', 'regex'])), 'regex ^/a$ > /b 301');
is('redj literal', redj('^/old/page\.html$', '/new'), 'exact /old/page.html > /new 301');
is('redj pattern', redj('^/old/', '/new'), 'regex ^/old/ > /new 301');
is('redj class is not literal', redj('^/old/\d$', '/new'), 'regex ^/old/\d$ > /new 301');
is('redj dot is not literal', redj('^/a.b$', '/new'), 'regex ^/a.b$ > /new 301');
is('redj site', redj('^/a$', 'http://{siteurl}/b'), 'exact /a > /b 301');
is('redj macro', redj('^/a$', '{path}/b'), 'macro');
is('redj skip', redj('^/a$', '/b', ['skip' => 'x']), 'conditions');
is('redj full', redj('a', '/b', ['request_only' => 0]), 'full_address');
is('redj 200', redj('^/a$', '/b', ['redirect' => 200]), 'not_redirect');
is('redj 1.7.2 had fewer columns', s(Converter::redj(['fromurl' => '^/a$', 'tourl' => '/b', 'redirect' => 307, 'request_only' => 1])), 'exact /a > /b 307');
is('redj sees the query', Converter::redj(['fromurl' => 'print=1$', 'tourl' => '/p', 'skip' => '', 'request_only' => 1, 'redirect' => 301])['with_query'], 1);
is('redj index.php', redj('^/index.php/foo', '/b'), 'regex ^/foo > /b 301'); is('redj index[.]php', redj('^/index[.]php/foo', '/b'), 'regex ^/foo > /b 301'); is('redj escaped', redj('^/index\\.php/foo$', '/b'), 'exact /foo > /b 301');
is('redj folder', s(Converter::redj(['fromurl' => '^/sub/old$', 'tourl' => '/b', 'skip' => '', 'request_only' => 1, 'redirect' => 301], '/sub')), 'exact /old > /b 301');
is('redj encoded', redj('^/a%20b$', '/b', ['decode_url' => 0]), 'encoded');
is('sh regex, two starts', run(sh('~^old2|^older2~', 'new'), '/older2'), '/new'); is('sh regex, tilde', run(sh('~^u/\\~(.+)$~', 'u/{$1}'), '/u/~x'), '/u/x');
is('sh exact', run(sh('old.html', 'index.php?option=com_content&amp;id=5'), '/old.html'), '/index.php?option=com_content&id=5');
is('sh star', run(sh('wiki/{*}', 'docs/{*}'), '/wiki/a/b'), '/docs/a/b');
is('sh from the end', run(sh('{*}/x/{*}', 'docs/{*}'), '/a/x/b'), '/docs/b');
is('sh one letter', run(sh('p{?}.html', 'q/{?}'), '/p7.html'), '/q/7');
is('sh one letter, two', run(sh('p{?}.html', 'q/{?}'), '/p77.html'), null);
is('sh regex', run(sh('~^old/(\d+)$~i', 'new/{$1}'), '/old/12'), '/new/12');
is('sh home', run(sh('start.html', 'index.php?' . md5('x')), '/start.html'), '/');
is('sh canonical', sh('a', 'b', ['target_type' => 1]), 'not_redirect');
is('sh too many', sh('a/{*}', '{*}/{*}'), 'macro');
is('page', s(Converter::page('news/a.html', 'index.php?option=com_content&id=5', '12')), 'exact news/a.html > index.php?option=com_content&id=5&Itemid=12 301');
is('page, not found entry', s(Converter::page('wp-login.php', '')), 'no_page');
echo $bad ? "$bad of $n FAILED\n" : "all $n ok\n"; exit($bad ? 1 : 0);
