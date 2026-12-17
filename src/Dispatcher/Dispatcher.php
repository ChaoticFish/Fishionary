<?php

/**
 * @package    mod_fishionary
 * @version    0.5.2
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ChaoticFishDesign\Module\Fishionary\Site\Dispatcher;

\defined('_JEXEC') or die;

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Helper\HelperFactoryAwareInterface;
use Joomla\CMS\Helper\HelperFactoryAwareTrait;
use Joomla\CMS\Log\Log;

class Dispatcher extends AbstractModuleDispatcher implements HelperFactoryAwareInterface
{
	use HelperFactoryAwareTrait;

	/**
	 * Draw the module, and if anything in it throws, keep the page alive: log the
	 * problem, show nothing to visitors, and show the message to people who can
	 * manage modules so a broken glossary can be diagnosed on the live site.
	 */
	public function dispatch()
	{
		$level = ob_get_level();

		ob_start();

		try {
			parent::dispatch();
			ob_end_flush();
		} catch (\Throwable $e) {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}

			Log::add('mod_fishionary: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), Log::ERROR, 'mod_fishionary');

			$identity = $this->getApplication()->getIdentity();

			if ($identity && $identity->authorise('core.manage', 'com_modules')) {
				$trace = array();

				foreach (array_slice($e->getTrace(), 0, 6) as $t) {
					$trace[] = (isset($t['file']) ? basename($t['file']) . ':' . ($t['line'] ?? '?') : '[internal]') . ' ' . ($t['class'] ?? '') . ($t['type'] ?? '') . ($t['function'] ?? '');
				}

				echo '<div class="alert alert-danger" role="alert"><strong>Fishionary could not be drawn.</strong> '
					. htmlspecialchars(get_class($e) . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8')
					. '<br>' . htmlspecialchars($e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8')
					. '<pre class="mb-0 mt-2">' . htmlspecialchars(implode("\n", $trace), ENT_QUOTES, 'UTF-8') . '</pre>'
					. '<small>Only people who can manage modules see this.</small></div>';
			}
		}
	}

	protected function getLayoutData(): array
	{
		$data = parent::getLayoutData();

		// Only people who can manage modules see "couldn't read this file" notes.
		$identity = $this->getApplication()->getIdentity();
		$data['showWarnings'] = $identity && $identity->authorise('core.manage', 'com_modules');

		try {
			$helper           = $this->getHelperFactory()->getHelper('FishionaryHelper');
			$data['glossary'] = $helper->getGlossary($data['params'], (int) $data['module']->id, JPATH_ROOT);
		} catch (\Throwable $e) {
			Log::add('mod_fishionary: ' . $e->getMessage(), Log::ERROR, 'mod_fishionary');
			$data['glossary'] = array(
				'entries'  => array(),
				'warnings' => array($e->getMessage()),
			);
		}

		return $data;
	}
}
