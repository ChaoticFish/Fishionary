<?php

/**
 * @package    mod_fishionary
 * @version    0.6.0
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
	 * Safety net: if anything in the module throws while it renders (data, template, assets),
	 * nothing half-drawn reaches the page. Visitors see nothing; people who can manage
	 * modules see the message, and every error is logged under "mod_fishionary".
	 */
	public function dispatch()
	{
		$level = ob_get_level();

		ob_start();

		try {
			parent::dispatch();
			echo ob_get_clean();
		} catch (\Throwable $e) {
			while (ob_get_level() > $level) {
				ob_end_clean();
			}

			Log::add('mod_fishionary: ' . $e->getMessage(), Log::ERROR, 'mod_fishionary');

			$identity = $this->getApplication()->getIdentity();

			if ($identity && $identity->authorise('core.manage', 'com_modules')) {
				echo '<div class="alert alert-warning" role="alert">mod_fishionary: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>';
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
