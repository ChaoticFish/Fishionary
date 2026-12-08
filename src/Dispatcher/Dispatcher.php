<?php

/**
 * @package    mod_fishionary
 * @version    0.4.0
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
