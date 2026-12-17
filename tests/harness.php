<?php

/**
 * Test harness: stubs for the few Joomla classes the module uses, so the real
 * helper and the real template can run outside Joomla.
 */

namespace Joomla\Registry {
	class Registry
	{
		private $d;

		public function __construct(array $d = array())
		{
			$this->d = $d;
		}

		public function get($k, $default = null)
		{
			return $this->d[$k] ?? $default;
		}
	}
}

namespace Joomla\CMS\Language {
	class Text
	{
		public static $strings = array();

		public static function _($k)
		{
			return self::$strings[$k] ?? $k;
		}

		public static function sprintf($k, ...$a)
		{
			return vsprintf(self::$strings[$k] ?? $k, $a);
		}
	}
}

namespace {
	define('_JEXEC', 1);

	require_once dirname(__DIR__) . '/src/Source/SourceInterface.php';
	require_once dirname(__DIR__) . '/src/Source/FileSource.php';
	require_once dirname(__DIR__) . '/src/Helper/FishionaryHelper.php';

	foreach (parse_ini_file(dirname(__DIR__) . '/language/en-GB/mod_fishionary.ini', false, INI_SCANNER_RAW) as $k => $v) {
		\Joomla\CMS\Language\Text::$strings[$k] = trim($v, '"');
	}

	class FsnAssets
	{
		public $used = array();

		public $uris = array();

		public function registerAndUseStyle($n, $uri = '', $o = array(), $a = array(), $d = array())
		{
			$this->used[] = 'style:' . $n;
			$this->uris['style:' . $n] = $uri;

			return $this;
		}

		public function registerAndUseScript($n, $uri = '', $o = array(), $a = array(), $d = array())
		{
			$this->used[] = 'script:' . $n;
			$this->uris['script:' . $n] = $uri . (!empty($a['defer']) ? ' defer' : '');

			return $this;
		}

		public function useStyle($n)
		{
			$this->used[] = 'style:' . $n;

			return $this;
		}

		public function useScript($n)
		{
			$this->used[] = 'script:' . $n;

			return $this;
		}
	}

	class FsnDoc
	{
		public $wa;

		public function __construct()
		{
			$this->wa = new FsnAssets();
		}

		public function getWebAssetManager()
		{
			return $this->wa;
		}
	}

	class FsnUser
	{
		public function getAuthorisedViewLevels()
		{
			return FsnApp::$levels;
		}
	}

	class FsnApp
	{
		/** View levels the pretend visitor holds (1 = Public). */
		public static $levels = array(1);

		public $doc;

		public function __construct()
		{
			$this->doc = new FsnDoc();
		}

		public function getDocument()
		{
			return $this->doc;
		}

		public function getIdentity()
		{
			return new FsnUser();
		}
	}

	function fsn_glossary(array $params, string $root, int $mid = 1): array
	{
		$helper = new \ChaoticFishDesign\Module\Fishionary\Site\Helper\FishionaryHelper();

		return $helper->getGlossary(new \Joomla\Registry\Registry($params), $mid, $root);
	}

	function fsn_render(array $params, string $root, int $mid = 1, bool $showWarnings = true): string
	{
		$glossary = fsn_glossary($params, $root, $mid);
		$params   = new \Joomla\Registry\Registry($params);
		$module   = (object) array('id' => $mid, 'title' => 'Glossary');
		$app      = new FsnApp();

		ob_start();
		include dirname(__DIR__) . '/tmpl/default.php';

		$GLOBALS['fsn_assets'] = $app->doc->wa->used;
		$GLOBALS['fsn_asset_uris'] = $app->doc->wa->uris;

		return (string) ob_get_clean();
	}
}
