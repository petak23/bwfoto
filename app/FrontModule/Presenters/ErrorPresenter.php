<?php

namespace App\FrontModule\Presenters;

use Tracy\Debugger,
	\Nette\Application as NA;

/**
 * Prezenter pre smerovanie na chybove stranky.
 * Posledna zmena(last change): 23.11.2026
 *
 *	Modul: FRONT
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2026 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.7
 *
 */
class ErrorPresenter extends BasePresenter
{
	/** @var bool OPRAVA 2026-11-23: true, ak zlyhalo spoločné nastavenie (napr. nedostupná DB) */
	private $base_failed = false;

	/**
	 * OPRAVA 2026-11-23: Ak zlyhá startup BasePresentera (DB, ACL, ...), chybová stránka sa aj tak zobrazí
	 * (jednoduchá šablóna 500.latte bez layoutu). Predtým chybová stránka sama spadla. */
	protected function startup()
	{
		try {
			parent::startup();
		} catch (NA\AbortException $e) {
			throw $e;
		} catch (\Throwable $e) {
			$this->base_failed = true;
			Debugger::log($e, Debugger::ERROR);
		}
	}

	/** OPRAVA 2026-11-23: beforeRender BasePresentera tiež používa DB – pri zlyhaní sa preskočí */
	public function beforeRender()
	{
		if ($this->base_failed) {
			return;
		}
		try {
			parent::beforeRender();
		} catch (NA\AbortException $e) {
			throw $e;
		} catch (\Throwable $e) {
			$this->base_failed = true;
			Debugger::log($e, Debugger::ERROR);
			$this->setView('500');
		}
	}

	/**
	 * OPRAVA 2026-11-23: parameter má typ \Throwable (predtým bez typu) */
	public function renderDefault(\Throwable $exception): void
	{
		if ($this->isAjax()) { // AJAX request? Just note this error in payload.
			$this->payload->error = TRUE;
			$this->terminate();
		} elseif ($exception instanceof NA\BadRequestException && !$this->base_failed) {
			$code = $exception->getCode();
			$code_a = in_array($code, array(403, 404, 405, 410, 500)) ? $code : '4xx';
			$this->template->err_code = "err_" . $code_a;
			$this->setView($code == 500 ? "500" : "400");
			// log to access.log
			Debugger::log("HTTP code $code: {$exception->getMessage()} in {$exception->getFile()}:{$exception->getLine()}", 'access');
		} else {
			$this->setView('500'); // load template 500.latte
			Debugger::log($exception, Debugger::ERROR); // and log exception
		}
	}
}
