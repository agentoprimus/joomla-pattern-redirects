<?php

/**
 * @package     Pattern Redirects
 * @copyright   (C) 2026 Agent Oprimus
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \AgentOprimus\Component\PatternRedirects\Administrator\View\Import\HtmlView $this */
$action = Route::_('index.php?option=com_patternredirects');

// Whoever chooses a file or pastes lines wants those, not the table that happens to be selected
$this->getDocument()->getWebAssetManager()->addInlineScript(
    "document.addEventListener('input', (e) => { if (['import_file', 'import_text'].includes(e.target.id) && e.target.value) { document.getElementById('from_csv').checked = true; } });"
);
?>
<form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" class="card mb-3">
    <div class="card-body">
        <fieldset>
            <legend><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_FROM'); ?></legend>
            <?php foreach ($this->sources + ['csv' => null] as $name => $rows) : ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="import_from" id="from_<?php echo $name; ?>" value="<?php echo $name; ?>"<?php echo $name === $this->from ? ' checked' : ''; ?>>
                    <label class="form-check-label" for="from_<?php echo $name; ?>"><?php echo Text::sprintf('COM_PATTERNREDIRECTS_FROM_' . strtoupper($name), (int) $rows); ?></label>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <?php if (!$this->sources) : ?>
            <p class="form-text"><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_NONE'); ?></p>
        <?php endif; ?>
        <label for="import_file" class="form-label mt-3"><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_FILE'); ?></label>
        <input type="file" name="import_file" id="import_file" class="form-control" accept=".csv,.txt,.tsv">
        <label for="import_text" class="form-label mt-3"><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_TEXT'); ?></label>
        <textarea name="import_text" id="import_text" rows="6" class="form-control font-monospace" placeholder="/old-page,/new-page&#10;/wiki/*,/docs/$1,301"><?php echo $this->escape($this->text); ?></textarea>
        <button type="submit" name="task" value="import.preview" class="btn btn-primary mt-3"><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_PREVIEW'); ?></button>
        <?php echo HTMLHelper::_('form.token'); ?>
    </div>
</form>
<?php if ($this->read !== null) : ?>
    <?php $good = \count($this->read['rules']); $bad = \count($this->read['skipped']); ?>
    <div class="card">
        <div class="card-body">
            <h2><?php echo Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_RESULT', $good, $bad); ?></h2>
            <?php if ($good) : ?>
                <form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" class="mb-3">
                    <input type="hidden" name="import_from" value="<?php echo $this->escape($this->from); ?>">
                    <textarea name="import_text" class="hidden" hidden><?php echo $this->from === 'csv' ? $this->escape($this->text) : ''; ?></textarea>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="import_enable" id="import_enable" value="1">
                        <label class="form-check-label" for="import_enable"><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_ENABLE'); ?></label>
                    </div>
                    <button type="submit" name="task" value="import.run" class="btn btn-success"><?php echo Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_RUN', $good); ?></button>
                    <?php echo HTMLHelper::_('form.token'); ?>
                </form>
                <table class="table table-sm">
                    <thead><tr>
                        <th scope="col"><?php echo Text::_('COM_PATTERNREDIRECTS_SOURCE'); ?></th>
                        <th scope="col"><?php echo Text::_('COM_PATTERNREDIRECTS_TARGET'); ?></th>
                        <th scope="col"><?php echo Text::_('COM_PATTERNREDIRECTS_TYPE'); ?></th>
                        <th scope="col"><?php echo Text::_('COM_PATTERNREDIRECTS_CODE'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach (\array_slice($this->read['rules'], 0, 100) as $rule) : ?>
                        <tr>
                            <td class="break-word"><?php echo $this->escape($rule->source); ?></td>
                            <td class="break-word"><?php echo $this->escape($rule->target); ?></td>
                            <td><?php echo Text::_('COM_PATTERNREDIRECTS_TYPE_' . strtoupper($rule->type)); ?></td>
                            <td><?php echo (int) $rule->code; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($good > 100) : ?>
                    <p><?php echo Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_MORE', $good - 100); ?></p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($bad) : ?>
                <h3><?php echo Text::_('COM_PATTERNREDIRECTS_IMPORT_SKIPPED'); ?></h3>
                <ul>
                <?php foreach (\array_slice($this->read['skipped'], 0, 100) as [$label, $reason]) : ?>
                    <li class="break-word"><code><?php echo $this->escape(mb_strimwidth($label, 0, 200, '...')); ?></code>: <?php echo Text::_('COM_PATTERNREDIRECTS_ERROR_' . strtoupper($reason)); ?></li>
                <?php endforeach; ?>
                </ul>
                <?php if ($bad > 100) : ?>
                    <p><?php echo Text::sprintf('COM_PATTERNREDIRECTS_IMPORT_MORE', $bad - 100); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
