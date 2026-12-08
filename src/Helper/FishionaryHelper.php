<?php

/**
 * @package    mod_fishionary
 * @version    0.1.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Module\Fishionary\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * Reads glossary entries and shapes them for the template.
 *
 * The entries come from one step only (loadEntries). It reads CSV files today;
 * a database source can replace it later without touching the template, the
 * script or the styles, as long as it returns the same entry arrays.
 */
class FishionaryHelper
{
	/** Files larger than this are skipped (bytes). */
	private const MAX_BYTES = 10485760;

	/** A definition is only cut when at least this many characters would be hidden. */
	private const TOLERANCE = 20;

	/** Header names (letters only, lower case) that map to each field. */
	private const ALIASES = array(
		'term'       => array('term', 'acronym', 'abbreviation', 'abbr', 'initialism', 'word', 'name', 'entry'),
		'meaning'    => array('meaning', 'expansion', 'standsfor', 'fullform', 'longform', 'spelledout', 'fullname', 'expanded'),
		'definition' => array('definition', 'description', 'def', 'defn', 'explanation', 'details'),
		'related'    => array('related', 'relatedterms', 'seealso', 'see', 'relateditems'),
	);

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
		$loaded   = $this->loadEntries($params, $root, $warnings);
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
	 * The one place entries come from. Returns raw entries (term, meaning,
	 * definition, related as strings) and any header labels the source had.
	 */
	private function loadEntries(Registry $params, string $root, array &$warnings): array
	{
		// Later: if ($params->get('source') === 'db') { return $this->fromDatabase($params, $warnings); }
		$files = $this->listFiles((string) $params->get('csv_files', ''), $root, $warnings);

		return $this->fromCsv($files, $warnings);
	}

	/**
	 * Turn the settings text (one path per line, "*" allowed) into real, checked files.
	 */
	private function listFiles(string $setting, string $root, array &$warnings): array
	{
		$files    = array();
		$rootReal = realpath($root);

		if ($rootReal === false) {
			$warnings[] = 'The site root could not be resolved.';

			return $files;
		}

		foreach (preg_split('/\R/', $setting, -1, PREG_SPLIT_NO_EMPTY) as $line) {
			$line = trim(str_replace('\\', '/', $line));

			if ($line === '') {
				continue;
			}

			if (strpos($line, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $line)) {
				$warnings[] = 'Not allowed (no ".." in paths): ' . $line;
				continue;
			}

			$line = ltrim($line, '/');

			$pattern = strpbrk($line, '*?[') !== false;

			if ($pattern) {
				$found = glob($rootReal . '/' . $line) ?: array();

				if (!$found) {
					$warnings[] = 'No files match: ' . $line;
				}
			} else {
				$found = array($rootReal . '/' . $line);
			}

			foreach ($found as $path) {
				$real = realpath($path);

				if ($real === false || !is_file($real)) {
					$warnings[] = 'File not found: ' . $line;
					continue;
				}

				if (strncmp($real, $rootReal . DIRECTORY_SEPARATOR, strlen($rootReal) + 1) !== 0) {
					$warnings[] = 'The file must be inside the site folder: ' . $line;
					continue;
				}

				if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) !== 'csv') {
					if (!$pattern) {
						$warnings[] = 'Only .csv files are read: ' . $line;
					}

					continue;
				}

				$files[$real] = $real;
			}
		}

		return array_values($files);
	}

	/**
	 * Read each file with its own header mapping, so files with the same
	 * headers in a different order still merge.
	 */
	private function fromCsv(array $files, array &$warnings): array
	{
		$entries = array();
		$labels  = array();

		foreach ($files as $file) {
			$name = basename($file);
			$rows = $this->readCsv($file, $warnings);

			if (count($rows) < 2) {
				if ($rows) {
					$warnings[] = $name . ': no entries below the header row.';
				}

				continue;
			}

			$header = array_shift($rows);
			list($map, $own) = $this->mapHeaders($header, $name, $warnings);

			foreach ($own as $field => $label) {
				$labels[$field] = $labels[$field] ?? $label;
			}

			foreach ($rows as $row) {
				$entry = array();

				foreach (array('term', 'meaning', 'definition', 'related') as $field) {
					$entry[$field] = isset($map[$field], $row[$map[$field]]) ? (string) $row[$map[$field]] : '';
				}

				$entries[] = $entry;
			}
		}

		return array('entries' => $entries, 'labels' => $labels);
	}

	private function readCsv(string $file, array &$warnings): array
	{
		$name = basename($file);

		if (filesize($file) > self::MAX_BYTES) {
			$warnings[] = $name . ' is larger than 10 MB and was skipped.';

			return array();
		}

		$text = file_get_contents($file);

		if ($text === false) {
			$warnings[] = $name . ' could not be read.';

			return array();
		}

		if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
			$text = substr($text, 3);
		} elseif (strncmp($text, "\xFF\xFE", 2) === 0 || strncmp($text, "\xFE\xFF", 2) === 0) {
			$text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
		}

		// Excel's plain "CSV" is Windows-1252, its "CSV UTF-8" is UTF-8.
		if (!mb_check_encoding($text, 'UTF-8')) {
			$text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
		}

		$firstLine = strtok($text, "\n") ?: '';
		$best      = ',';
		$most      = substr_count($firstLine, ',');

		foreach (array(';', "\t") as $try) {
			if (substr_count($firstLine, $try) > $most) {
				$best = $try;
				$most = substr_count($firstLine, $try);
			}
		}

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, $text);
		rewind($stream);

		$rows = array();

		while (($row = fgetcsv($stream, 0, $best, '"', '')) !== false) {
			if ($row === array(null) || !array_filter($row, static fn($v) => trim((string) $v) !== '')) {
				continue;
			}

			$rows[] = $row;
		}

		fclose($stream);

		return $rows;
	}

	/**
	 * Match header names to fields. If no term column is recognised, fall back to
	 * the column order (term, [meaning], definition, [related]) and say so.
	 *
	 * @return  array  [field => column index, field => header text]
	 */
	private function mapHeaders(array $header, string $name, array &$warnings): array
	{
		$map    = array();
		$labels = array();

		foreach ($header as $i => $h) {
			$letters = preg_replace('/[^a-z]/', '', mb_strtolower(trim((string) $h)));

			if ($letters === '') {
				continue;
			}

			foreach (self::ALIASES as $field => $names) {
				if (!isset($map[$field]) && in_array($letters, $names, true)) {
					$map[$field]    = $i;
					$labels[$field] = trim((string) $h);
					break;
				}
			}
		}

		if (!isset($map['term'])) {
			$n      = count($header);
			$orders = array(2 => array('term', 'definition'), 3 => array('term', 'meaning', 'definition'));
			$order  = $orders[$n] ?? ($n >= 4 ? array('term', 'meaning', 'definition', 'related') : array('term'));
			$map    = array();
			$labels = array();

			foreach ($order as $i => $field) {
				$map[$field] = $i;
			}

			$warnings[] = $name . ': header names not recognised, so the column order was used (term, meaning, definition, related).';
		}

		return array($map, $labels);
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
