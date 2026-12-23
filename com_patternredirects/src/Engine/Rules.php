<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Engine;

use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\String\PunycodeHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/** Connects the engine with the site: the stored rules, the address in the browser, the final link. */
final class Rules
{
    public const TABLE = '#__patternredirects_rules';

    public function __construct(private DatabaseInterface $db)
    {
    }

    /** The engine with all published rules, or only those that also count when a page exists. */
    public function engine(bool $alwaysOnly = false): Engine
    {
        $patterns = $this->query($alwaysOnly)->where($this->db->quoteName('type') . ' <> ' . $this->db->quote('exact'));

        return new Engine(
            array_map(self::rule(...), $this->db->setQuery($patterns)->loadObjectList()),
            function (array $keys) use ($alwaysOnly): array {
                $exact = $this->query($alwaysOnly)
                    ->where($this->db->quoteName('type') . ' = ' . $this->db->quote('exact'))
                    ->whereIn($this->db->quoteName('source_key'), $keys, ParameterType::STRING);

                return array_map(self::rule(...), $this->db->setQuery($exact)->loadObjectList());
            },
            Uri::getInstance()->toString(['host', 'port'])
        );
    }

    /** Whether any published rule also counts when a page exists. Asked on every page view, so it must be cheap. */
    public function hasAlways(): bool
    {
        return (bool) $this->db->setQuery($this->query(true)->clear('select')->clear('order')->select('1')->setLimit(1))->loadResult();
    }

    public function countHit(array $ids): void
    {
        $now   = Factory::getDate()->toSql();
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName(self::TABLE))
            ->set($this->db->quoteName('hits') . ' = ' . $this->db->quoteName('hits') . ' + 1')
            ->set($this->db->quoteName('last_hit') . ' = :now')
            ->bind(':now', $now)
            ->whereIn($this->db->quoteName('id'), $ids);
        $this->db->setQuery($query)->execute();
    }

    private function query(bool $alwaysOnly): \Joomla\Database\QueryInterface
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['id', 'type', 'source', 'target', 'code', 'always', 'with_query', 'ordering']))
            ->from($this->db->quoteName(self::TABLE))
            ->where($this->db->quoteName('published') . ' = 1')
            ->order($this->db->quoteName('ordering') . ', ' . $this->db->quoteName('id'));

        return $alwaysOnly ? $query->where($this->db->quoteName('always') . ' = 1') : $query;
    }

    /** From a table row or form data to what the engine expects. */
    public static function rule(object $row): array
    {
        return [
            'id'     => (int) ($row->id ?? 0),
            'type'   => (string) $row->type,
            'source' => (string) $row->source,
            'target' => (string) $row->target,
            'code'   => (int) $row->code,
            'always' => (bool) $row->always,
            'with_query' => !empty($row->with_query),
            'order'  => (int) ($row->ordering ?? 0) * 1000000 + (int) ($row->id ?? 0) % 1000000,
        ];
    }

    /**
     * What people type or paste, made uniform: full addresses of this site become "/...", the folder of the site is
     * removed, a missing first slash is added.
     */
    public static function tidy(string $address, string $root): string
    {
        $address = trim($address);
        $bare    = preg_replace('~^https?://~i', '', rtrim($root, '/'));
        $folder  = strstr($bare, '/') ?: '';

        if (preg_match('~^www\.[^/]+\.~i', $address)) {
            $address = 'https://' . $address;
        }

        if ($bare !== '' && preg_match('~^https?://' . preg_quote($bare, '~') . '(?=[/?#]|$)~i', $address, $m)) {
            $address = '/' . ltrim(substr($address, \strlen($m[0])), '/');
        } elseif ($folder !== '' && preg_match('~^' . preg_quote($folder, '~') . '(?=[/?#]|$)~i', $address)) {
            $address = '/' . ltrim(substr($address, \strlen($folder)), '/');
        }

        if (str_starts_with($address, '/?') || str_starts_with($address, '?')) {
            $address = '/index.php' . strstr($address, '?');
        }

        if (preg_match('~^https?://[^/?#]*[^\x00-\x7F]~i', $address)) {
            $address = PunycodeHelper::urlToPunycode($address);
        }

        return $address === '' || $address[0] === '/' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $address) ? $address : '/' . $address;
    }

    /** The same for the old address of a rule: visitors' addresses are compared without "/index.php", and never have a "#". */
    public static function tidySource(string $address, string $root): string
    {
        return Engine::plain(explode('#', self::tidy($address, $root), 2)[0]);
    }

    /** Problems of an old address that the engine can't know */
    public static function sourceProblem(string $type, string $typed, string $source): ?string
    {
        if ($type === 'regex') {
            return preg_match('~^\^?\(?/?index(\\\\\.|\.|\[\.\])php/~i', $source) ? 'source_noindex' : null;
        }

        if ($source === '' || $source[0] !== '/') {
            return 'source_site';
        }

        // "/index.php/*" would quietly become "every address"
        return $source === '/*' && stripos($typed, 'index.php') !== false ? 'source_index' : null;
    }

    /** Path and query below the site's root. "/index.php/page" and "/page" are the same page. */
    public static function address(Uri $uri): string
    {
        $path = $uri->getPath() ?: '/';
        $base = Uri::root(true);

        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, \strlen($base));
        }

        $path = Engine::plain($path);

        $query = (string) $uri->getQuery();

        if ($path === '/' && $query !== '') {
            $path = '/index.php'; // Joomla itself sends "/index.php?..." to "/?..."
        }

        return $path . ($query === '' ? '' : '?' . $query);
    }

    /** The link for the browser. "/index.php?option=..." becomes the page's normal address. */
    public static function link(string $location): string
    {
        $root = Uri::root(true);

        if ($location[0] !== '/') {
            // Another name of this site ("www.") needs the same care
            $host = static fn (string $h): string => preg_replace('~^www\.~', '', strtolower($h));

            if (preg_match('~^(https?://([^/?#]+)' . preg_quote($root, '~') . ')(/.*)$~i', $location, $m) && $host($m[2]) === $host(Uri::getInstance()->toString(['host', 'port']))) {
                return $m[1] . self::withIndex($m[3]);
            }

            return $location;
        }

        if (stripos($location, '/index.php?') === 0 && Factory::getApplication()->isClient('site')) {
            return Route::_(substr($location, 1), false);
        }

        return $root . self::withIndex($location);
    }

    /** Without URL rewriting, pages live below /index.php. Files and folders don't. */
    private static function withIndex(string $location): string
    {
        $app  = Factory::getApplication();
        $path = rawurldecode(preg_split('/[?#]/', $location, 2)[0]);

        if (!$app->get('sef') || $app->get('sef_rewrite') || $path === '/' || preg_match('~^/index\.php(/|$)~i', $path)) {
            return $location;
        }

        $known = !str_contains($path, '..') && !str_contains($path, "\0") && file_exists(JPATH_ROOT . $path);

        return $known ? $location : '/index.php' . $location;
    }
}
