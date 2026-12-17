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
ok(strpos($html, '<a class="fsn-ri" href="#fsn3-rmf">RMF</a>') !== false, 'related link rendered');
ok(preg_match('/<th class="fsn-term" scope="row">ATO<\/th>/', $html) === 1, 'term is a row header');
ok(strpos($html, 'POA&amp;M') !== false && strpos($html, 'POA&M') === false, 'text escaped');
$html = fsn_render(array('csv_files' => 'files/long.csv', 'char_limit' => 200), $site);
ok(strpos($html, 'data-fsn-cut') !== false && strpos($html, 'class="fsn-more"') !== false, 'More button on cut definition');
ok(substr_count($html, 'data-fsn-cut') === 1, 'only the long one is cut');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'show_search' => 0, 'show_letters' => 0, 'sticky' => 0, 'link_related' => 0), $site);
ok(strpos($html, 'fsn-input') === false && strpos($html, 'fsn-letters') === false && strpos($html, 'fsn--sticky') === false && strpos($html, '<a class="fsn-ri" href="#fsn1-rmf">') === false, 'switches turn parts off');
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'class="fsn fsn--corporate fsn--sticky fsn--hl"') !== false && strpos($html, 'fsn--classic') === false, 'corporate is the default look');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'classic'), $site);
ok(strpos($html, 'class="fsn fsn--classic fsn--sticky fsn--hl"') !== false, 'classic look adds its class');
ok(!in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), 'classic does not load the looks stylesheet');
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

// 14. JSON files
$w('files/j1.json', json_encode(array(
	array('Acronym' => 'API', 'Meaning' => 'Application Programming Interface', 'Definition' => 'A contract.', 'Related terms' => array('SDK', 'REST')),
	array('acronym' => 'SDK', 'DEFINITION' => 'Kit.'),
)));
$g = fsn_glossary(array('csv_files' => 'files/j1.json'), $site);
ok($g['total'] === 2 && $g['entries'][0]['term'] === 'API' && $g['entries'][0]['meaning'] === 'Application Programming Interface', 'json list of objects, header names matched (even with mixed keys)');
ok(count($g['entries'][0]['related']) === 2 && $g['entries'][0]['related'][0]['id'] !== null, 'json related array becomes related links');
$w('files/j2.json', json_encode(array('entries' => array(array('term' => 'Wrapped', 'definition' => 'Yes.')))));
$g = fsn_glossary(array('csv_files' => 'files/j2.json'), $site);
ok($g['total'] === 1 && $g['entries'][0]['term'] === 'Wrapped', 'json {"entries": [...]} wrapper');
$w('files/j3.json', json_encode(array('Cache' => 'A nearby copy.', 'Bandwidth' => array('meaning' => 'Capacity', 'definition' => 'How much data.'))));
$g = fsn_glossary(array('csv_files' => 'files/j3.json'), $site);
ok($g['total'] === 2 && $g['entries'][0]['term'] === 'Bandwidth' && $g['entries'][0]['definition'] === 'How much data.' && $g['entries'][1]['definition'] === 'A nearby copy.', 'json object keyed by term, strings and objects mixed');
$w('files/j4.json', json_encode(array(array('Term', 'Definition'), array('Rows', 'First row is the header.'))));
$g = fsn_glossary(array('csv_files' => 'files/j4.json'), $site);
ok($g['total'] === 1 && $g['entries'][0]['term'] === 'Rows', 'json list of lists with a header row');
$w('files/jbad.json', '{"term": ');
$g = fsn_glossary(array('csv_files' => 'files/jbad.json'), $site);
ok($g['total'] === 0 && strpos(implode(' ', $g['warnings']), 'not valid JSON') !== false, 'broken json gives a note, no crash');
$w('files/jbom.json', "\xEF\xBB\xBF" . json_encode(array(array('term' => 'Écran', 'definition' => 'Screen.')), JSON_UNESCAPED_UNICODE));
$g = fsn_glossary(array('csv_files' => 'files/jbom.json'), $site);
ok($g['total'] === 1 && $g['entries'][0]['term'] === 'Écran', 'json with a BOM');
$g = fsn_glossary(array('csv_files' => "files/a.csv\nfiles/j1.json"), $site);
ok($g['total'] === 4, 'csv and json merge: ' . $g['total']);
$g = fsn_glossary(array('csv_files' => 'files/j3.json', 'related_split' => 'semi'), $site);
@mkdir($site . '/files/jmix');
$w('files/jmix/x.json', json_encode(array(array('term' => 'Xray', 'definition' => 'x'))));
$w('files/jmix/y.csv', "Term,Definition\nYankee,y\n");
$g = fsn_glossary(array('csv_files' => 'files/jmix/*'), $site);
ok($g['total'] === 2 && !$g['warnings'], 'glob picks up both kinds');
$g = fsn_glossary(array('csv_files' => 'files/evil.txt'), $site);
ok(strpos(implode(' ', $g['warnings']), '.json') !== false, 'the "only .csv and .json" note');

// 15. Looks
foreach (array('simple', 'elegant', 'appropriatechaos', 'civic', 'friendly') as $look) {
	$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => $look), $site);
	ok(strpos($html, 'class="fsn fsn--' . $look . ' fsn--sticky fsn--hl"') !== false && in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), "$look look: class and looks stylesheet");
}
fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(!in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), 'corporate does not load the looks stylesheet');

// 15b. Clean Chaos and the old names (0.6.0)
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'cleanchaos'), $site);
ok(strpos($html, 'class="fsn fsn--cleanchaos fsn--chaotic fsn--sticky fsn--hl"') !== false && in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), 'cleanchaos: class, old fsn--chaotic class kept, looks stylesheet');
foreach (array('chaotic', 'chaos') as $old) {
	$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => $old), $site);
	ok(strpos($html, 'class="fsn fsn--cleanchaos fsn--chaotic fsn--sticky fsn--hl"') !== false && in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), "old look value '$old' loads Clean Chaos");
}
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'appropriatechaos'), $site);
ok(strpos($html, 'fsn--appropriatechaos') !== false && strpos($html, 'fsn--chaotic') === false && strpos($html, 'fsn--cleanchaos') === false, 'appropriatechaos does not carry the Clean Chaos classes');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'chaotic', 'allow_view' => 1, 'view_looks' => array('chaotic', 'civic')), $site);
preg_match('/<select[^>]*data-fsn-v="look".*?<\/select>/s', $html, $m);
ok(isset($m[0]) && substr_count($m[0], 'value="cleanchaos" selected') === 1 && strpos($m[0], 'value="chaotic"') === false && substr_count($m[0], '<option') === 2, 'old ticked value and old default both become one Clean Chaos choice');
ok(preg_match('/data-fsn-view="[^"]*look&quot;:&quot;cleanchaos/', $html) === 1, 'the script is handed cleanchaos, not the old name');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => 'chaotic,appropriatechaos', 'view_modes' => array('light', 'dark')), $site);
preg_match('/<select[^>]*data-fsn-v="look".*?<\/select>/s', $html, $m);
ok(isset($m[0]) && strpos($m[0], 'value="cleanchaos"') !== false && strpos($m[0], 'value="appropriatechaos"') !== false, 'comma string with the old name works');
ok(strpos($html, 'class="fsn-vnote"') !== false, 'the always-paper note is in the View menu when Appropriate Chaos can be picked');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => array('civic'), 'view_modes' => array('light', 'dark')), $site);
ok(strpos($html, 'fsn-vnote') === false, 'no note when Appropriate Chaos cannot be picked');
$uris = $GLOBALS['fsn_asset_uris'];
ok(($uris['style:mod_fishionary'] ?? '') === 'mod_fishionary/fishionary.min.css' && ($uris['script:mod_fishionary'] ?? '') === 'mod_fishionary/fishionary.min.js defer', 'template registers its own stylesheet and deferred script (0.5.2 fix)');
fsn_render(array('csv_files' => 'files/a.csv', 'look' => 'civic'), $site);
ok(($GLOBALS['fsn_asset_uris']['style:mod_fishionary.looks'] ?? '') === 'mod_fishionary/fishionary-looks.min.css', 'looks stylesheet registered by the template too');

// 16. Letters on the side
$html = fsn_render(array('csv_files' => 'files/a.csv', 'letters_pos' => 'left'), $site);
ok(strpos($html, 'fsn--rail-left') !== false && strpos($html, 'class="fsn-body"') !== false, 'rail: left class and body wrapper');
ok(strpos($html, 'fsn-letters fsn-rail') < strpos($html, 'class="fsn-main"') && substr_count($html, '<nav') === 1, 'rail left: letters come before the table, only once');
ok(strpos($html, 'class="fsn-bar"') !== false && strpos($html, 'fsn-bar') < strpos($html, 'fsn-body') && strpos(substr($html, 0, strpos($html, 'fsn-body')), 'fsn-letters') === false, 'rail: search bar stays on top without letters');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'letters_pos' => 'right'), $site);
ok(strpos($html, 'fsn--rail-right') !== false && strpos($html, 'fsn-letters fsn-rail') > strpos($html, '</table>'), 'rail right: letters after the table');
ok(substr_count($html, '<div') === substr_count($html, '</div>'), 'rail right: divs balance');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'letters_pos' => 'left', 'show_letters' => 0, 'show_search' => 0, 'show_export' => 0), $site);
ok(strpos($html, 'fsn-rail') === false && strpos($html, 'fsn-body') === false && strpos($html, 'class="fsn-bar"') === false, 'letters off: no rail, no bar when nothing is in it');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'letters_pos' => 'sideways'), $site);
ok(strpos($html, 'fsn-body') === false && strpos($html, 'fsn-letters"') !== false, 'unknown position falls back to the top');

// 17. Export
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'class="fsn-export" hidden') !== false && strpos($html, 'data-fsn-x="csv"') !== false && strpos($html, 'data-fsn-file="glossary"') !== false, 'export on by default for Public (level 1)');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'show_export' => 0), $site);
ok(strpos($html, 'fsn-export') === false && strpos($html, 'data-fsn-file') === false, 'export switched off');
\FsnApp::$levels = array(1);
$html = fsn_render(array('csv_files' => 'files/a.csv', 'export_access' => 2), $site);
ok(strpos($html, 'fsn-export') === false, 'export hidden from a visitor without the access level');
\FsnApp::$levels = array(1, 2);
$html = fsn_render(array('csv_files' => 'files/a.csv', 'export_access' => 2), $site);
ok(strpos($html, 'fsn-export') !== false, 'export shown to a visitor with the access level');
\FsnApp::$levels = array(1);
$html = fsn_render(array('csv_files' => 'files/a.csv', 'export_name' => '../Our Terms 2026!'), $site);
ok(strpos($html, 'data-fsn-file="Our-Terms-2026"') !== false, 'file name cleaned');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'export_name' => '###'), $site);
ok(strpos($html, 'data-fsn-file="glossary"') !== false, 'empty file name falls back');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'show_search' => 0, 'letters_pos' => 'left'), $site);
ok(strpos($html, 'fsn-export') !== false && strpos($html, 'fsn-input') === false, 'export button works with the search box off');

// 18. Visitor choices
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'fsn-view') === false && strpos($html, 'data-fsn-view') === false && strpos($html, 'data-fsn-mode') === false, 'choices off by default: no View button, no attributes');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'color_mode' => 'dark'), $site);
ok(strpos($html, 'data-fsn-mode="dark"') !== false && strpos($html, 'fsn-view') === false, 'colour mode dark set by the admin');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'color_mode' => 'purple'), $site);
ok(strpos($html, 'data-fsn-mode') === false, 'unknown colour mode falls back to auto');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => array('civic', 'friendly'), 'view_modes' => array('dark'), 'view_letters' => array('left')), $site);
ok(strpos($html, 'class="fsn-view" hidden') !== false && strpos($html, 'data-fsn-remember="1"') !== false, 'choices on: View button and remember flag');
ok(preg_match('/data-fsn-view="[^"]*look[^"]*corporate/', $html) === 1, 'defaults handed to the script');
preg_match('/<select[^>]*data-fsn-v="look".*?<\/select>/s', $html, $m);
ok(isset($m[0]) && substr_count($m[0], '<option') === 3 && strpos($m[0], 'value="corporate" selected') !== false && strpos($m[0], 'value="classic"') === false, 'look choices = ticked ones plus the admin default, default selected');
ok(substr_count($html, 'data-fsn-v="mode"') === 2 && strpos($html, 'value="auto" data-fsn-v="mode" checked') !== false, 'mode choices = dark plus the default (auto)');
ok(substr_count($html, 'data-fsn-v="pos"') === 2 && strpos($html, 'fsn-body') !== false, 'letter choices = left plus the default (top), side wrapper present');
ok(in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), 'looks stylesheet loads because a visitor may pick civic');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => array('classic'), 'view_modes' => array(), 'view_letters' => array()), $site);
ok(strpos($html, 'data-fsn-v="look"') !== false && strpos($html, 'data-fsn-v="mode"') === false && strpos($html, 'data-fsn-v="pos"') === false, 'a group with only the default left is not offered');
ok(!in_array('style:mod_fishionary.looks', $GLOBALS['fsn_assets'], true), 'no looks stylesheet when only corporate and classic can show');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_stripes' => 0, 'view_looks' => array(), 'view_modes' => array(), 'view_letters' => array()), $site);
ok(strpos($html, 'fsn-view') === false, 'nothing to choose: no View button');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => 'classic,simple', 'view_modes' => array(), 'view_letters' => array()), $site);
ok(substr_count($html, '<option') === 3, 'ticked list given as a comma string works');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'show_letters' => 0, 'view_stripes' => 0, 'view_letters' => array('left', 'right'), 'view_looks' => array(), 'view_modes' => array()), $site);
ok(strpos($html, 'data-fsn-v="pos"') === false && strpos($html, 'fsn-view') === false, 'letters off: no letter choice');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_remember' => 0, 'view_modes' => array('dark')), $site);
ok(strpos($html, 'data-fsn-remember="0"') !== false, 'remember switched off');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => array('<script>', 'civic'), 'look' => 'elegant'), $site);
ok(strpos($html, '<script>') === false && strpos($html, 'value="civic"') !== false && strpos($html, 'value="elegant" selected') !== false, 'junk in the ticked list ignored');

// 19. Easter egg
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'data-fsn-egg-fishionary="') !== false && strpos($html, 'data-fsn-egg-glub="') !== false, 'egg on by default');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'easter_egg' => 0), $site);
ok(strpos($html, 'data-fsn-egg') === false, 'egg switched off');

// 20. Striped rows and row highlight
$html = fsn_render(array('csv_files' => 'files/a.csv'), $site);
ok(strpos($html, 'fsn--hl') !== false && strpos($html, 'fsn--striped') === false, 'highlight on, stripes off by default');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'striped' => 1, 'row_highlight' => 0), $site);
ok(strpos($html, 'fsn--striped') !== false && strpos($html, 'fsn--hl') === false, 'stripes on, highlight off');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_looks' => array(), 'view_modes' => array(), 'view_letters' => array(), 'striped' => 1), $site);
ok(strpos($html, 'data-fsn-v="stripes" checked') !== false && strpos($html, '&quot;stripes&quot;:&quot;on&quot;') !== false, 'stripes choice is the only thing to pick: View button with a checked box');
ok(substr_count($html, 'data-fsn-v="look"') === 0 && substr_count($html, 'data-fsn-v="mode"') === 0, 'and no empty look or mode groups');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1, 'view_stripes' => 0, 'view_modes' => array('dark')), $site);
ok(strpos($html, 'data-fsn-v="stripes"') === false && strpos($html, '&quot;stripes&quot;:&quot;off&quot;') !== false, 'stripes choice off: no checkbox');
$html = fsn_render(array('csv_files' => 'files/a.csv', 'allow_view' => 1), $site);
ok(strpos($html, 'data-fsn-v="stripes"') !== false && strpos($html, 'data-fsn-v="stripes" checked') === false, 'checkbox starts unchecked when the admin default is off');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
