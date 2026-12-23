<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var \AgentOprimus\Component\PatternRedirects\Administrator\View\Rules\HtmlView $this */
$this->getDocument()->getWebAssetManager()->useScript('table.columns')->useScript('multiselect');
$user      = Factory::getApplication()->getIdentity();
$canEdit   = $user->authorise('core.edit', 'com_patternredirects');
$canChange = $user->authorise('core.edit.state', 'com_patternredirects');
$order     = $this->escape($this->state->get('list.ordering'));
$dir       = $this->escape($this->state->get('list.direction'));
$drag      = $canChange && $order === 'a.ordering' && strtolower($dir) === 'asc' && $this->items;

if ($drag) {
    HTMLHelper::_('draggablelist.draggable');
}
?>
<?php if (!$this->pluginOn) : ?>
    <div class="alert alert-error"><?php echo Text::_('COM_PATTERNREDIRECTS_PLUGIN_OFF'); ?></div>
<?php endif; ?>
<form action="<?php echo Route::_('index.php?option=com_patternredirects&task=rules.test'); ?>" method="post" class="card mb-3">
    <div class="card-body">
        <label for="test_address" class="form-label"><?php echo Text::_('COM_PATTERNREDIRECTS_TEST'); ?></label>
        <div class="input-group">
            <input type="text" name="test_address" id="test_address" class="form-control" placeholder="/old/page" value="<?php echo $this->escape($this->testAddress); ?>">
            <button type="submit" class="btn btn-primary"><?php echo Text::_('COM_PATTERNREDIRECTS_TEST_BUTTON'); ?></button>
        </div>
        <div class="form-text"><?php echo Text::_('COM_PATTERNREDIRECTS_TEST_HELP'); ?></div>
        <?php echo HTMLHelper::_('form.token'); ?>
    </div>
</form>
<form action="<?php echo Route::_('index.php?option=com_patternredirects&view=rules'); ?>" method="post" name="adminForm" id="adminForm">
    <div id="j-main-container" class="j-main-container">
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
        <?php if (!$this->items) : ?>
            <div class="alert alert-info"><?php echo Text::_($this->activeFilters ? 'JGLOBAL_NO_MATCHING_RESULTS' : 'COM_PATTERNREDIRECTS_EMPTY'); ?></div>
        <?php else : ?>
            <table class="table" id="ruleList">
                <caption class="visually-hidden"><?php echo Text::_('COM_PATTERNREDIRECTS'); ?></caption>
                <thead>
                    <tr>
                        <td class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></td>
                        <th scope="col" class="w-1 text-center"><?php echo HTMLHelper::_('searchtools.sort', '', 'a.ordering', $dir, $order, null, 'asc', 'JGRID_HEADING_ORDERING', 'icon-sort'); ?></th>
                        <th scope="col" class="w-1 text-center"><?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'a.published', $dir, $order); ?></th>
                        <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'COM_PATTERNREDIRECTS_SOURCE', 'a.source', $dir, $order); ?></th>
                        <th scope="col"><?php echo HTMLHelper::_('searchtools.sort', 'COM_PATTERNREDIRECTS_TARGET', 'a.target', $dir, $order); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'COM_PATTERNREDIRECTS_TYPE', 'a.type', $dir, $order); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'COM_PATTERNREDIRECTS_CODE', 'a.code', $dir, $order); ?></th>
                        <th scope="col" class="d-none d-md-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'JGLOBAL_HITS', 'a.hits', $dir, $order); ?></th>
                        <th scope="col" class="d-none d-lg-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'COM_PATTERNREDIRECTS_LAST_HIT', 'a.last_hit', $dir, $order); ?></th>
                        <th scope="col" class="w-1 d-none d-lg-table-cell"><?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $dir, $order); ?></th>
                    </tr>
                </thead>
                <tbody<?php echo $drag ? ' class="js-draggable" data-url="' . $this->escape('index.php?option=com_patternredirects&task=rules.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1') . '" data-direction="asc" data-nested="true"' : ''; ?>>
                <?php foreach ($this->items as $i => $item) : ?>
                    <tr data-draggable-group="1">
                        <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->source); ?></td>
                        <td class="text-center">
                            <span class="sortable-handler<?php echo $drag ? '' : ' inactive'; ?>"><span class="icon-ellipsis-v" aria-hidden="true"></span></span>
                            <?php if ($drag) : ?>
                                <input type="text" name="order[]" size="5" value="<?php echo (int) $item->ordering; ?>" class="width-20 text-area-order hidden">
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?php echo HTMLHelper::_('jgrid.published', $item->published, $i, 'rules.', $canChange); ?></td>
                        <th scope="row" class="break-word">
                            <?php if ($canEdit) : ?>
                                <a href="<?php echo Route::_('index.php?option=com_patternredirects&task=rule.edit&id=' . (int) $item->id); ?>"><?php echo $this->escape($item->source); ?></a>
                            <?php else : ?>
                                <?php echo $this->escape($item->source); ?>
                            <?php endif; ?>
                            <?php if ($item->comment !== '') : ?>
                                <div class="small fw-normal"><?php echo $this->escape($item->comment); ?></div>
                            <?php endif; ?>
                        </th>
                        <td class="break-word"><?php echo $this->escape($item->target); ?></td>
                        <td class="d-none d-md-table-cell">
                            <?php echo Text::_('COM_PATTERNREDIRECTS_TYPE_' . strtoupper($item->type)); ?>
                            <?php if ($item->always) : ?>
                                <span class="badge bg-warning text-dark"><?php echo Text::_('COM_PATTERNREDIRECTS_ALWAYS_BADGE'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell"><?php echo (int) $item->code; ?></td>
                        <td class="d-none d-md-table-cell"><?php echo (int) $item->hits; ?></td>
                        <td class="small d-none d-lg-table-cell"><?php echo $item->last_hit ? HTMLHelper::_('date', $item->last_hit, Text::_('DATE_FORMAT_LC4')) : '-'; ?></td>
                        <td class="d-none d-lg-table-cell"><?php echo (int) $item->id; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php echo $this->pagination->getListFooter(); ?>
        <?php endif; ?>
        <input type="hidden" name="task" value="">
        <input type="hidden" name="boxchecked" value="0">
        <?php echo HTMLHelper::_('form.token'); ?>
    </div>
</form>
