<?php
/**
 * Writes a stand-alone demo page (real template, real helper, sample files).
 * Usage: php demo/make_demo.php OUT.html
 *
 * The first glossary has controls for the look, where the letters go and light or dark.
 * It is rendered three times (letters on top, left, right) and the controls show one.
 * The second is a separate Classic-look module with only Term and Definition.
 */
require dirname(__DIR__) . '/tests/harness.php';

$out     = $argv[1] ?? (__DIR__ . '/fishionary-demo.html');
$samples = dirname(__DIR__) . '/samples';
$base    = array('csv_files' => "glossary-1.csv\nglossary-2.csv\nglossary-3.json", 'char_limit' => 200);
$top     = fsn_render($base + array('letters_pos' => 'top'), $samples, 1);
$left    = fsn_render($base + array('letters_pos' => 'left'), $samples, 2);
$right   = fsn_render($base + array('letters_pos' => 'right'), $samples, 3);
$second  = fsn_render(array('csv_files' => 'terms.csv', 'look' => 'classic', 'sticky' => 0, 'show_letters' => 0, 'show_export' => 0), $samples, 4);
$choose  = fsn_render(array('csv_files' => 'glossary-1.csv', 'allow_view' => 1, 'sticky' => 0, 'view_looks' => array('corporate', 'classic', 'simple', 'elegant', 'cleanchaos', 'appropriatechaos', 'civic', 'friendly'), 'view_modes' => array('auto', 'light', 'dark'), 'view_letters' => array('top', 'left', 'right')), $samples, 5);
$css     = file_get_contents(dirname(__DIR__) . '/media/css/fishionary.min.css') . file_get_contents(dirname(__DIR__) . '/media/css/fishionary-looks.min.css');
$js      = file_get_contents(dirname(__DIR__) . '/media/js/fishionary.min.js');

$page = <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Fishionary demo</title>
<style>
:root{--bs-body-bg:#fff;--bs-body-color:#212529;--bs-secondary-bg:#e9ecef;--bs-tertiary-bg:#f8f9fa;--bs-secondary-color:rgba(33,37,41,.75);--bs-border-color:#dee2e6;--bs-emphasis-color:#000;--bs-link-color:#0b5ed7}
[data-bs-theme="dark"]{--bs-body-bg:#212529;--bs-body-color:#dee2e6;--bs-secondary-bg:#343a40;--bs-tertiary-bg:#2b3035;--bs-secondary-color:rgba(222,226,230,.75);--bs-border-color:#495057;--bs-emphasis-color:#fff;--bs-link-color:#6ea8fe;color-scheme:dark}
body{background:var(--bs-body-bg);color:var(--bs-body-color);font-family:system-ui,sans-serif;line-height:1.5;margin:0 auto;max-width:64rem;padding:1rem 1rem 50vh}
a{color:var(--bs-link-color)}
h1,h2{line-height:1.2}
.note{background:var(--bs-tertiary-bg);border-radius:.5rem;padding:.5rem 1rem}
.ctl{background:var(--bs-tertiary-bg);border:1px solid var(--bs-border-color);border-radius:.5rem;display:flex;flex-wrap:wrap;gap:.75rem 1.5rem;margin:1rem 0;padding:.75rem 1rem}
.ctl fieldset{border:0;margin:0;padding:0}
.ctl legend{font-weight:700;padding:0}
.ctl label{margin-right:.75rem;white-space:nowrap}
.ctl select{font:inherit;padding:.25rem}
.fsn[hidden]{display:none}
</style>
<style>$css</style>
</head>
<body>
<h1>Fishionary</h1>
<p class="note">A demo with made-up sample entries. The glossary merges two CSV files and one JSON file. Try typing <strong>ato</strong>, <strong>ecran</strong> or <strong>around</strong>, jump with the letters, open the BCP entry with <strong>More</strong>, click a related term, and try <strong>Export</strong>.</p>
<form class="ctl" aria-label="Demo controls" onsubmit="return false">
<fieldset><legend>Look</legend><select id="look" aria-label="Look"><option value="corporate">Corporate (default)</option><option value="classic">Classic</option><option value="simple">Simple</option><option value="elegant">Elegant</option><option value="cleanchaos">Clean Chaos</option><option value="appropriatechaos">Appropriate Chaos</option><option value="civic">Civic</option><option value="friendly">Friendly</option></select></fieldset>
<fieldset><legend>Letters</legend><label><input type="radio" name="pos" value="1" checked> Top</label><label><input type="radio" name="pos" value="2"> Left</label><label><input type="radio" name="pos" value="3"> Right</label></fieldset>
<fieldset><legend>Site theme</legend><label><input type="radio" name="mode" value="light" checked> Light</label><label><input type="radio" name="mode" value="dark"> Dark</label></fieldset>
</form>
<div id="demo">
$top
$left
$right
</div>
<h2>A second module: Classic look, two columns</h2>
<p class="note">Same module set to the Classic (teal) look, with a CSV that has just Term and Definition, no letter bar, no Export and not sticky. Separate modules on one page work independently.</p>
$second
<h2>A third module: visitors choose</h2>
<p class="note">Here the admin has switched on <strong>Let visitors choose</strong> with every look, colour mode and letter position ticked. Use the <strong>View</strong> button: your choices are remembered in this browser and apply to every Fishionary on the site. (This demo's own controls above do not change this one.)</p>
$choose
<script>$js</script>
<script>
(function(){
	var looks=['corporate','classic','simple','elegant','cleanchaos','appropriatechaos','civic','friendly','chaotic'];
	var boxes=document.querySelectorAll('#demo .fsn');
	function show(){
		var pos=document.querySelector('input[name=pos]:checked').value;
		var look=document.getElementById('look').value;
		boxes.forEach(function(b){
			looks.forEach(function(l){b.classList.remove('fsn--'+l);});
			b.classList.add('fsn--'+look);
			if(look==='cleanchaos'){b.classList.add('fsn--chaotic');}
			b.hidden=b.id!=='fsn'+pos;
		});
	}
	document.querySelector('.ctl').addEventListener('change',function(e){
		if(e.target.name==='mode'){document.documentElement.setAttribute('data-bs-theme',e.target.value);}
		show();
	});
	show();
})();
</script>
</body>
</html>
HTML;

file_put_contents($out, $page);
echo "demo written: $out\n";
