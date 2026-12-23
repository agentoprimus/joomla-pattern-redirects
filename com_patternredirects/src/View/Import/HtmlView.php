<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\View\Import;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public array $sources;
    public string $from;
    public string $text;
    public ?array $read = null;

    public function display($tpl = null)
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.create', 'com_patternredirects')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $input         = $app->getInput();
        $model         = $this->getModel();
        $this->sources = $model->sources();
        $this->from    = $input->post->getCmd('import_from', array_key_first($this->sources) ?? 'csv');
        $this->text    = $input->post->getRaw('import_text', '') ?? '';

        if ($input->getInt('preview')) {
            $this->read = $model->read($this->from, $this->text);
        }

        ToolbarHelper::title(Text::_('COM_PATTERNREDIRECTS_IMPORT'), 'map-signs');
        $this->getDocument()->getToolbar()->back('JTOOLBAR_BACK', 'index.php?option=com_patternredirects&view=rules');
        parent::display($tpl);
    }
}
