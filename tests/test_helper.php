<?php

/**
 * Helper and template tests. Run: php tests/test_helper.php
 */

require __DIR__ . '/harness.php';

$fail = 0;
$pass = 0;

function ok($cond, $label)
{
	global $fail, $pass;

	if ($cond) {
		$pass++;
	} else {
		$fail++;
		echo "FAIL: $label\n";
	}
}

$root = sys_get_temp_dir() . '/fsnroot_' . getmypid();
@mkdir($root . '/files/g', 0777, true);
@mkdir($root . '/outside', 0777, true);
$site = $root . '/site';
@mkdir($site . '/files/g', 0777, true);

$w = static function (string $rel, string $data) use ($site) {
	file_put_contents($site . '/' . $rel, $data);
};

$w('files/a.csv', "Acronym,Meaning,Definition,Related terms\nATO,Authority to Operate,Permission to run.,RMF; POA&M\nRMF,Risk Management Framework,A process.,ATO\n");
$w('files/b.csv', "Related Terms,Definition,Acronym,Meaning\nATO,Another reading.,ATO,Authority to Operate\nZed,Last one.,ZED,Zed Meaning\n");
$w('files/terms.csv', "Term,Definition\nCache,A nearby copy.\nBandwidth,How much data.\n");
$w('files/bom.csv', "\xEF\xBB\xBFTerm;Definition\nÉcole;Un lieu.\n");
$w('files/cp1252.csv', "Term,Definition\n" . mb_convert_encoding("Café,A place with \xE2\x80\x9Cquotes\xE2\x80\x9D", 'Windows-1252', 'UTF-8') . "\n");
$w('files/tabs.csv', "Term\tDefinition\nTabbed\tYes.\n");
$w('files/nohead.csv', "Foo,Bar,Baz\nAlpha,Alpha means,Alpha defined\n");
$w('files/g/one.csv', "Term,Definition\nOne,First.\n");
$w('files/g/two.csv', "Term,Definition\nTwo,Second.\n");
$w('files/g/notes.txt', "x");
$w('files/evil.txt', "Term,Definition\nX,Y\n");
file_put_contents($root . '/outside/secret.csv', "Term,Definition\nSecret,Nope.\n");
@symlink($root . '/outside/secret.csv', $site . '/files/link.csv');

// 1. Standard layout
$g = fsn_glossary(array('csv_files' => 'files/a.csv'), $site);
ok($g['total'] === 2, 'two entries');
ok(array_keys($g['cols']) === array('term', 'meaning', 'definition', 'related'), 'four columns in order');
ok($g['cols']['term'] === 'Acronym' && $g['cols']['related'] === 'Related terms', 'labels from header');
ok($g['entries'][0]['term'] === 'ATO', 'sorted A first');
$ato = $g['entries'][0];
ok($ato['related'][0]['text'] === 'RMF' && $ato['related'][0]['id'] === 'fsn1-rmf', 'related term linked to its entry');
ok($ato['related'][1]['text'] === 'POA&M' && $ato['related'][1]['id'] === null, 'unknown related term stays plain');

// 2. Two files, different column order, merged and sorted; ATO twice is kept (different definition)
$g = fsn_glossary(array('csv_files' => "files/a.csv\nfiles/b.csv"), $site, 7);
ok($g['total'] === 4, 'merged four entries (' . $g['total'] . ')');
$ids = array_column($g['entries'], 'id');
ok(count($ids) === count(array_unique($ids)), 'ids unique');
ok(in_array('fsn7-ato', $ids, true) && in_array('fsn7-ato-2', $ids, true), 'duplicate term gets -2');
$z = array_values(array_filter($g['entries'], fn($e) => $e['term'] === 'ZED'))[0];
ok($z['meaning'] === 'Zed Meaning' && $z['definition'] === 'Last one.', 'file with other column order mapped by header');

// 3. Identical rows in two files are dropped
$w('files/a_copy.csv', file_get_contents($site . '/files/a.csv'));
$g = fsn_glossary(array('csv_files' => "files/a.csv\nfiles/a_copy.csv"), $site);
ok($g['total'] === 2, 'exact duplicates dropped');

// 4. Term/definition only
$g = fsn_glossary(array('csv_files' => 'files/terms.csv'), $site);
ok(array_keys($g['cols']) === array('term', 'definition'), 'two columns only');
ok($g['entries'][0]['term'] === 'Bandwidth', 'sorted');

// 5. BOM, semicolons, accents
$g = fsn_glossary(array('csv_files' => 'files/bom.csv'), $site);
ok($g['total'] === 1 && $g['entries'][0]['term'] === 'École' && $g['entries'][0]['letter'] === 'E', 'BOM stripped, semicolon delimiter, accent groups under E');
ok($g['entries'][0]['id'] === 'fsn1-ecole', 'accent folded in anchor');

// 6. Windows-1252
$g = fsn_glossary(array('csv_files' => 'files/cp1252.csv'), $site);
ok($g['entries'][0]['term'] === 'Café', 'cp1252 term converted');
ok(strpos($g['entries'][0]['definition'], "\u{201C}quotes\u{201D}") !== false, 'cp1252 curly quotes converted');

// 7. Tabs
$g = fsn_glossary(array('csv_files' => 'files/tabs.csv'), $site);
ok($g['total'] === 1 && $g['entries'][0]['definition'] === 'Yes.', 'tab delimiter');

// 8. Unknown headers -> column order, with a warning
$g = fsn_glossary(array('csv_files' => 'files/nohead.csv'), $site);
ok($g['entries'][0]['term'] === 'Alpha' && $g['entries'][0]['definition'] === 'Alpha defined', 'positional fallback');
ok(count($g['warnings']) === 1, 'warning for unrecognised headers');

// 9. Glob and safety
$g = fsn_glossary(array('csv_files' => 'files/g/*'), $site);
ok($g['total'] === 2, 'glob reads both csv files, skips notes.txt');
ok(count($g['warnings']) === 0, 'glob skips non-csv files quietly');
$g = fsn_glossary(array('csv_files' => '../outside/secret.csv'), $site);
ok($g['total'] === 0 && $g['warnings'], '.. refused');
$g = fsn_glossary(array('csv_files' => 'files/link.csv'), $site);
ok($g['total'] === 0 && $g['warnings'], 'symlink out of the site refused');
$g = fsn_glossary(array('csv_files' => 'files/evil.txt'), $site);
ok($g['total'] === 0 && $g['warnings'], 'non-csv refused');
$g = fsn_glossary(array('csv_files' => '/etc/passwd'), $site);
ok($g['total'] === 0 && $g['warnings'], 'absolute path is treated as inside the site, so not found');
$g = fsn_glossary(array('csv_files' => 'files/missing.csv'), $site);
ok($g['total'] === 0 && $g['warnings'], 'missing file warns');

// 10. Related splitting
$w('files/rel.csv', "Term,Definition,Related\nOne,x,\"Two, Three; Four\"\nTwo,x,\nThree,x,\nFour,x,\n");
$g = fsn_glossary(array('csv_files' => 'files/rel.csv'), $site);
$one = array_values(array_filter($g['entries'], fn($e) => $e['term'] === 'One'))[0];
ok(count($one['related']) === 2 && $one['related'][0]['text'] === 'Two, Three', 'default split keeps commas inside a term');
$g = fsn_glossary(array('csv_files' => 'files/rel.csv', 'related_split' => 'comma'), $site);
$one = array_values(array_filter($g['entries'], fn($e) => $e['term'] === 'One'))[0];
ok(count($one['related']) === 3 && $one['related'][0]['id'] === 'fsn1-two', 'comma split links each');

// 11. Cutting
$long = str_repeat('word ', 60);
$w('files/long.csv', "Term,Definition\nLong," . trim($long) . "\nBarely,\"" . str_repeat('a', 210) . "\"\nShort,Tiny.\n");
$g = fsn_glossary(array('csv_files' => 'files/long.csv', 'char_limit' => 200), $site);
$by = array();

foreach ($g['entries'] as $e) {
	$by[$e['term']] = $e;
}

ok($by['Long']['short'] !== null && mb_strlen($by['Long']['short']) <= 201, 'long definition cut');
ok(mb_substr($by['Long']['short'], -1) === "\u{2026}", 'cut ends with an ellipsis');
ok($by['Barely']['short'] === null, 'only just over the limit stays whole');
ok($by['Short']['short'] === null, 'short stays whole');
$g = fsn_glossary(array('csv_files' => 'files/long.csv', 'char_limit' => 0), $site);
ok(array_filter(array_column($g['entries'], 'short')) === array(), 'limit 0 never cuts');

// 12. Sorting and groups
$w('files/sort.csv', "Term,Definition\n10G,a\n5G,b\n(U),c\nAlpha,d\nÅngström,e\nZebra,f\nbeta,g\n");
$g = fsn_glossary(array('csv_files' => 'files/sort.csv'), $site);
$terms = array_column($g['entries'], 'term');
ok($terms === array('5G', '10G', 'Alpha', 'Ångström', 'beta', '(U)', 'Zebra'), 'natural sort, case-insensitive, symbol skipped: ' . implode(',', $terms));
ok(array_keys($g['groups'])[0] === '#' && isset($g['groups']['A']) && count($g['groups']['A']) === 2, 'digits and symbols under #, Å under A');

// 13. Template
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site, 3);
ok(strpos($html, 'id="fsn3_letter_A"') !== false && strpos($html, 'href="#fsn3_letter_A"') !== false, 'letter anchors');
ok(strpos($html, '<span class="fsn-off" aria-hidden="true">B</span>') !== false, 'empty letter greyed');
ok(strpos($html, 'id="fsn3-ato"') !== false, 'row anchor');
ok(strpos($html, '<a href="#fsn3-rmf">RMF</a>') !== false, 'related link rendered');
ok(preg_match('/<th class="fsn-term" scope="row">ATO<\/th>/', $html) === 1, 'term is a row header');
ok(strpos($html, 'POA&amp;M') !== false && strpos($html, 'POA&M') === false, 'text escaped');
$html = fsn_render(array('csv_files' => 'files/long.csv', 'char_limit' => 200), $site);
ok(strpos($html, 'data-fsn-cut') !== false && strpos($html, 'class="fsn-more"') !== false, 'More button on cut definition');
ok(substr_count($html, 'data-fsn-cut') === 1, 'only the long one is cut');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'show_search' => 0, 'show_letters' => 0, 'sticky' => 0, 'link_related' => 0), $site);
ok(strpos($html, 'fsn-input') === false && strpos($html, 'fsn-letters') === false && strpos($html, 'fsn--sticky') === false && strpos($html, '<a href="#fsn1-rmf">') === false, 'switches turn parts off');
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'class="fsn fsn--sticky"') !== false && strpos($html, 'fsn--classic') === false, 'corporate is the default look (no extra class)');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'classic'), $site);
ok(strpos($html, 'class="fsn fsn--classic fsn--sticky"') !== false, 'classic look adds its class');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'bogus'), $site);
ok(strpos($html, 'fsn--classic') === false, 'unknown look falls back to corporate');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'sticky_offset' => 40), $site);
ok(strpos($html, 'style="--fsn-top:40px"') !== false, 'sticky offset');
$html = fsn_render(array('csv_files' => 'files/missing.csv'), $site, 1, true);
ok(strpos($html, 'alert-warning') !== false && strpos($html, 'fsn-table') === false, 'admins see a warning, no table');
$html = fsn_render(array('csv_files' => 'files/missing.csv'), $site, 1, false);
ok(trim($html) === '', 'visitors see nothing');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'show_count' => 0), $site);
ok(strpos($html, 'fsn-count fsn-vh') !== false, 'count hidden but kept for screen readers');
$html = fsn_render(array('csv_files' => 'files/terms.csv'), $site);
ok(strpos($html, 'class="fsn-meaning"') === false && strpos($html, 'class="fsn-rel"') === false && substr_count($html, '<th scope="col">') === 2, 'only the columns that exist');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
