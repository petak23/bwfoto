<?php

namespace App\AdminModule\Components\User;

use DbTable;
use Nette\Application\UI\Control;

/**
 * Komponenta pre vytvorenie kontaktneho formulara
 * 
 * Posledna zmena(last change): 04.01.2023
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2023 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.sk
 * @version 1.0.4
 */
class KontaktControl extends Control
{
  /** @var DbTable\Clanok_komponenty */
  private $clanok_komponenty;

  /** Konstruktor komponenty
   * @param DbTable\Clanok_komponenty $clanok_komponenty */
  public function __construct(DbTable\Clanok_komponenty $clanok_komponenty)
  {
    // OPRAVA 2026-11-23: odstránené parent::__construct() – Nette\Application\UI\Control nemá konštruktor (Error: Cannot call constructor)
    $this->clanok_komponenty = $clanok_komponenty;
  }

  /** @see Nette\Application\Control#render() */
  public function render()
  {
    $this->template->setFile(__DIR__ . '/Kontakt.latte');
    $this->template->render();
  }

  /** Signal pre odstranenie komponenty */
  public function handleDelete()
  {
    // OPRAVA 2026-11-23: maže sa komponent 'kontakt' aktuálneho článku (predtým prvý v celej DB), null-safe
    $id_hm = (int)$this->presenter->getParameter('id');
    $this->clanok_komponenty->findOneBy(["spec_nazov" => "kontakt", "id_hlavne_menu" => $id_hm])?->delete();
    $pthis = $this->presenter;
    $pthis->flashMessage("Kontaktný formulár bol odstránený!", 'success');
    if (!$pthis->isAjax()) {
      $this->presenter->redirect('this');
    } else {
      $this->redrawControl(); // OPRAVA 2026-11-23: invalidateControl() v Nette 3 neexistuje
    }
  }
}

interface IKontaktControl
{
  function create(): KontaktControl;
}
