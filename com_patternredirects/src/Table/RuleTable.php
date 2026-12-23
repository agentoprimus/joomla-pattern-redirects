<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Table;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Engine;
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\DispatcherInterface;

\defined('_JEXEC') or die;

class RuleTable extends Table
{
    public function __construct(DatabaseInterface $db, ?DispatcherInterface $dispatcher = null)
    {
        parent::__construct(Rules::TABLE, 'id', $db, $dispatcher);
    }

    public function check()
    {
        $typed        = (string) $this->source;
        // What was saved before is tidy already. Doing it twice would remove the site's folder twice.
        $before       = $this->id ? $this->getDatabase()->setQuery(
            $this->getDatabase()->getQuery(true)->select('source, target')->from(Rules::TABLE)->where('id = ' . (int) $this->id)
        )->loadObject() : null;
        $this->source = $this->type === 'regex' ? trim($typed)
            : ($before && $typed === $before->source && $typed[0] === '/' ? $typed : Rules::tidySource($typed, Uri::root()));
        $this->target = (int) $this->code === 410 ? ''
            : ($before && $this->target === $before->target && $this->target !== '' ? $this->target : Rules::tidy((string) $this->target, Uri::root()));
        $problem      = Engine::problem(Rules::rule($this)) ?? Rules::sourceProblem($this->type, $typed, $this->source);

        if ($problem !== null) {
            $this->setError(Text::_('COM_PATTERNREDIRECTS_ERROR_' . strtoupper($problem)));

            return false;
        }

        $this->source_key = $this->type === 'exact' ? Engine::key($this->source) : '';
        $this->with_query = $this->type === 'regex' ? (int) $this->with_query : 0;
        $this->comment    = (string) $this->comment;
        $this->created    = $this->created ?: Factory::getDate()->toSql();
        $this->ordering   = (int) $this->ordering ?: $this->getNextOrder();

        return true;
    }
}
