<?php

/**
 * @package    mod_fishionary
 * @version    0.3.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Module\Fishionary\Site\Source;

\defined('_JEXEC') or die;

/**
 * Where glossary entries come from. The files source reads CSV and JSON; a
 * database source would implement the same method.
 */
interface SourceInterface
{
	/**
	 * @param   string  $setting   What the module setting holds (file paths today).
	 * @param   string  $root      Site root folder.
	 * @param   array   $warnings  Notes for people who manage modules (added to).
	 *
	 * @return  array  entries: list of [term, meaning, definition, related] strings; labels: [field => header text]
	 */
	public function load(string $setting, string $root, array &$warnings): array;
}
