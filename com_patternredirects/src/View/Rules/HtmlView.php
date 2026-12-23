<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\View\Rules;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ContentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public $items;
    public $pagination;
    public $state;
    public $filterForm;
    public $activeFilters;
    public bool $pluginOn;
    public string $testAddress;

    public function display($tpl = null)
    {
        $model               = $this->getModel();
        $this->state         = $model->getState();
        $this->items         = $model->getItems();
        $this->pagination    = $model->getPagination();
        $this->filterForm    = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->pluginOn      = PluginHelper::isEnabled('system', 'patternredirects');
        $this->testAddress   = (string) Factory::getApplication()->getUserState('com_patternredirects.test', '');
        $this->toolbar();
        parent::display($tpl);
    }

    private function toolbar(): void
    {
        $can     = ContentHelper::getActions('com_patternredirects');
        $toolbar = $this->getDocument()->getToolbar();
        $trash   = (int) $this->state->get('filter.published') === -2;
        ToolbarHelper::title(Text::_('COM_PATTERNREDIRECTS'), 'map-signs');

        if ($can->get('core.create')) {
            $toolbar->addNew('rule.add');
        }

        if ($can->get('core.edit.state')) {
            $toolbar->publish('rules.publish', 'JTOOLBAR_ENABLE')->listCheck(true);
            $toolbar->unpublish('rules.unpublish', 'JTOOLBAR_DISABLE')->listCheck(true);

            if (!$trash) {
                $toolbar->trash('rules.trash')->listCheck(true);
            }
        }

        if ($trash && $can->get('core.delete')) {
            $toolbar->delete('rules.delete', 'JTOOLBAR_DELETE_FROM_TRASH')->message('JGLOBAL_CONFIRM_DELETE')->listCheck(true);
        }

        if ($can->get('core.create')) {
            $toolbar->linkButton('import', 'COM_PATTERNREDIRECTS_IMPORT')->url('index.php?option=com_patternredirects&view=import')->icon('icon-upload');
        }

        if ($can->get('core.admin') || $can->get('core.options')) {
            $toolbar->preferences('com_patternredirects');
        }
    }
}
