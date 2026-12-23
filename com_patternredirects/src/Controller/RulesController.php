<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace AgentOprimus\Component\PatternRedirects\Administrator\Controller;

use AgentOprimus\Component\PatternRedirects\Administrator\Engine\Rules;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

\defined('_JEXEC') or die;

class RulesController extends AdminController
{
    protected $text_prefix = 'COM_PATTERNREDIRECTS_RULES';

    public function getModel($name = 'Rule', $prefix = 'Administrator', $config = ['ignore_request' => true])
    {
        return parent::getModel($name, $prefix, $config);
    }

    /** "What happens to this address?" Uses the same code as the site. Nothing is changed. */
    public function test(): void
    {
        $this->checkToken();
        $address = Rules::tidySource((string) $this->app->getInput()->post->getRaw('test_address', ''), Uri::root());
        $this->app->setUserState('com_patternredirects.test', $address);
        $this->setRedirect(Route::_('index.php?option=com_patternredirects&view=rules', false));

        if ($address === '' || $address[0] !== '/') {
            $this->setMessage(Text::_('COM_PATTERNREDIRECTS_TEST_BAD_ADDRESS'), 'warning');

            return;
        }

        $engine = $this->getModel()->engine();
        $parts  = explode('#', $address, 2);
        $lines  = [];

        foreach (['MISSING' => false, 'EXISTS' => true] as $case => $found) {
            $result  = $engine->resolve($parts[0], $found);
            $lines[] = Text::_('COM_PATTERNREDIRECTS_TEST_' . $case) . ' ' . match (true) {
                $result === null        => Text::_($found ? 'COM_PATTERNREDIRECTS_TEST_STAYS' : 'COM_PATTERNREDIRECTS_TEST_NOTHING'),
                $result['code'] === 410 => Text::sprintf('COM_PATTERNREDIRECTS_TEST_GONE', implode(', ', $result['rules'])),
                default                 => Text::sprintf(
                    'COM_PATTERNREDIRECTS_TEST_GOES',
                    htmlspecialchars($result['location'], ENT_QUOTES, 'UTF-8'),
                    $result['code'],
                    implode(', ', $result['rules'])
                ) . ($result['circle'] ? ' ' . Text::_('COM_PATTERNREDIRECTS_TEST_CIRCLE') : ''),
            };
        }

        $this->setMessage('<strong>' . htmlspecialchars($address, ENT_QUOTES, 'UTF-8') . '</strong><br>' . implode('<br>', $lines), 'info');
    }
}
