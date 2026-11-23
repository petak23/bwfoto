<?php

declare(strict_types=1);

namespace App;

use Nette\Bootstrap\Configurator; // OPRAVA 2026-11-23: Nette\Configurator je deprecated


class Bootstrap
{
	public static function boot(): Configurator
	{
		$configurator = new Configurator;

		//$configurator->setDebugMode('23.75.345.200'); // enable for your remote IP
    //$configurator->setDebugMode(TRUE);
    //$configurator->setDebugMode(FALSE);
		$configurator->enableTracy(__DIR__ . '/../log');

		$configurator->setTimeZone('Europe/Prague');
		$configurator->setTempDirectory(__DIR__ . '/../temp');

		$configurator->createRobotLoader()
			->addDirectory(__DIR__)
			->register();

		$configurator->addConfig(__DIR__ . '/config/config.neon');
		if(file_exists(__DIR__ . '/config/config.local.neon')){
      $configurator->addConfig(__DIR__ . '/config/config.local.neon');
    }

		return $configurator;
	}
}
