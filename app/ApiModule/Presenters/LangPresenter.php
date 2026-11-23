<?php

namespace App\ApiModule\Presenters;

use DbTable;
use Language_support;
//use Nette\Utils\Html;

use function count;

/**
 * Prezenter pre pristup k api jazykov.
 * Posledna zmena(last change): 06.09.2026
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2026 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.2
 */
class LangPresenter extends BasePresenter
{

	// -- DB
	/** @var DbTable\Lang @inject */
	public $lang;

	/** @var Language_support\LanguageMain @inject */
	public $texts;

	public function __construct(array $parameters)
	{
		// Nastavenie z config-u
		$this->nastavenie = $parameters;
	}

	protected function startup(): void
	{
		parent::startup();

		// Nastav jazyk
		$lang_temp = $this->lang->findOneBy(['skratka' => $this->params['language']]);
		if (isset($lang_temp->skratka) && $lang_temp->skratka == $this->params['language']) {
			$this->language = $this->params['language'];
			$this->language_id = $lang_temp->id;
		}
		//Nastavenie textov podla jazyka 
		$this->texts->setLanguage($this->language);
	}

	/**
	 * Vráti preložené texty */
	public function actionGetTexts(): void
	{
		/* from POST: */
		$values = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON (predtým Undefined array key)

		$out = [];
		if (is_array($values['texts'] ?? null)) {
			foreach ($values['texts'] as $v) {
				$out[$v] = $this->texts->translate($v);
			}
		}
		//if ($this->isAjax()) {
		$this->sendJson($out);
		/*} else {
			$this->redirect('');
		}*/
	}

	// OPRAVA 2026-11-23: odstránené akcie actionUpdate() a actionSaveOrder() – boli skopírované zo SliderPresenter
	// a používali neexistujúcu vlastnosť $this->slider (fatal error). Rovnaké akcie sú v Api SliderPresenter.

	public function actionGetAkcLangs(): void
	{
		$lang_temp = $this->lang->findBy(['prijaty' => 1]);
		$langs = null;
		if (count($lang_temp) > 0) {
			foreach ($lang_temp as $lm) {
				$langs[] = [
					'link'  => $this->link(':Front:Homepage:setLang', $lm->skratka),
					'title' => "{$lm->nazov}, {$lm->nazov_en}",
					'class' => ($lm->skratka == $this->texts->jazyk) ? "lang actual" : "lang",
					'name'  => $lm->nazov,
					'image' => [
						'src' => $this->template->baseUrl . '/www/ikonky/flags/' . $lm->skratka . '.png',
						'alt' => "Flag of {$lm->skratka}"
					],
				];
			}
		}
		$this->sendJson([
			'count' => count($lang_temp),
			'langs' => $langs,
		]);
	}
}
