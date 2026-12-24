<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Engine;

\defined('_JEXEC') or die;

/**
 * Turns rules of other redirect tools into rules for this one. Reads plain arrays, so it can be tested alone.
 * Every method returns a rule (type, source, target, code, comment) or a string: the key of the reason why not.
 */
final class Converter
{
    /** Files from Excel are often not UTF-8. */
    public static function utf8(string $text): string
    {
        if (preg_match('/^(\xFF\xFE|\xFE\xFF)/', $text)) {
            return mb_convert_encoding(substr($text, 2), 'UTF-8', $text[0] === "\xFF" ? 'UTF-16LE' : 'UTF-16BE');
        }

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /** A line of a CSV file: from, to, code (optional), type (optional). Also Joomla's own "from|to". */
    public static function csv(array $row): array|string
    {
        $row    = array_map(static fn ($v): string => trim((string) $v), $row);
        $source = $row[0] ?? '';
        $code   = (int) (($row[2] ?? '') === '' ? 301 : $row[2]);
        $type   = strtolower($row[3] ?? '') ?: (str_contains($source, '*') ? 'wildcard' : 'exact');

        return ['type' => $type, 'source' => $source, 'target' => $row[1] ?? '', 'code' => $code, 'comment' => ''];
    }

    /** ReDJ: every rule is an expression, matched against path and query. Older versions, such as 1.7.2, had fewer columns. */
    public static function redj(array $row, string $folder = ''): array|string
    {
        $row   += ['skip' => '', 'request_only' => 1, 'redirect' => 301];
        $target = str_replace(['http://{siteurl}', 'https://{siteurl}', '{scheme}://{siteurl}'], '', trim((string) $row['tourl']));

        if (trim((string) $row['skip']) !== '' || trim((string) ($row['skip_usergroups'] ?? '')) !== '') {
            return 'conditions';
        }

        if ((int) $row['request_only'] === 0) {
            return 'full_address';
        }

        if (!\in_array((int) $row['redirect'], [301, 302, 303, 307, 308], true)) {
            return 'not_redirect';
        }

        if (preg_match('/\{\w|\$\{/', $target)) {
            return 'macro';
        }

        $source = trim((string) $row['fromurl']);

        if ((int) ($row['decode_url'] ?? 1) === 0 && str_contains($source, '%')) {
            return 'encoded';
        }

        // Addresses are compared without the site's folder and without "/index.php"
        $source  = preg_replace('~^\^' . preg_quote($folder, '~') . '/(index(\\\\\.|\.|\[\.\])php/)?~', '^/', $source);
        $literal = preg_match('~^\^/?((?:[\w/%=&-]|\\\\.)*)\$$~', $source, $m) && !preg_match('/\\\\[a-z0-9]/i', $m[1]) ? '/' . stripslashes($m[1]) : null;

        return [
            'type'    => $literal === null ? 'regex' : 'exact',
            'source'  => $literal ?? $source,
            // ReDJ knew no captures: "$1" would be plain text
            'target'  => $target === '' ? '/' : $target,
            'code'    => (int) $row['redirect'] === 303 ? 302 : (int) $row['redirect'],
            'comment' => (string) ($row['comment'] ?? ''),
            'with_query' => $literal === null ? 1 : 0, // It compared path and query
        ];
    }

    /** sh404SEF, aliases: exact, with {*} and {?}, or an expression between ~ and ~. */
    public static function sh404Alias(array $row): array|string
    {
        if ((int) ($row['target_type'] ?? 0) !== 0) {
            return 'not_redirect';
        }

        $source = trim((string) $row['alias']);
        $target = str_replace('&amp;', '&', trim((string) $row['newurl']));
        $caught = preg_match_all('/\{[*?]\}/', $source);
        $wanted = preg_match_all('/\{[*?]\}/', $target);
        $type   = 'exact';

        // sh404SEF's code for the home page
        if (preg_match('/^index\.php\?[0-9a-f]{32}$/', $target)) {
            $target = '/';
        }

        if ($source !== '' && $source[0] === '~') {
            if (!preg_match('/^~(.*)~[a-zA-Z]*$/s', $source, $m)) {
                return 'regex';
            }

            // It compared without the first slash
            $type   = 'regex';
            $source = preg_replace('/(^|[|(])\^(?!\/)/', '$1^/', $m[1]);
            $target = preg_replace('/\{\$(\d{1,2})\}/', '$$1', $target);
        } elseif (str_contains($source, '{?}')) {
            $type   = 'regex';
            $source = '^/' . strtr(preg_quote(ltrim($source, '/')), [preg_quote('{*}') => '(.*)', preg_quote('{?}') => '(.)']) . '$';
        } elseif ($caught) {
            [$type, $source] = ['wildcard', str_replace('{*}', '*', $source)];
        }

        if ($wanted > $caught) {
            return 'macro';
        }

        // Filled from the end: with fewer wildcards in the target, the first ones are dropped
        $n      = $caught - $wanted;
        $target = preg_replace_callback('/\{[*?]\}/', static function () use (&$n): string {
            return '$' . ++$n;
        }, $target);

        return ['type' => $type, 'source' => $source, 'target' => $target, 'code' => 301, 'comment' => ''];
    }

    /** sh404SEF and JoomSEF: the readable address of a page, and "index.php?option=..." behind it. */
    public static function page(string $address, string $internal, string $itemid = ''): array|string
    {
        if (trim($address) === '' || stripos($internal, 'index.php?') !== 0) {
            return 'no_page'; // sh404SEF also stores addresses that were not found
        }

        $internal = str_replace('&amp;', '&', trim($internal));

        if ($itemid !== '' && !preg_match('/[?&]Itemid=/i', $internal)) {
            $internal .= '&Itemid=' . (int) $itemid;
        }

        return ['type' => 'exact', 'source' => $address, 'target' => $internal, 'code' => 301, 'comment' => ''];
    }
}
