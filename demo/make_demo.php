<?php
/**
 * Writes a stand-alone demo page (real template, real helper, sample CSV files).
 * Usage: php demo/make_demo.php OUT.html
 */
require dirname(__DIR__) . '/tests/harness.php';

$out    = $argv[1] ?? (__DIR__ . '/fishionary-demo.html');
$samples = dirname(__DIR__) . '/samples';
$first  = fsn_render(array('csv_files' => "glossary-1.csv\nglossary-2.csv", 'char_limit' => 200), $samples, 1);
$second = fsn_render(array('csv_files' => 'terms.csv', 'look' => 'classic', 'sticky' => 0, 'show_letters' => 0), $samples, 2);
$css    = file_get_contents(dirname(__DIR__) . '/media/css/fishionary.min.css');
$js     = file_get_contents(dirname(__DIR__) . '/media/js/fishionary.min.js');

$page = <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fishionary demo</title>
<style>body{font-family:system-ui,sans-serif;line-height:1.5;margin:0 auto;max-width:64rem;padding:1rem 1rem 50vh;--bs-body-bg:#fff}h1,h2{line-height:1.2}.note{background:#f4f4f4;border-radius:.5rem;padding:.5rem 1rem}</style>
<style>$css</style>
</head>
<body>
<h1>Fishionary</h1>
<p class="note">A demo with made-up sample entries. The first glossary merges two CSV files that share the same headers (Acronym, Meaning, Definition, Related terms). Try typing <strong>ato</strong>, <strong>ecran</strong> or <strong>around</strong>, jump with the letters, open the BCP entry with <strong>More</strong>, and click a related term.</p>
$first
<h2>A second module: Classic look, two columns</h2>
<p class="note">Same module set to the Classic (teal) look, with a CSV that has just Term and Definition, no letter bar and not sticky. Separate modules on one page work independently. The first one is the default Corporate look.</p>
$second
<script>$js</script>
</body>
</html>
HTML;

file_put_contents($out, $page);
echo "demo written: $out\n";
