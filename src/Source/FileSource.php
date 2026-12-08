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
 * Reads glossary entries from CSV and JSON files inside the site folder.
 *
 * Every file, whatever its type, is turned into a header row plus data rows,
 * and the same header matching then finds the term, meaning, definition and
 * related columns. That is why CSV and JSON files can be mixed in one glossary.
 */
class FileSource implements SourceInterface
{
	/** Files larger than this are skipped (bytes). */
	private const MAX_BYTES = 10485760;

	/** Keys that may hold the list of entries in a JSON file shaped like {"entries": [...]}. */
	private const WRAPPERS = array('entries', 'terms', 'glossary', 'items', 'data', 'rows', 'records', 'definitions');

	/** Header names (letters only, lower case) that map to each field. */
	private const ALIASES = array(
		'term'       => array('term', 'acronym', 'abbreviation', 'abbr', 'initialism', 'word', 'name', 'entry'),
		'meaning'    => array('meaning', 'expansion', 'standsfor', 'fullform', 'longform', 'spelledout', 'fullname', 'expanded'),
		'definition' => array('definition', 'description', 'def', 'defn', 'explanation', 'details'),
		'related'    => array('related', 'relatedterms', 'seealso', 'see', 'relateditems'),
	);

	public function load(string $setting, string $root, array &$warnings): array
	{
		return $this->fromFiles($this->listFiles($setting, $root, $warnings), $warnings);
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

				if (!in_array(strtolower(pathinfo($real, PATHINFO_EXTENSION)), array('csv', 'json'), true)) {
					if (!$pattern) {
						$warnings[] = 'Only .csv and .json files are read: ' . $line;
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
	private function fromFiles(array $files, array &$warnings): array
	{
		$entries = array();
		$labels  = array();

		foreach ($files as $file) {
			$name = basename($file);
			$rows = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'json' ? $this->readJson($file, $warnings) : $this->readCsv($file, $warnings);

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

	/**
	 * Read a file as UTF-8 text (BOM and UTF-16 handled, Windows-1252 as the fallback).
	 */
	private function decodeText(string $file, array &$warnings): ?string
	{
		$name = basename($file);

		if (filesize($file) > self::MAX_BYTES) {
			$warnings[] = $name . ' is larger than 10 MB and was skipped.';

			return null;
		}

		$text = file_get_contents($file);

		if ($text === false) {
			$warnings[] = $name . ' could not be read.';

			return null;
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

		return $text;
	}

	private function readCsv(string $file, array &$warnings): array
	{
		$text = $this->decodeText($file, $warnings);

		if ($text === null) {
			return array();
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
	 * JSON is turned into the same header-plus-rows table CSV gives.
	 *
	 * Shapes read: a list of objects ({"term": ..., "definition": ...}); a list of
	 * lists whose first row is the header; an object holding such a list under
	 * entries / terms / glossary / items / data / rows / records / definitions;
	 * and an object keyed by term ({"API": "..."} or {"API": {"meaning": ...}}).
	 */
	private function readJson(string $file, array &$warnings): array
	{
		$name = basename($file);
		$text = $this->decodeText($file, $warnings);

		if ($text === null) {
			return array();
		}

		$data = json_decode($text, true, 32);

		if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
			$warnings[] = $name . ' is not valid JSON (' . json_last_error_msg() . ').';

			return array();
		}

		if (!is_array($data)) {
			$warnings[] = $name . ': expected a list of entries.';

			return array();
		}

		if (!array_is_list($data)) {
			foreach (self::WRAPPERS as $key) {
				foreach ($data as $k => $v) {
					if (strtolower((string) $k) === $key && is_array($v) && $v !== array() && array_is_list($v)) {
						$data = $v;
						break 2;
					}
				}
			}
		}

		if ($data === array()) {
			return array();
		}

		$rows = array_is_list($data) ? $this->rowsFromList($data) : $this->rowsFromMap($data);

		if (!$rows) {
			$warnings[] = $name . ': no entries found (expected objects like {"term": "...", "definition": "..."}).';
		}

		return $rows;
	}

	private function rowsFromList(array $list): array
	{
		$first = reset($list);

		if (is_array($first) && array_is_list($first)) {
			return array_map(fn($row) => is_array($row) ? array_map(array($this, 'cell'), array_values($row)) : array(), $list);
		}

		// Keys are matched without regard to case ("Term" and "term" are one column).
		$header = array();

		foreach ($list as $item) {
			if (is_array($item) && !array_is_list($item)) {
				foreach (array_keys($item) as $key) {
					$header[strtolower((string) $key)] = $header[strtolower((string) $key)] ?? (string) $key;
				}
			}
		}

		if (!$header) {
			return array();
		}

		$rows = array(array_values($header));

		foreach ($list as $item) {
			if (!is_array($item) || array_is_list($item)) {
				continue;
			}

			$lower = array();

			foreach ($item as $key => $value) {
				$lower[strtolower((string) $key)] = $value;
			}

			$rows[] = array_map(fn($key) => $this->cell($lower[$key] ?? ''), array_keys($header));
		}

		return $rows;
	}

	private function rowsFromMap(array $map): array
	{
		$columns = array();
		$scalars = false;

		foreach ($map as $value) {
			if (is_array($value) && !array_is_list($value)) {
				foreach (array_keys($value) as $key) {
					$columns[strtolower((string) $key)] = $columns[strtolower((string) $key)] ?? (string) $key;
				}
			} else {
				$scalars = true;
			}
		}

		if ($scalars && !isset($columns['definition'])) {
			$columns = array('definition' => 'Definition') + $columns;
		}

		$rows = array(array_merge(array('Term'), array_values($columns)));

		foreach ($map as $term => $value) {
			$row   = array((string) $term);
			$lower = array();

			if (is_array($value) && !array_is_list($value)) {
				foreach ($value as $key => $v) {
					$lower[strtolower((string) $key)] = $v;
				}
			} else {
				$lower['definition'] = $value;
			}

			foreach (array_keys($columns) as $key) {
				$row[] = $this->cell($lower[$key] ?? '');
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/** A JSON value as cell text: lists of words become one per line (the related-terms splitter reads lines). */
	private function cell($value): string
	{
		if (is_array($value)) {
			return implode("\n", array_filter(array_map(fn($v) => is_scalar($v) ? (string) $v : '', array_values($value)), 'strlen'));
		}

		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}

		return is_scalar($value) ? (string) $value : '';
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
}
