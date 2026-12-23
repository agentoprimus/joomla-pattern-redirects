<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Model;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Engine;
use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\AdminModel;

\defined('_JEXEC') or die;

class RuleModel extends AdminModel
{
    protected $text_prefix = 'COM_PATTERNREDIRECTS';

    public function engine(): Engine
    {
        return (new Rules($this->getDatabase()))->engine();
    }

    public function getForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_patternredirects.rule', 'rule', ['control' => 'jform', 'load_data' => $loadData]);

        if ($form && !$this->canEditState((object) $data)) {
            $form->setFieldAttribute('published', 'disabled', 'true');
            $form->setFieldAttribute('published', 'filter', 'unset');
        }

        return $form;
    }

    protected function loadFormData()
    {
        return Factory::getApplication()->getUserState('com_patternredirects.edit.rule.data', []) ?: $this->getItem();
    }

    protected function canDelete($record)
    {
        return (int) $record->published === -2 && parent::canDelete($record);
    }
}
