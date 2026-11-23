<?php

namespace App\ApiModule\Presenters;

use DbTable;

/**
 * Prezenter pre pristup k api slider-a.
 * Posledna zmena(last change): 07.03.2025
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2025 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.3
 */
class SliderPresenter extends BasePresenter
{

  // -- DB
  /** @var DbTable\Slider @inject */
  public $slider;

  public $wwwDir;

  public function __construct(array $parameters, String $wwwDir)
  {
    // Nastavenie z config-u
    $this->nastavenie = $parameters;
    $this->wwwDir = $wwwDir;
  }

  /**
   * Vráti všetky položky slidera 
   * @param int $id Spôsob usporiadania položiek 0 = ASC; 1 = DESC*/
  public function actionGetAll(int $id = 0): void
  {
    $this->sendJson($this->slider->getSliderArray("poradie " . ($id == 0 ? "ASC" : "DESC")));
  }


  /** Vymazanie dokumentu z DB 
   * @param int $id Iddokumentu */
  public function actionDelete(int $id)
  {
    if ($this->getUser()->isLoggedIn() && $this->getUser()->isAllowed($this->getName(), $this->action)) { //Preventývna kontrola
      $out = $this->slider->remove($id) ? ['status' => 200, 'data' => 'OK'] : ['status' => 500, 'data' => null]; // 500 Internal Server Error
    } else {
      $out = ['status' => 401, 'data' => null]; //401 Unauthorized (RFC 7235) Používaný tam, kde je vyžadovaná autorizácia, ale zatiaľ nebola vykonaná. 
    }

    if ($this->isAjax()) {
      $this->sendJson($out);
    } else {
      $this->redirect(':Admin:Slider:');
    }
  }

  /** 
   * Oprava produktu v DB 
   * @param int $id Id_hlavne_menu, ku ktorému ukladám produkt 
   * */
  public function actionUpdate(int $id)
  {
    /* from POST: */
    //$values = $this->getHttpRequest()->getPost();
    // OPRAVA 2026-11-23: bezpečné načítanie JSON, len povolené stĺpce (predtým mass-assignment), kontrola existencie
    $values = array_intersect_key($this->getJsonInput(), array_flip(['nadpis', 'popis', 'zobrazenie', 'id_hlavne_menu'])); // @help 1.)
    if (!count($values) || $this->slider->find($id) === null) {
      $this->sendJson(['status' => 404, 'data' => null]);
    }

    $this->slider->repair($id, $values);
    if ($this->isAjax()) {
      $this->sendJson(['status' => 200, 'data' => 'OK']);
    } else {
      $this->redirect(':Admin:Slider:');
    }
  }

  /**
   * Uloženie zmeny v poradí submenu */
  public function actionSaveOrder(?int $id = null): void
  {
    $_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
    $this->sendJson([
      'result' => is_array($_post['items'] ?? null) && $this->slider->saveOrder($_post['items']) ? 'OK' : 'ERR'
    ]);
  }
}
