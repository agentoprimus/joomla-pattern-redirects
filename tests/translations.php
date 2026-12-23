<?php
// Every language has the same texts as English, with the same placeholders
$bad = 0; $n = 0;
foreach (glob(__DIR__ . '/../*/language/*/*.ini') as $file) {
    if (str_contains($file, '/en-GB/')) { continue; }
    $en = parse_ini_file(preg_replace('~/language/[^/]+/~', '/language/en-GB/', $file), false, INI_SCANNER_RAW); $my = parse_ini_file($file, false, INI_SCANNER_RAW);
    if (!$en || !$my || array_keys($en) !== array_keys($my)) { $bad++; echo "FAIL $file: other texts than English: ", implode(' ', array_merge(array_diff_key($en ?: [], $my ?: []) ?: [], array_diff_key($my ?: [], $en ?: []) ?: [])), "\n"; continue; }
    $marks = function (string $t): array { preg_match_all('~%(\d+\$)?[ds]|\$\d|</?\w+>|/index\.php~', $t, $m); sort($m[0]); return $m[0]; };
    foreach ($en as $key => $text) { $n++; if ($marks($text) !== $marks($my[$key])) { $bad++; echo "FAIL $file $key\n"; } }
}
echo $bad ? "$bad translations FAILED\n" : "all $n translated texts ok\n"; exit($bad ? 1 : 0);
