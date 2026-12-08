<?php

/**
 * @package    mod_fishionary
 * @version    0.3.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** @var \Joomla\Registry\Registry $params */
/** @var \Joomla\CMS\Application\CMSApplicationInterface $app */
/** @var object $module */
/** @var array $glossary */
/** @var bool $showWarnings */

$e = static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

$g        = $glossary ?? array();
$warnings = !empty($showWarnings) ? ($g['warnings'] ?? array()) : array();

if ($warnings) {
	echo '<div class="alert alert-warning" role="alert"><strong>Fishionary</strong><ul class="mb-0">';

	foreach ($warnings as $w) {
		echo '<li>' . $e($w) . '</li>';
	}

	echo '</ul></div>';
}

if (empty($g['groups'])) {
	return;
}

$wa = $app->getDocument()->getWebAssetManager();
$wa->useStyle('mod_fishionary')->useScript('mod_fishionary');

$mid     = (int) $module->id;
$cols    = $g['cols'];
$total   = (int) $g['total'];
$sticky  = (int) $params->get('sticky', 1) === 1;
$offset  = max(0, (int) $params->get('sticky_offset', 0));
$search  = (int) $params->get('show_search', 1) === 1;
$counter = (int) $params->get('show_count', 1) === 1;
$letters = (int) $params->get('show_letters', 1) === 1;
$links   = (int) $params->get('link_related', 1) === 1;
$style   = ($sticky && $offset > 0) ? ' style="--fsn-top:' . $offset . 'px"' : '';

$look = (string) $params->get('look', 'corporate');

if (!in_array($look, array('corporate', 'classic', 'simple', 'elegant', 'chaotic', 'civic', 'friendly'), true)) {
	$look = 'corporate';
}

// Corporate and Classic live in the main stylesheet; the other looks load their own file, only when used.
if (!in_array($look, array('corporate', 'classic'), true)) {
	$wa->useStyle('mod_fishionary.looks');
}

// Letters down the left or right side (a bar across the top on phones).
$rail = $letters ? (string) $params->get('letters_pos', 'top') : 'top';
$rail = in_array($rail, array('left', 'right'), true) ? $rail : '';

// Export is shown to the chosen access level; it only holds what that person already sees on the page.
$levels    = array(1);
$user      = $app->getIdentity();

if ($user && method_exists($user, 'getAuthorisedViewLevels')) {
	$levels = array_map('intval', (array) $user->getAuthorisedViewLevels());
}

$canExport = (int) $params->get('show_export', 1) === 1 && in_array((int) $params->get('export_access', 1), $levels, true);
$fileName  = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $params->get('export_name', 'glossary')), '-');
$fileName  = $fileName === '' ? 'glossary' : $fileName;

$classes = 'fsn fsn--' . $look . ($sticky ? ' fsn--sticky' : '') . ($rail !== '' ? ' fsn--rail-' . $rail : '');
$gid     = static fn(string $letter): string => 'fsn' . $mid . '_letter_' . ($letter === '#' ? '0' : $letter);

$nav = static function (string $extra) use ($g, $gid, $e): void {
	echo '<nav class="fsn-letters' . $extra . '" aria-label="' . $e(Text::_('MOD_FISHIONARY_JUMP')) . '"><ul>';

	foreach (array_merge(isset($g['groups']['#']) ? array('#') : array(), range('A', 'Z')) as $l) {
		if (isset($g['groups'][$l])) {
			echo '<li><a href="#' . $gid($l) . '">' . $e($l) . '</a></li>';
		} else {
			echo '<li><span class="fsn-off" aria-hidden="true">' . $e($l) . '</span></li>';
		}
	}

	echo '</ul></nav>' . "\n";
};

$exportData = $canExport
	? ' data-fsn-file="' . $e($fileName) . '" data-fsn-x-all="' . $e(Text::_('MOD_FISHIONARY_EXPORT_ALL')) . '" data-fsn-x-some="' . $e(Text::_('MOD_FISHIONARY_EXPORT_SOME')) . '"'
	: '';
?>
<div class="<?= $classes ?>" id="fsn<?= $mid ?>" data-fsn data-fsn-total="<?= $total ?>" data-fsn-rank="<?= (int) $params->get('rank', 1) ?>" data-fsn-highlight="<?= (int) $params->get('highlight', 1) ?>" data-fsn-all="<?= $e(Text::_('MOD_FISHIONARY_COUNT_ALL')) ?>" data-fsn-one="<?= $e(Text::_('MOD_FISHIONARY_COUNT_ONE')) ?>" data-fsn-some="<?= $e(Text::_('MOD_FISHIONARY_COUNT_SOME')) ?>" data-fsn-none="<?= $e(Text::_('MOD_FISHIONARY_NONE')) ?>" data-fsn-more="<?= $e(Text::_('MOD_FISHIONARY_MORE')) ?>" data-fsn-less="<?= $e(Text::_('MOD_FISHIONARY_LESS')) ?>"<?= $exportData ?><?= $style ?>>
<?php if ($search || $canExport || ($letters && $rail === '')) : ?>
	<div class="fsn-bar">
<?php if ($search || $canExport) : ?>
		<div class="fsn-tools">
<?php if ($search) : ?>
			<div class="fsn-search">
				<label class="fsn-lab" for="fsn<?= $mid ?>_q"><?= $e(Text::_('MOD_FISHIONARY_SEARCH_LABEL')) ?></label>
				<input class="fsn-input" id="fsn<?= $mid ?>_q" type="search" autocomplete="off" spellcheck="false" placeholder="<?= $e(Text::_('MOD_FISHIONARY_SEARCH_PLACEHOLDER')) ?>">
				<span class="fsn-count<?= $counter ? '' : ' fsn-vh' ?>" role="status"><?= $e(str_replace('{n}', number_format($total), $total === 1 ? Text::_('MOD_FISHIONARY_COUNT_ONE') : Text::_('MOD_FISHIONARY_COUNT_ALL'))) ?></span>
			</div>
<?php endif; ?>
<?php if ($canExport) : ?>
			<div class="fsn-export" hidden>
				<button type="button" class="fsn-xbtn" id="fsn<?= $mid ?>_xb" aria-expanded="false" aria-controls="fsn<?= $mid ?>_x"><?= $e(Text::_('MOD_FISHIONARY_EXPORT')) ?></button>
				<div class="fsn-xmenu" id="fsn<?= $mid ?>_x" hidden>
					<p class="fsn-xnote"></p>
					<button type="button" data-fsn-x="csv"><?= $e(Text::_('MOD_FISHIONARY_EXPORT_CSV')) ?></button>
					<button type="button" data-fsn-x="json"><?= $e(Text::_('MOD_FISHIONARY_EXPORT_JSON')) ?></button>
					<button type="button" data-fsn-x="print"><?= $e(Text::_('MOD_FISHIONARY_EXPORT_PRINT')) ?></button>
				</div>
			</div>
<?php endif; ?>
		</div>
<?php endif; ?>
<?php if ($letters && $rail === '') : ?>
		<?php $nav(''); ?>
<?php endif; ?>
	</div>
<?php endif; ?>
<?php if ($rail !== '') : ?>
	<div class="fsn-body">
<?php if ($rail === 'left') : ?>
		<?php $nav(' fsn-rail'); ?>
<?php endif; ?>
		<div class="fsn-main">
<?php endif; ?>
	<p class="fsn-empty" hidden><?= $e(Text::_('MOD_FISHIONARY_NONE')) ?></p>
	<table class="fsn-table">
		<caption class="fsn-vh"><?= $e(Text::_('MOD_FISHIONARY_CAPTION')) ?></caption>
		<thead>
			<tr>
<?php foreach ($cols as $field => $label) : ?>
				<th scope="col"><?= $e($label) ?></th>
<?php endforeach; ?>
			</tr>
		</thead>
<?php foreach ($g['groups'] as $letter => $items) : ?>
		<tbody class="fsn-grp" id="<?= $gid((string) $letter) ?>">
			<tr class="fsn-lt"><th colspan="<?= count($cols) ?>" scope="rowgroup"><?= $e($letter) ?></th></tr>
<?php foreach ($items as $item) : ?>
			<tr class="fsn-row" id="<?= $e($item['id']) ?>">
				<th class="fsn-term" scope="row"><?= $e($item['term']) ?></th>
<?php if (isset($cols['meaning'])) : ?>
				<td class="fsn-meaning" data-label="<?= $e($cols['meaning']) ?>"><?= $e($item['meaning']) ?></td>
<?php endif; ?>
<?php if (isset($cols['definition'])) : ?>
<?php if ($item['short'] !== null) : ?>
				<td class="fsn-def" data-fsn-cut data-label="<?= $e($cols['definition']) ?>"><span class="fsn-s"><?= $e($item['short']) ?></span><span class="fsn-f"><?= $e($item['definition']) ?></span> <button type="button" class="fsn-more" aria-expanded="false"><?= $e(Text::_('MOD_FISHIONARY_MORE')) ?><span class="fsn-vh"><?= $e(Text::sprintf('MOD_FISHIONARY_ABOUT', $item['term'])) ?></span></button></td>
<?php else : ?>
				<td class="fsn-def" data-label="<?= $e($cols['definition']) ?>"><?= $e($item['definition']) ?></td>
<?php endif; ?>
<?php endif; ?>
<?php if (isset($cols['related'])) : ?>
				<td class="fsn-rel" data-label="<?= $e($cols['related']) ?>"><?php
	$parts = array();

	foreach ($item['related'] as $r) {
		$parts[] = ($links && $r['id'] !== null) ? '<a class="fsn-ri" href="#' . $e($r['id']) . '">' . $e($r['text']) . '</a>' : '<span class="fsn-ri">' . $e($r['text']) . '</span>';
	}

	echo implode(', ', $parts);
?></td>
<?php endif; ?>
			</tr>
<?php endforeach; ?>
		</tbody>
<?php endforeach; ?>
	</table>
<?php if ($rail !== '') : ?>
		</div>
<?php if ($rail === 'right') : ?>
		<?php $nav(' fsn-rail'); ?>
<?php endif; ?>
	</div>
<?php endif; ?>
</div>
