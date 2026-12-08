<?php

/**
 * Install script for Fishionary (mod_fishionary).
 *
 * Refuses PHP below 8.2 and Joomla below 5, and refuses an incomplete or
 * altered copy of the package. The build fills in the list of file hashes in
 * the install zip; in the source it is empty, which skips the check.
 *
 * @package    mod_fishionary
 * @version    0.1.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
	public function register(Container $container)
	{
		$container->set(
			InstallerScriptInterface::class,
			new class () implements InstallerScriptInterface {
				private $expected = array(/*EXPECTED*/);

				public function install(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function update(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function uninstall(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function preflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'uninstall') {
						return true;
					}

					if (version_compare(PHP_VERSION, '8.2.0', '<')) {
						$this->say(Text::sprintf('MOD_FISHIONARY_PHP_TOO_OLD', PHP_VERSION));

						return false;
					}

					$problems = $this->check($adapter->getParent()->getPath('source'));

					if ($problems) {
						$shown = array_slice($problems, 0, 12);
						$more  = count($problems) > 12 ? ' +' . (count($problems) - 12) : '';
						$this->say(Text::sprintf('MOD_FISHIONARY_INSTALL_INCOMPLETE', implode(', ', $shown) . $more));

						return false;
					}

					if (version_compare(JVERSION, '5.0.0', '<')) {
						$this->say(Text::_('MOD_FISHIONARY_JOOMLA_TOO_OLD'));

						return false;
					}

					return true;
				}

				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					return true;
				}

				private function say($message)
				{
					Factory::getApplication()->enqueueMessage($message, 'error');
				}

				/**
				 * Names of files that are missing or whose contents differ (line endings ignored).
				 */
				private function check($source)
				{
					$bad = array();

					foreach ($this->expected as $file => $hash) {
						$path = rtrim($source, '/\\') . '/' . $file;

						if (!is_file($path)) {
							$bad[] = $file;
							continue;
						}

						if (hash('sha256', str_replace("\r\n", "\n", file_get_contents($path))) !== $hash) {
							$bad[] = $file;
						}
					}

					return $bad;
				}
			}
		);
	}
};
