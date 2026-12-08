<?php

/**
 * Runs the real script.php from a built install zip against stubs.
 * Usage: php tests/test_install.php dist/mod_fishionary-0.1.0.zip
 */

namespace Joomla\CMS\Installer {
	class InstallerAdapter
	{
		public $path;

		public function getParent()
		{
			return $this;
		}

		public function getPath($k)
		{
			return $this->path;
		}
	}

	interface InstallerScriptInterface
	{
	}
}

namespace Joomla\CMS {
	class Factory
	{
		public static $messages = array();

		public static function getApplication()
		{
			return new class () {
				public function enqueueMessage($m, $t)
				{
					\Joomla\CMS\Factory::$messages[] = $m;
				}
			};
		}
	}
}

namespace Joomla\CMS\Language {
	class Text
	{
		public static function _($k)
		{
			return $k;
		}

		public static function sprintf($k, ...$a)
		{
			return $k . '|' . implode('|', $a);
		}
	}
}

namespace Joomla\DI {
	interface ServiceProviderInterface
	{
	}

	class Container
	{
		public $items = array();

		public function set($k, $v)
		{
			$this->items[$k] = $v;
		}
	}
}

namespace {
	define('_JEXEC', 1);
	define('JVERSION', '6.0.1');

	$zipFile = $argv[1] ?? '';
	$fail    = 0;
	$pass    = 0;
	$ok      = function ($c, $l) use (&$fail, &$pass) {
		if ($c) {
			$pass++;
		} else {
			$fail++;
			echo "FAIL: $l\n";
		}
	};

	$tmp = sys_get_temp_dir() . '/fsn_inst_' . getmypid();
	$zip = new ZipArchive();
	$zip->open($zipFile);
	$zip->extractTo($tmp);
	$zip->close();

	$run = function () use ($tmp) {
		\Joomla\CMS\Factory::$messages = array();
		$provider  = include $tmp . '/script.php';
		$container = new \Joomla\DI\Container();
		$provider->register($container);
		$script  = $container->items[\Joomla\CMS\Installer\InstallerScriptInterface::class];
		$adapter = new \Joomla\CMS\Installer\InstallerAdapter();
		$adapter->path = $tmp;

		return array($script->preflight('install', $adapter), \Joomla\CMS\Factory::$messages);
	};

	$expected = substr_count(file_get_contents($tmp . '/script.php'), "' => '");
	$ok($expected >= 10, "hash list stamped ($expected files)");

	list($r, $m) = $run();
	$ok($r === true && !$m, 'good copy passes');

	// CRLF line endings (a transfer that rewrites text files) still pass
	$f = $tmp . '/tmpl/default.php';
	$orig = file_get_contents($f);
	file_put_contents($f, str_replace("\n", "\r\n", $orig));
	list($r, $m) = $run();
	$ok($r === true, 'CRLF copy passes');
	file_put_contents($f, $orig);

	// Edited file
	file_put_contents($f, $orig . "\n// changed\n");
	list($r, $m) = $run();
	$ok($r === false && strpos(implode(' ', $m), 'tmpl/default.php') !== false, 'edited file refused and named');
	file_put_contents($f, $orig);

	// Missing file
	unlink($tmp . '/media/js/fishionary.min.js');
	list($r, $m) = $run();
	$ok($r === false && strpos(implode(' ', $m), 'media/js/fishionary.min.js') !== false, 'missing file refused and named');

	echo "\n$pass passed, $fail failed\n";
	exit($fail ? 1 : 0);
}
