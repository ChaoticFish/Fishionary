<?php

/**
 * @package    mod_fishionary
 * @version    0.3.0
 * @copyright  (C) 2026 Chaotic Fish Design
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\HelperFactory;
use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->registerServiceProvider(new ModuleDispatcherFactory('\\ChaoticFishDesign\\Module\\Fishionary'));
		$container->registerServiceProvider(new HelperFactory('\\ChaoticFishDesign\\Module\\Fishionary\\Site\\Helper'));
		$container->registerServiceProvider(new Module());
	}
};
