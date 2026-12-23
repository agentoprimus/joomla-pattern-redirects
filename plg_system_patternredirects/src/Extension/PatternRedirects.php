<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Plugin\System\PatternRedirects\Extension;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Engine;
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\Event\ErrorEvent;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

final class PatternRedirects extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    public static function getSubscribedEvents(): array
    {
        return [
            // Joomla knows page and language by now, and the page cache has not answered yet
            'onAfterRoute' => ['pageMayExist', Priority::HIGH],
            // After Joomla's own Redirect plugin, so its exact redirects win
            'onError' => ['nothingFound', Priority::LOW],
        ];
    }

    /** Rules marked "also when a page exists" */
    public function pageMayExist(): void
    {
        if (!$this->applies()) {
            return;
        }

        try {
            $rules  = new Rules($this->getDatabase());
            $result = $rules->hasAlways() ? $this->find($rules->engine(true), true) : null;
        } catch (\Throwable $e) {
            $this->log($e);

            return;
        }

        if ($result !== null) {
            $this->go($rules, $result);

            if ($result['code'] === 410) {
                throw new \Exception($this->getApplication()->getLanguage()->_('JERROR_PAGE_NOT_FOUND'), 410);
            }
        }
    }

    public function nothingFound(ErrorEvent $event): void
    {
        if ((int) $event->getError()->getCode() !== 404 || !$this->applies()) {
            return;
        }

        try {
            $rules  = new Rules($this->getDatabase());
            $result = $this->find($rules->engine(), false);
        } catch (\Throwable $e) {
            $this->log($e);

            return;
        }

        if ($result === null) {
            return;
        }

        $this->go($rules, $result);

        if ($result['code'] === 410) {
            $event->setError(new \Exception($event->getError()->getMessage(), 410, $event->getError()));
        }
    }

    /** Redirects and ends the request. Returns only for 410, or if a redirect would lead nowhere. */
    private function go(Rules $rules, array $result): void
    {
        try {
            $link = $result['code'] === 410 ? '' : Rules::link($result['location']);

            if ($link !== '' && ($this->isHere($link) || $this->inCircle($link))) {
                return;
            }

            $rules->countHit($result['rules']);
        } catch (\Throwable $e) {
            $this->log($e);

            if (!isset($link)) {
                return; // Counting is not worth an error page, but without a link there is nothing to do
            }
        }

        if ($link !== '') {
            // Browsers must not remember it: a corrected rule has to work at once
            $this->getApplication()->allowCache(false);
            $this->getApplication()->redirect($link, $result['code']);
        }
    }

    /** On sites with several languages, Joomla turns "/old" into "/en/old" (or back) before the rules are asked. */
    private function find(Engine $engine, bool $found): ?array
    {
        $here   = Rules::address(Uri::getInstance());
        $result = $engine->resolve($here, $found);

        if ($result !== null || !Multilanguage::isEnabled()) {
            return $result;
        }

        [$path, $query]    = explode('?', $here, 2) + [1 => null];
        [$language, $rest] = $this->splitLanguage($path);
        $other             = $language !== null ? $rest : '/' . $this->currentLanguage() . $path;

        return $engine->resolve($other . ($query === null ? '' : '?' . $query), $found);
    }

    /** @return array{?string,string} the language prefix, if there is one, and the path without it */
    private function splitLanguage(string $path): array
    {
        if (Multilanguage::isEnabled() && preg_match('~^/([^/]+)(/.*)?$~', $path, $m) && isset(LanguageHelper::getLanguages('sef')[$m[1]])) {
            return [$m[1], $m[2] ?? '/'];
        }

        return [null, $path];
    }

    private function currentLanguage(): string
    {
        return LanguageHelper::getLanguages('lang_code')[$this->getApplication()->getLanguage()->getTag()]->sef ?? '';
    }

    /**
     * Whether the link leads to where the visitor already is. Joomla itself adds or removes the language and ".html",
     * so a redirect that changes nothing else would never end. Http and https count as the same: behind a proxy,
     * Joomla may see http where the visitor has https.
     */
    private function isHere(string $link): bool
    {
        $here = Uri::getInstance();
        $same = function (Uri $uri) use ($here): array {
            $path = Engine::plain(preg_replace('~^' . preg_quote(Uri::root(true), '~') . '(?=/|$)~', '', rawurldecode($uri->getPath() ?? '')));
            $path = rtrim($path, '/');

            if ($this->getApplication()->get('sef_suffix')) {
                $path = preg_replace('~\.html$~', '', $path);
            }

            [$language, $rest] = $this->splitLanguage($path === '' ? '/' : $path);

            return [
                strtolower($uri->toString(['host', 'port']) ?: $here->toString(['host', 'port'])),
                $language ?? (Multilanguage::isEnabled() ? $this->currentLanguage() : ''),
                rtrim($rest, '/'),
                (string) $uri->getQuery(),
            ];
        };

        return $same(new Uri($link)) === $same($here);
    }

    /**
     * Rules, Joomla's router and other extensions can together send a visitor round and round. A cookie that lives for
     * ten seconds holds the last new address and the number of steps so far. Only a visitor who arrives exactly there and
     * would be sent on again makes a further step; opening many old links does not count.
     */
    private function inCircle(string $link): bool
    {
        $app  = $this->getApplication();
        $last = explode('.', $app->getInput()->cookie->getString('patternredirects', ''));
        $here = Uri::getInstance();
        $step = \count($last) === 2 && $last[0] === $this->mark($here->getPath() ?? '') ? min((int) $last[1], 99) + 1 : 1;

        if ($step > 6) {
            return true;
        }

        $app->getInput()->cookie->set('patternredirects', $this->mark((new Uri($link))->getPath() ?? '') . '.' . $step, [
            'expires' => time() + 10, 'path' => Uri::root(true) . '/', 'httponly' => true, 'samesite' => 'Lax',
        ]);

        return false;
    }

    /** The same mark for an address before and after Joomla adds or removes language, ".html", "/index.php" or the last slash */
    private function mark(string $path): string
    {
        $path = '/' . trim(preg_replace('~^' . preg_quote(Uri::root(true), '~') . '(?=/|$)~', '', mb_strtolower(rawurldecode($path))), '/');
        $path = preg_replace('~\.html$~', '', Engine::plain($path));

        return substr(md5($this->splitLanguage($path)[1]), 0, 12);
    }

    private function applies(): bool
    {
        $app = $this->getApplication();

        return $app->isClient('site')
            && \in_array(strtoupper((string) $app->getInput()->getMethod()), ['GET', 'HEAD'], true)
            && class_exists(Rules::class);
    }

    private function log(\Throwable $e): void
    {
        Log::add('Pattern Redirects: ' . $e->getMessage(), Log::ERROR, 'patternredirects');
    }
}
