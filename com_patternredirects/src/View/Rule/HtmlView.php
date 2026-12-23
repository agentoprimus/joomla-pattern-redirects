<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\View\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public $item;
    public $form;

    public function display($tpl = null)
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);
        $model      = $this->getModel();
        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $can        = ContentHelper::getActions('com_patternredirects');
        $toolbar    = $this->getDocument()->getToolbar();
        $new        = !$this->item->id;
        ToolbarHelper::title(Text::_($new ? 'COM_PATTERNREDIRECTS_RULE_NEW' : 'COM_PATTERNREDIRECTS_RULE_EDIT'), 'map-signs');

        if ($can->get($new ? 'core.create' : 'core.edit')) {
            $toolbar->apply('rule.apply');
            $toolbar->save('rule.save');
        }

        if ($can->get('core.create')) {
            $toolbar->save2new('rule.save2new');
        }

        $toolbar->cancel('rule.cancel', $new ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');
        parent::display($tpl);
    }
}
