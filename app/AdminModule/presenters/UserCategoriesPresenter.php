<?php

namespace App\AdminModule\Presenters;

use DbTable;
use Nette\Database\DriverException;

/**
 * Prezenter pre spravu kategorii uzivatelov.
 * 
 * Posledna zmena(last change): 03.06.2022
 * @actions default
 *
 *	Modul: ADMIN
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2022 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.5
 */
class UserCategoriesPresenter extends BasePresenter
{
  // --- Models ---
  /** @var DbTable\User_categories @inject */
  public $user_categories;


  public function renderDefault(): void
  {
    $this->template->user_categories = $this->user_categories->findAll();
  }

  // OPRAVA 2026-11-23: odstránený zakomentovaný blok so starým DataGridom ($grid, $sthis)

  /** 
   * Funkcia pre spracovanie signálu vymazavania kategórie
   * @param int $id Id kategorie */
  // OPRAVA 2026-11-23: CSRF – signál je povolený len cez POST z rovnakého pôvodu (predtým stačil GET odkaz)
  #[\Nette\Application\Attributes\Requires(methods: 'POST', sameOrigin: true)]
  function handleConfirmedDeleteCategory(int $id)
  {
    try {
      $this->user_categories->zmaz($id);
      $this->flashMessage('Kategória bola zmazaná!', 'success');
    } catch (DriverException $e) {
      $this->flashMessage('Došlo k chybe pri vymazávaní. Skúste neskôr znovu...' . $e->getMessage(), 'danger');
    }
    if ($this->isAjax()) {
      $this->redrawControl();
    } else {
      $this->redirect('UserCategories:');
    }
  }
}
