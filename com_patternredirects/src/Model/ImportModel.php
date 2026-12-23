<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Model;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Converter;
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Engine;
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Uri\Uri;

\defined('_JEXEC') or die;

/** Reads rules of other tools. Their tables are only read, never changed. */
class ImportModel extends BaseDatabaseModel
{
    private const TABLES = [
        'redj'         => ['redj_redirects', ['fromurl', 'tourl', 'skip', 'redirect', 'request_only', 'published']],
        'sh404_alias'  => ['sh404sef_aliases', ['alias', 'newurl']],
        'sh404_page'   => ['sh404sef_urls', ['oldurl', 'newurl']],
        'joomsef_move' => ['sefmoved', ['old', 'new']],
        'joomsef_page' => ['sefurls', ['sefurl', 'origurl']],
    ];

    /** @var array<string,string> the table each tool's rules are in */
    private array $table = [];

    /** @return array<string,int> tools whose tables are in this database, with the number of rows */
    public function sources(): array
    {
        $db     = $this->getDatabase();
        $tables = $db->getTableList();
        $found  = [];

        foreach (self::TABLES as $name => [$table, $columns]) {
            // JoomSEF adds "_bak" to its tables when it is uninstalled
            foreach ([$table, $table . '_bak'] as $candidate) {
                $full = $db->getPrefix() . $candidate;

                if (empty($found[$name]) && \in_array($full, $tables, true) && !array_diff($columns, array_keys($db->getTableColumns($full)))) {
                    $found[$name]       = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName($full)))->loadResult();
                    $this->table[$name] = $candidate;
                }
            }
        }

        return array_filter($found);
    }

    /** @return array{rules:list<object>,skipped:list<array{string,string}>} */
    public function read(string $from, string $text): array
    {
        $rules   = [];
        $skipped = [];
        $seen    = [];

        foreach ($this->rows($from, $text) as [$label, $made]) {
            if (\is_string($made)) {
                $skipped[] = [$label, $made];
                continue;
            }

            $made += ['always' => 0, 'with_query' => 0];
            $typed = $made['source'];

            if ($made['type'] !== 'regex') {
                $made['source'] = Rules::tidySource($made['source'], Uri::root());
            }

            $made['target'] = $made['code'] === 410 ? '' : Rules::tidy($made['target'], Uri::root());
            $problem        = Engine::problem(Rules::rule((object) $made)) ?? Rules::sourceProblem($made['type'], $typed, $made['source']);
            $key            = self::key((object) $made);

            if ($problem === null && isset($seen[$key])) {
                $problem = 'double';
            }

            if ($problem === null && (\strlen($made['source']) > 2048 || \strlen($made['target']) > 2048)) {
                $problem = 'long';
            }

            if ($problem !== null) {
                $skipped[] = [$label, $problem];
                continue;
            }

            $seen[$key] = true;
            $rules[]    = (object) $made;
        }

        return ['rules' => $rules, 'skipped' => $skipped];
    }

    /** @return array{int,int} added, already there */
    public function save(array $read, bool $publish): array
    {
        $db    = $this->getDatabase();
        $known = [];

        foreach ($db->setQuery($db->getQuery(true)->select($db->quoteName(['type', 'source']))->from($db->quoteName(Rules::TABLE))
            ->where($db->quoteName('published') . ' <> -2'))->getIterator() as $row) {
            $known[self::key($row)] = true;
        }

        $order   = (int) $db->setQuery($db->getQuery(true)->select('MAX(' . $db->quoteName('ordering') . ')')->from($db->quoteName(Rules::TABLE)))->loadResult();
        $now     = Factory::getDate()->toSql();
        $publish = $publish && Factory::getApplication()->getIdentity()->authorise('core.edit.state', 'com_patternredirects');
        $added   = 0;
        $db->transactionStart();

        try {
            $new = array_filter($read['rules'], static fn (object $rule): bool => !isset($known[self::key($rule)]));

            foreach (array_chunk($new, 500) as $some) {
                $query = $db->getQuery(true)->insert($db->quoteName(Rules::TABLE))->columns($db->quoteName(
                    ['type', 'source', 'source_key', 'target', 'code', 'always', 'with_query', 'comment', 'published', 'ordering', 'created']
                ));

                foreach ($some as $rule) {
                    $query->values(implode(',', [
                        $db->quote($rule->type), $db->quote($rule->source), $db->quote($rule->type === 'exact' ? Engine::key($rule->source) : ''),
                        $db->quote($rule->target), (int) $rule->code, 0, (int) $rule->with_query, $db->quote(mb_substr($rule->comment, 0, 255)),
                        $publish ? 1 : 0, ++$order, $db->quote($now),
                    ]));
                }

                $db->setQuery($query)->execute();
                $added += \count($some);
            }

            $db->transactionCommit();
        } catch (\Throwable $e) {
            $db->transactionRollback();

            throw $e;
        }

        return [$added, \count($read['rules']) - $added];
    }

    private static function key(object $rule): string
    {
        return $rule->type . ' ' . ($rule->type === 'exact' ? Engine::key($rule->source) : md5($rule->source));
    }

    /** @return iterable<array{string,array|string}> what the rule was called, and the new rule or the reason why not */
    private function rows(string $from, string $text): iterable
    {
        if ($from === 'csv') {
            $text  = preg_replace('/^\xEF\xBB\xBF/', '', Converter::utf8($text));
            $lines = preg_split('/\r\n|\n|\r/', trim($text));
            $count = static fn (string $mark): int => substr_count($lines[0], $mark);
            $mark  = array_reduce([',', ';', "\t", '|'], static fn ($best, $m) => $best === null || $count($m) > $count($best) ? $m : $best);

            foreach ($lines as $i => $line) {
                $row = str_getcsv($line, $mark, '"', '');

                if (trim($line) !== '') {
                    yield [$line, $i === 0 && !preg_match('~[/*?^]~', $line) ? 'heading' : Converter::csv($row)];
                }
            }

            return;
        }

        if (!isset($this->sources()[$from])) {
            return;
        }

        $db    = $this->getDatabase();
        $table = $this->table[$from];
        $query = $db->getQuery(true)->select('*')->from($db->quoteName('#__' . $table));
        $columns = $db->getTableColumns('#__' . $table);

        // The order in which the old tool tried its rules: the first one wins here
        $query->order(match (true) {
            $from === 'redj' && isset($columns['ordering'])                                    => 'ordering, id',
            $from === 'sh404_alias' && isset($columns['type'], $columns['ordering'])           => 'CASE WHEN type = 0 THEN 0 ELSE 1 END, CASE WHEN type = 0 THEN ordering ELSE id END, id',
            $from === 'sh404_page' && isset($columns['rank'])                                  => $db->quoteName('rank') . ', id',
            default                                                                            => 'id',
        });

        foreach ($db->setQuery($query)->getIterator() as $object) {
            $row = (array) $object;
            yield match ($from) {
                'redj'         => [$row['fromurl'], (int) $row['published'] === 1 ? Converter::redj($row, Uri::root(true)) : 'off'],
                'sh404_alias'  => [$row['alias'], (int) ($row['state'] ?? 1) === 1 ? Converter::sh404Alias($row) : 'off'],
                'sh404_page'   => [$row['oldurl'], Converter::page($row['oldurl'], $row['newurl'])],
                'joomsef_move' => [$row['old'], ['type' => 'exact', 'source' => $row['old'], 'target' => $row['new'], 'code' => 301, 'comment' => '']],
                'joomsef_page' => [$row['sefurl'], (int) ($row['enabled'] ?? 1) === 0 ? 'off' : Converter::page($row['sefurl'], $row['origurl'], (string) ($row['Itemid'] ?? ''))],
            };
        }
    }
}
