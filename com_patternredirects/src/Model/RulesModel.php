<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Model;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

class RulesModel extends ListModel
{
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] ??= ['id', 'a.id', 'ordering', 'a.ordering', 'published', 'a.published', 'type', 'a.type',
            'source', 'a.source', 'target', 'a.target', 'code', 'a.code', 'hits', 'a.hits', 'last_hit', 'a.last_hit'];
        parent::__construct($config, $factory);
    }

    protected function populateState($ordering = 'a.ordering', $direction = 'asc')
    {
        parent::populateState($ordering, $direction);
    }

    protected function getStoreId($id = '')
    {
        return parent::getStoreId($id . ':' . $this->getState('filter.search') . ':' . $this->getState('filter.published') . ':' . $this->getState('filter.type'));
    }

    protected function getListQuery()
    {
        $db    = $this->getDatabase();
        $query = $db->getQuery(true)->select('a.*')->from($db->quoteName(Rules::TABLE, 'a'));
        $state = (string) $this->getState('filter.published');

        if (is_numeric($state)) {
            $state = (int) $state;
            $query->where($db->quoteName('a.published') . ' = :state')->bind(':state', $state, ParameterType::INTEGER);
        } elseif ($state === '') {
            $query->whereIn($db->quoteName('a.published'), [0, 1]);
        }

        if ($type = (string) $this->getState('filter.type')) {
            $query->where($db->quoteName('a.type') . ' = :type')->bind(':type', $type);
        }

        if ($search = trim((string) $this->getState('filter.search'))) {
            $like = '%' . $db->escape(mb_strtolower($search), true) . '%';
            $query->where('(LOWER(' . $db->quoteName('a.source') . ') LIKE :s1 OR LOWER(' . $db->quoteName('a.target') . ') LIKE :s2 OR LOWER(' . $db->quoteName('a.comment') . ') LIKE :s3)')
                ->bind([':s1', ':s2', ':s3'], $like);
        }

        return $query->order($db->escape($this->getState('list.ordering', 'a.ordering')) . ' ' . $db->escape($this->getState('list.direction', 'ASC')));
    }
}
