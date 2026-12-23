<?php
declare(strict_types=1);

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Engine;

// No _JEXEC check: this file only declares a class and is also used by the tests.

/** Decides where an address goes. Knows nothing about Joomla, so it can be tested alone. */
final class Engine
{
	private const MAX_STEPS = 10;
	public const CODES = [301, 302, 307, 308, 410];

	/** @var list<array> rules that need a look at every address: wildcards and expressions */
	private array $patterns = [];

	/** @var \Closure(list<string>):iterable<array> finds the exact rules stored under one of these keys */
	private \Closure $exact;

	/**
	 * A rule: id, type (exact, wildcard, regex), source, target, code, order (lower goes first),
	 * always (true: also when a page exists at the address; false: only when nothing is found there).
	 * Broken rules are skipped.
	 *
	 * @param iterable<array> $rules all rules, or only wildcards and expressions if $exact finds the others
	 * @param ?\Closure(list<string>):iterable<array> $exact
	 * @param string $host this site's domain, to notice targets like "https://www.this.site/..."
	 */
	public function __construct(iterable $rules, ?\Closure $exact = null, private string $host = '')
	{
		$byKey = [];
		foreach ($rules as $rule) {
			if ($rule['type'] === 'exact') {
				$byKey[self::key($rule['source'])][] = $rule;
			} elseif (self::problem($rule) === null) {
				$this->patterns[] = $this->prepare($rule);
			}
		}
		$this->exact = $exact ?? static fn (array $keys): array => array_merge(...array_map(static fn (string $k): array => $byKey[$k] ?? [], $keys));
	}

	/** Exact rules are looked up by this, so thousands of them cost nothing. */
	public static function key(string $source): string
	{
		return md5(self::normal('/' . ltrim(trim($source), '/')));
	}

	private function prepare(array $rule): array
	{
		$rule += ['regex' => self::regex($rule['type'], $rule['source']), 'withQuery' => self::hasQuery($rule), 'zone' => null];
		// "/blog/*" to "/blog/archive/$1": an address that is already in /blog/archive/ must be left alone
		$target = $this->local($rule['target']);
		if ($rule['type'] !== 'exact' && $rule['code'] !== 410 && $target !== null) {
			$start = explode('$', $target, 2)[0];
			if ($this->onlyHost($rule, $start)) {
				return $rule;
			}
			if (@preg_match($rule['regex'], rawurldecode($rule['withQuery'] ? $start : explode('?', $start)[0])) === 1) {
				$rule['zone'] = $start === $target ? self::normal($start) : mb_strtolower(rawurldecode($start)) . '*';
			}
		}
		return $rule;
	}

	/** "/*" to "https://www.this.site/$1", seen on "this.site": nothing but the domain changes, so no address is "already there" */
	private function onlyHost(array $rule, string $start): bool
	{
		return $rule['target'][0] !== '/' && preg_match('~^https?://' . preg_quote($this->host, '~') . '(?=[/?#]|$)~i', $rule['target']) !== 1
			&& ($rule['type'] === 'regex' ? $start === '/' : strcasecmp($start, explode('*', $rule['source'], 2)[0]) === 0);
	}

	/** Path and query, if the target is on this site (with or without "www."), else null */
	private function local(string $target): ?string
	{
		if ($target !== '' && $target[0] === '/') {
			return self::plain($target);
		}
		$bare = static fn (string $host): string => preg_replace('~^www\.~', '', strtolower($host));
		return $this->host !== '' && preg_match('~^https?://([^/?#]+)([^#]*)~i', $target, $m) === 1 && $bare($m[1]) === $bare($this->host)
			? self::plain('/' . ltrim($m[2], '/')) : null;
	}

	/** "/index.php/page" and "/page" are the same page. */
	public static function plain(string $address): string
	{
		return stripos($address, '/index.php/') === 0 ? substr($address, 10) : $address;
	}

	/** Why this rule can't be used, or null. The text is a key for a translated message. */
	public static function problem(array $rule): ?string
	{
		if (!in_array($rule['code'], self::CODES, true)) {
			return 'code';
		}
		if (trim($rule['source']) === '' || !in_array($rule['type'], ['exact', 'wildcard', 'regex'], true)) {
			return 'source';
		}
		if (@preg_match(self::regex($rule['type'], $rule['source']), '') === false) {
			return 'regex';
		}
		if ($rule['code'] === 410) {
			return null;
		}
		// The visitor's address must never choose the server: that would let anyone use the site to send people anywhere.
		return preg_match('~^(?:https?://[^/?#$\\\\\s@]+(?:[/?#]|$)|/(?![/\\\\]))~i', $rule['target']) === 1 ? null : 'target';
	}

	/**
	 * @param string $address path and query below the site's root, as the browser sent it, e.g. "/old/page?x=1"
	 * @param bool $found a page exists at this address: only rules marked "always" count
	 * @return array{code:int,location:string,rules:list<int>,circle:bool}|null null: no redirect.
	 *         circle: if no page exists at the new address either, the rules lead back.
	 */
	public function resolve(string $address, bool $found = false): ?array
	{
		$address = self::plain($address);
		$hit = $this->apply($address, $found);
		if ($hit === null) {
			return null;
		}
		$result = ['code' => $hit['code'], 'location' => $hit['location'], 'rules' => [$hit['id']], 'circle' => false];
		$seen = [self::normal($address) => true];
		$closed = false;
		$sure = true; // Steps that will happen for sure are joined, so the browser makes one jump
		for ($step = 0; $step < self::MAX_STEPS; $step++) {
			if ($hit['code'] === 410 || $hit['location'][0] !== '/') {
				return $result; // Gone, or another site
			}
			$address = self::plain(explode('#', $hit['location'], 2)[0]);
			if (isset($seen[self::normal($address)])) {
				$closed = true;
				break;
			}
			$seen[self::normal($address)] = true;
			$hit = $this->apply($address, true);
			if ($hit === null) {
				$sure = false; // The next step depends on whether a page exists there. Only look for circles from here on.
				$hit = $this->apply($address, false);
			}
			if ($hit === null) {
				return $result;
			}
			if ($sure) {
				// A temporary step makes the whole way temporary.
				$code = $hit['code'] !== 410 && in_array($result['code'], [302, 307], true) ? $result['code'] : $hit['code'];
				$result = ['code' => $code, 'location' => $hit['location'], 'rules' => [...$result['rules'], $hit['id']], 'circle' => false];
			}
		}
		// A sure circle, or an address that grows and grows: better the normal page or error than a browser that gives up
		return $sure || !$closed ? null : ['circle' => true] + $result;
	}

	/** @return array{id:int,code:int,location:string}|null */
	private function apply(string $address, bool $found): ?array
	{
		[$path, $query] = explode('?', $address, 2) + [1 => ''];
		$path = '/' . ltrim(rawurldecode($path), '/');
		$clean = self::withoutCampaign($query);
		$best = null;
		foreach (($this->exact)(array_unique([self::key($path), self::key($path . '?' . $query), self::key($path . '?' . $clean)])) as $rule) {
			if (($best === null || $rule['order'] < $best['order']) && self::problem($rule) === null) {
				$rule = $this->prepare($rule);
				$best = self::matches($rule, $path, $query, $found) === null ? $best : $rule;
			}
		}
		foreach ($this->patterns as $rule) {
			if (($best === null || $rule['order'] < $best['order']) && self::matches($rule, $path, $query, $found) !== null) {
				$best = $rule;
			}
		}
		if ($best === null) {
			return null;
		}
		$location = $best['code'] === 410 ? '' : self::location($best, self::matches($best, $path, $query, $found), $query);
		return ['id' => $best['id'], 'code' => $best['code'], 'location' => $location];
	}

	/** @return ?list<array{string,bool}> what the wildcards caught and whether it is a raw piece of the query; null: the rule does not apply */
	private static function matches(array $rule, string $path, string $query, bool $found): ?array
	{
		if ($found && !$rule['always']) {
			return null;
		}
		$caught = null;
		// First as it was sent, so "a%26b" stays one value. Then readable, and without what newsletters add.
		$queries = $rule['withQuery'] && $query !== '' ? array_unique([$query, self::withoutCampaign($query), rawurldecode($query), rawurldecode(self::withoutCampaign($query))]) : [''];
		foreach ($queries as $i => $part) {
			if (@preg_match($rule['regex'], $path . ($part === '' ? '' : '?' . $part), $m, PREG_OFFSET_CAPTURE) === 1) { // Fails also when a costly expression hits PHP's limit, or bytes are not UTF-8
				$caught = array_map(static fn (array $c): array => [$c[0], $i < 2 && $c[1] > strlen($path)], $m);
				break;
			}
		}
		if ($caught === null) {
			return null;
		}
		if ($rule['zone'] !== null) {
			$here = str_contains($rule['zone'], '?') ? $path . '?' . rawurldecode($query) : $path;
			$inside = str_ends_with($rule['zone'], '*') ? str_starts_with(mb_strtolower($here), substr($rule['zone'], 0, -1)) : self::normal($here) === $rule['zone'];
			return $inside ? null : $caught;
		}
		return $caught;
	}

	private static function location(array $rule, array $m, string $query): string
	{
		$target = $rule['target'];
		if ($rule['type'] !== 'exact') {
			$mark = strpos($target, '?');
			$target = preg_replace_callback('/\$(\d{1,2})/', static function (array $g) use ($m, $mark, $rule): string {
				// Keep "/", encode everything that could end the path or the header
				[$text, $raw] = $m[(int) $g[1][0]] ?? ['', false];
				if ($raw && $mark !== false && $g[0][1] > $mark) {
					return str_replace('#', '%23', $text); // A piece of the old query goes into the new query as it is
				}
				return str_replace('%2F', '/', rawurlencode($raw ? rawurldecode($text) : $text));
			}, $target, -1, $count, PREG_OFFSET_CAPTURE) ?? $target;
		}
		$target = preg_replace_callback('/[^\x21-\x7E]/', static fn (array $c): string => rawurlencode($c[0]), trim($target)) ?? '';
		$target = self::keepOwn($target, $rule['target']);
		if ($target[0] === '/') {
			$target = '/' . ltrim($target, '/\\'); // "//evil.example" would be another server
		}
		if ($query !== '' && !$rule['withQuery']) { // The rule did not look at the query: keep it, e.g. for campaign links
			[$base, $hash] = explode('#', $target, 2) + [1 => null];
			$query = preg_replace_callback('/[^\x21-\x7E]/', static fn (array $c): string => rawurlencode($c[0]), $query) ?? '';
			$query = self::without($query, self::names(explode('?', $base, 2)[1] ?? '')); // What the target says itself wins
			$target = $base . ($query === '' ? '' : (str_contains($base, '?') ? '&' : '?') . $query) . ($hash === null ? '' : '#' . $hash);
		}
		return $target;
	}

	/** @return array<string,true> the names of the parameters: "id" for "id=5" and for "id[]=5" */
	private static function names(string $query): array
	{
		$names = [];
		foreach (explode('&', $query) as $part) {
			$names[self::name($part)] = true;
		}
		return $names;
	}

	private static function name(string $part): string
	{
		// As PHP reads it: "+view", "vi%65w[]" and "view%00x" all mean "view"
		return strtr(ltrim(preg_split('/[=\[\x00]/', urldecode(explode('=', $part, 2)[0]), 2)[0]), ' .', '__');
	}

	/** Caught text must not repeat a parameter that the rule itself sets: the last one would win. */
	private static function keepOwn(string $target, string $rule): string
	{
		$own = explode('?', explode('#', $rule, 2)[0], 2)[1] ?? '';
		if ($own === '' || !str_contains($own, '$')) {
			return $target;
		}
		$own = preg_replace_callback('/[^\x21-\x7E]/', static fn (array $c): string => rawurlencode($c[0]), $own) ?? '';
		$names = self::names($own);
		$fixed = $filled = [];
		foreach (explode('&', $own) as $part) {
			if (str_contains($part, '$')) {
				$filled[self::name($part)] = ($filled[self::name($part)] ?? 0) + 1;
			} else {
				$fixed[$part] = true;
			}
		}
		[$rest, $hash] = explode('#', $target, 2) + [1 => null];
		[$base, $query] = explode('?', $rest, 2) + [1 => ''];
		$parts = array_filter(explode('&', $query), static function (string $part) use ($names, $fixed, &$filled): bool {
			$name = self::name($part);
			if (!isset($names[$name]) || isset($fixed[$part])) {
				return true;
			}
			$filled[$name] = ($filled[$name] ?? 0) - 1;
			return $filled[$name] >= 0;
		});
		return $base . '?' . implode('&', $parts) . ($hash === null ? '' : '#' . $hash);
	}

	private static function without(string $query, array $names): string
	{
		return implode('&', array_filter(explode('&', $query), static fn (string $part): bool => $part !== '' && !isset($names[self::name($part)])));
	}

	/** Marks that newsletters and social networks add must not stop a rule that looks at the query. */
	private static function withoutCampaign(string $query): string
	{
		return implode('&', array_filter(explode('&', $query), static fn (string $part): bool => preg_match('/^(utm_\w+|fbclid|gclid|msclkid)(=|$)/i', $part) !== 1));
	}

	private static function hasQuery(array $rule): bool
	{
		return $rule['type'] === 'regex' ? !empty($rule['with_query']) || str_contains($rule['source'], '\?') : str_contains($rule['source'], '?');
	}

	private static function regex(string $type, string $source): string
	{
		if ($type === 'regex') {
			return "\x01" . $source . "\x01iu"; // A delimiter nobody types
		}
		$source = '/' . ltrim(trim($source), '/');
		$quoted = preg_quote(rawurldecode($source), '~');
		if ($type === 'wildcard') {
			$quoted = str_replace('\*', '(.*)', $quoted);
		}
		// "/page" and "/page/" are the same page for people
		return '~^' . (str_contains($source, '?') || str_ends_with($source, '*') ? $quoted : rtrim($quoted, '/') . '/?') . '$~iuD';
	}

	private static function normal(string $address): string
	{
		return rtrim(mb_strtolower(rawurldecode($address)), '/');
	}
}
