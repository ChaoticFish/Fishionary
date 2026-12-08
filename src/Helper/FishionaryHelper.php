<?php

/**
 * @package    mod_fishionary
 * @version    0.5.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Module\Fishionary\Site\Helper;

\defined('_JEXEC') or die;

use ChaoticFishDesign\Module\Fishionary\Site\Source\FileSource;
use ChaoticFishDesign\Module\Fishionary\Site\Source\SourceInterface;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * Reads glossary entries and shapes them for the template.
 *
 * The entries come from one step only (source()). It reads CSV and JSON files
 * today (Source\FileSource); a database source can implement the same interface
 * later without touching the template, the script or the styles.
 */
class FishionaryHelper
{
	/** A definition is only cut when at least this many characters would be hidden. */
	private const TOLERANCE = 20;

	/**
	 * Build everything the template needs.
	 *
	 * @param   Registry  $params    Module parameters.
	 * @param   integer   $moduleId  Module ID (makes the anchors unique per module).
	 * @param   string    $root      Site root folder; CSV files must live inside it.
	 *
	 * @return  array  cols, entries (flat, sorted), groups (by letter), letters, total, warnings
	 */
	public function getGlossary(Registry $params, int $moduleId, string $root): array
	{
		$warnings = array();
		$loaded   = $this->source($params)->load((string) $params->get('csv_files', ''), $root, $warnings);
		$comma    = $params->get('related_split', 'semi') === 'comma';
		$limit    = max(0, (int) $params->get('char_limit', 200));

		$entries = array();
		$seen    = array();

		foreach ($loaded['entries'] as $raw) {
			$term = $this->clean($raw['term']);

			if ($term === '') {
				continue;
			}

			$meaning    = $this->clean($raw['meaning']);
			$definition = $this->clean($raw['definition']);
			$dedupe     = md5(mb_strtolower($term . '|' . $meaning . '|' . $definition));

			if (isset($seen[$dedupe])) {
				continue;
			}

			$seen[$dedupe] = true;
			$folded        = $this->fold($term);
			$key           = preg_replace('/^[^a-z0-9]+/', '', $folded);
			$key           = $key === '' ? $folded : $key;
			$first         = strtoupper(substr($key, 0, 1));

			$entries[] = array(
				'term'       => $term,
				'meaning'    => $meaning,
				'definition' => $definition,
				'short'      => $this->cut($definition, $limit),
				'relatedRaw' => $this->splitRelated($raw['related'], $comma),
				'key'        => $key,
				'folded'     => $folded,
				'letter'     => ($first !== '' && ctype_alpha($first)) ? $first : '#',
			);
		}

		usort($entries, static function (array $a, array $b): int {
			$la = $a['letter'] === '#' ? '' : $a['letter'];
			$lb = $b['letter'] === '#' ? '' : $b['letter'];

			return strcmp($la, $lb) ?: strnatcasecmp($a['key'], $b['key']);
		});

		// Anchors, then related links (which need every anchor to exist first).
		$ids   = array();
		$byKey = array();

		foreach ($entries as $i => $e) {
			$slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $e['folded']), '-');
			$slug = $slug === '' ? 'entry' : $slug;
			$id   = 'fsn' . $moduleId . '-' . $slug;

			for ($n = 2; isset($ids[$id]); $n++) {
				$id = 'fsn' . $moduleId . '-' . $slug . '-' . $n;
			}

			$ids[$id]             = true;
			$entries[$i]['id']    = $id;
			$byKey[$e['folded']]  = $byKey[$e['folded']] ?? $id;
		}

		$groups = array();
		$cols   = array('term' => $loaded['labels']['term'] ?? Text::_('MOD_FISHIONARY_COL_TERM'));

		foreach ($entries as $i => $e) {
			$related = array();

			foreach ($e['relatedRaw'] as $text) {
				$target    = $byKey[$this->fold($text)] ?? null;
				$related[] = array('text' => $text, 'id' => ($target !== $e['id']) ? $target : null);
			}

			$entries[$i]['related'] = $related;
			unset($entries[$i]['relatedRaw'], $entries[$i]['folded']);

			foreach (array('meaning', 'definition', 'related') as $field) {
				if (!empty($entries[$i][$field])) {
					$cols[$field] = $loaded['labels'][$field] ?? Text::_('MOD_FISHIONARY_COL_' . strtoupper($field));
				}
			}
		}

		// Keep the columns in a fixed order whatever the file had.
		$ordered = array();

		foreach (array('term', 'meaning', 'definition', 'related') as $field) {
			if (isset($cols[$field])) {
				$ordered[$field] = $cols[$field];
			}
		}

		foreach ($entries as $e) {
			$groups[$e['letter']][] = $e;
		}

		return array(
			'cols'     => $ordered,
			'entries'  => $entries,
			'groups'   => $groups,
			'total'    => count($entries),
			'warnings' => $warnings,
		);
	}

	/**
	 * The one place a source is chosen. Files today; a database source would
	 * implement SourceInterface and be returned here when the setting asks for it.
	 */
	private function source(Registry $params): SourceInterface
	{
		return new FileSource();
	}

	private function splitRelated(string $value, bool $comma): array
	{
		$parts = preg_split($comma ? '/\s*[;|,\r\n]+\s*/' : '/\s*[;|\r\n]+\s*/', $value, -1, PREG_SPLIT_NO_EMPTY);
		$out   = array();

		foreach ($parts as $part) {
			$part = $this->clean($part);

			if ($part !== '') {
				$out[] = $part;
			}
		}

		return $out;
	}

	private function clean(string $value): string
	{
		return trim((string) preg_replace('/\s+/u', ' ', $value));
	}

	/**
	 * Cut a definition near the limit, at a space if one is close. Null = keep whole.
	 */
	private function cut(string $text, int $limit): ?string
	{
		if ($limit <= 0 || mb_strlen($text) <= $limit + self::TOLERANCE) {
			return null;
		}

		$head  = mb_substr($text, 0, $limit);
		$space = mb_strrpos($head, ' ');

		if ($space !== false && $space >= $limit * 0.6) {
			$head = mb_substr($head, 0, $space);
		}

		return rtrim($head, " ,;:-") . "\u{2026}";
	}

	/**
	 * Lower-case ASCII version of a term, used for sorting, anchors and matching related terms.
	 */
	private function fold(string $text): string
	{
		static $transliterator = null;

		if ($transliterator === null) {
			$transliterator = class_exists('\Transliterator') ? (\Transliterator::create('Any-Latin; Latin-ASCII; Lower()') ?: false) : false;
		}

		$out = $transliterator ? $transliterator->transliterate($text) : false;

		if (!is_string($out)) {
			$out = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
			$out = mb_strtolower($out === false ? $text : $out);
		}

		return trim($out);
	}
}
