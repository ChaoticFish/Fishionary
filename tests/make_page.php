<?php
/** Usage: php make_page.php OUT.html SITEROOT "csv lines" '{"param":value}' [min] [dark] */
require __DIR__ . '/harness.php';
[$self, $out, $root, $files, $json, $min, $dark] = array_pad($argv, 7, '');
$params = array_merge(array('csv_files' => $files), json_decode($json ?: '{}', true));
$also = $params['__also'] ?? null;
unset($params['__also']);
$body = fsn_render($params, $root, 1, true);

if (is_array($also)) {
	$body .= fsn_render(array_merge(array('csv_files' => $files), $also), $root, 2, true);
}

$dir = dirname(__DIR__) . '/media';
$css = file_get_contents($dir . ($min ? '/css/fishionary.min.css' : '/css/fishionary.css'));
$css .= file_get_contents($dir . ($min ? '/css/fishionary-looks.min.css' : '/css/fishionary-looks.css'));
$js  = file_get_contents($dir . ($min ? '/js/fishionary.min.js' : '/js/fishionary.js'));
$vars  = $dark
	? '--bs-body-bg:#212529;--bs-body-color:#dee2e6;--bs-secondary-bg:#343a40;--bs-tertiary-bg:#2b3035;--bs-secondary-color:rgba(222,226,230,.75);--bs-link-color:#6ea8fe'
	: '--bs-body-bg:#fff;--bs-body-color:#212529;--bs-secondary-bg:#e9ecef;--bs-tertiary-bg:#f8f9fa;--bs-secondary-color:rgba(33,37,41,.75);--bs-link-color:#0d6efd';
$shell = '<!doctype html><html lang="en"' . ($dark ? ' data-bs-theme="dark"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fishionary test</title><style>:root{' . $vars . '}body{background:var(--bs-body-bg);color:var(--bs-body-color);font-family:system-ui,sans-serif;margin:0 auto;max-width:64rem;padding:1rem 1rem 60vh}a{color:var(--bs-link-color)}</style><style>' . $css . '</style></head><body><h1>Glossary</h1><p>Intro paragraph above the module so the bar can stick.</p>' . $body . '<script>' . $js . '</script></body></html>';
file_put_contents($out, $shell);
echo strlen($shell), " bytes\n";
