<?php

declare(strict_types=1);

namespace App\ApiModule\Presenters;

use Nette\Utils;
use PeterVojtech\Email;

/**
 * Prezenter pre pristup k api verzií.
 * Posledna zmena(last change): 05.03.2025
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2025 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.7
 */
class VerziePresenter extends BasePresenter
{

	public function actionDefault(): void
  {
    $this->sendJson($this->verzie->vsetky(true));
  }

	/**
	 * Vráti konkrétnu verziu
	 * @param int $id Id verzie */
	public function actionGetVersion(int $id): void
	{
		// OPRAVA 2026-11-23: toArray() na null pri neexistujúcej verzii
		$v = $this->verzie->find($id);
		$this->sendJson($v !== null ? $v->toArray() : ['status' => 404]);
	}

	/** Uloženie verzie do DB 
	 * @param int $id Id_hlavne_menu, ku ktorému ukladám dokument */
	public function actionSave(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$sk = $this->verzie->ulozVerziu(Utils\ArrayHash::from([
			'id'				=> $id,
			'cislo'     => (string)($_post['number'] ?? ''),
			'text'      => (string)($_post['text'] ?? ''),
			'modified'  => date("Y-m-d H:i:s"),
		]), true);
		$upload = $sk !== null ? ['status' => 200, 'data' => $this->verzie->vsetky(true)] : ['status'  => 500, 'data' => null];

		$this->sendJson($upload);
	}

	public function actionDelete(int $id): void 
	{
		$out = $this->isAllowedSafe('Api:Verzie','del') ? 
						($this->verzie->zmaz($id) ? ['status' => 200] : ['status' => 500]) : ['status'=> 404];
		$this->sendJson($out);
	}

	/** Signal pre odoslanie informacneho emailu */
  // OPRAVA 2026-11-23: typ parametra, kontrola existencie verzie, $this->emailControl -> $this->myMailer
  // a cesta k šablóne (v ApiModule/templates/Verzie neexistovala, je v AdminModule/templates/Verzie)
  public function actionSendInfoEmail(int $id): void
  {
    $values = $this->verzie->find($id);
    if ($values === null) {
      $this->sendJson(['status' => 404, 'message' => 'Verzia sa nenašla.']);
    }
    $params = [
      "site_name" => $this->nazov_stranky,
      "cislo"     => $values->cislo,
      "text"      => $values->text,
      "odkaz"     => $this->link("//:Admin:Verzie:default"),
    ];
    try {
      $send = $this->myMailer->nastav(__DIR__ . '/../../AdminModule/templates/Verzie/verzie-html.latte', 1, 4)
        ->send($params, 'Nová verzia stránky');
			$out = [ 'status' => 200, 'message'=> 'E-mail bol odoslany v poriadku na emaily: ' . $send];
    } catch (Email\SendException $e) {
			$out = ['status'=> 500, 'message'=> $e->getMessage()];
    }
    $this->sendJson($out);
  }
}