<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

class DisplayController extends BaseController
{
    protected $default_view = 'rules';

    public function display($cachable = false, $urlparams = [])
    {
        // PHP throws everything away when a form is larger than it allows
        if (strtoupper((string) $this->app->getInput()->getMethod()) === 'POST' && \count($this->app->getInput()->post) === 0 && $this->app->getInput()->server->getInt('CONTENT_LENGTH') > 0) {
            $this->setMessage(Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_TOO_LARGE', \ini_get('post_max_size')), 'error');
            $this->setRedirect(Route::_('index.php?option=com_patternredirects&view=import', false));

            return $this;
        }

        return parent::display($cachable, $urlparams);
    }
}
