<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Controller;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Converter;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

\defined('_JEXEC') or die;

class ImportController extends BaseController
{
    /** Shows what would be imported. Nothing is saved. */
    public function preview(): void
    {
        $this->allowed();
        $file  = $this->app->getInput()->files->get('import_file', null, 'raw');
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if (!\in_array($error, [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            $this->setMessage(Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_UPLOAD_FAILED', \ini_get('upload_max_filesize')), 'error');
            $this->setRedirect(Route::_('index.php?option=com_patternredirects&view=import', false));

            return;
        }

        if (\is_array($file) && $error === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
            $this->app->getInput()->post->set('import_text', Converter::utf8((string) file_get_contents($file['tmp_name'])));
        }

        $this->app->getInput()->set('view', 'import');
        $this->app->getInput()->set('preview', 1);
        $this->display();
    }

    public function run(): void
    {
        $this->allowed();
        /** @var \AgentOprimus\Component\PatternRedirects\Administrator\Model\ImportModel $model */
        $model = $this->getModel('Import', 'Administrator');
        [$added, $known] = $model->save($model->read(
            $this->app->getInput()->post->getCmd('import_from', ''),
            $this->app->getInput()->post->getRaw('import_text', '')
        ), $this->app->getInput()->post->getInt('import_enable', 0) === 1);
        $this->setMessage(Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_DONE', $added, $known));
        $this->setRedirect(Route::_('index.php?option=com_patternredirects&view=rules', false));
    }

    private function allowed(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('core.create', 'com_patternredirects')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }
}
