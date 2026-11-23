<?php

namespace App\AdminModule\Presenters;

use App\AdminModule\Forms\User;
use DbTable;
use Nette\Application\UI\Form;
use Nette\Database\DriverException;

/**
 * Prezenter pre spravu uzivatela.
 * 
 * Posledna zmena(last change): 02.01.2026
 *
 *	Modul: ADMIN
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2026 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.2.2
 */
class UserPresenter extends BasePresenter
{

	// -- DB
	/** @var DbTable\User_main @inject */
	public $user_main;
	/** @var DbTable\User_categories @inject */
	public $user_categories;
	/** @var DbTable\User_in_categories @inject */
	public $user_in_categories;
	/** @var DbTable\User_profiles @inject */
	public $user_profiles;

	// -- Forms
	/** @var User\AddUserFormFactory @inject*/
	public $addUserForm;
	/** @var User\EditUserMainFormFactory @inject*/
	public $editUserMainForm;
	/** @var User\EditUserProfilesFormFactory @inject*/
	public $editUserProfilesForm;
	/** @var User\EditCategoriFormFactory @inject*/
	public $editCategoriForm;

	/** @var array */
  private $user_view_fields = [];
  /** @var string */
  private $dir_to_user;
  /** @var string */
  private $wwwDir;

  public function __construct(string $dir_to_menu, string $dir_to_images, string $dir_to_user, string $wwwDir, array $user_view_fields)
  {
    parent::__construct($dir_to_menu, $dir_to_images);
    $this->dir_to_user = $dir_to_user;
    $this->wwwDir = $wwwDir;
    $this->user_view_fields = $user_view_fields;
  }

	protected function startup()
	{
		parent::startup();
		// Nastavenie zobrazovania volitelnych poloziek 
		$this->template->user_view_fields = $this->user_view_fields;
	}

	public function renderDefault(): void
	{
		$this->template->users_data = $this->user_main->findAll()->order('id ASC');
		$this->template->poc_pr_udaje = $this->user_profiles->getPocetPr();
		$this->template->dir_to_user = $this->dir_to_user;
		$this->template->user_in_categories = $this->user_in_categories;
	}

	/** 
	 * Akcia pre editáciu užívateľa
	 * @param int $id Id editovaného užívateľa */
	public function actionEdit(int $id): void
	{
		if (($user_e = $this->user_main->find($id)) === null) {
			$this->setView('notFound');
		} else {
			$this["editUserMainForm"]->setDefaults($user_e);
			$categori = $this->user_in_categories->findBy(['id_user_main' => $id])->fetchPairs('id', 'id_user_categories');
			$this["editUserMainForm"]->setDefaults(['categori' => $categori]);
			$this["editUserProfilesForm"]->setDefaults($user_e->user_profiles);
		}
	}

	/**
	 * Formulár pre editáciu užívateľských dát */
	protected function createComponentEditUserMainForm(): Form
	{
		$form = $this->editUserMainForm->create($this->user_view_fields);
		$form['uloz']->onClick[] = function ($button) {
			$this->flashOut(!count($button->getForm()->errors), 'User:', 'Údaje boli uložené!', 'Došlo k chybe a údaje sa neuložili. Skúste neskôr znovu...');
		};
		$form['cancel']->onClick[] = function () {
			$this->redirect('User:');
		};
		return $this->_vzhladForm($form);
	}

	/**
	 * Formulár pre editáciu profilu užívateľa */
	protected function createComponentEditUserProfilesForm(): Form
	{
		$form = $this->editUserProfilesForm->create($this->user_view_fields);
		$form['uloz']->onClick[] = function ($button) {
			$this->flashOut(!count($button->getForm()->errors), 'User:', 'Údaje boli uložené!', 'Došlo k chybe a údaje sa neuložili. Skúste neskôr znovu...');
		};
		$form['cancel']->onClick[] = function () {
			$this->redirect('User:');
		};
		return $this->_vzhladForm($form);
	}

	/** Formular pre pridanie uzivatela. */
	protected function createComponentAddUserForm(): Form
	{
		$form = $this->addUserForm->create();
		$form['uloz']->onClick[] = function ($button) {
			$this->flashOut(!count($button->getForm()->errors), 'User:', 'Nový užívateľ bol uložený!', 'Došlo k chybe a údaje sa neuložili. Skúste neskôr znovu...');
		};
		$form['cancel']->onClick[] = function () {
			$this->redirect('User:');
		};
		return $this->_vzhladForm($form);
	}

	/** 
	 * Funkcia pre spracovanie signálu vymazavania užívateľa
	 * @param int $id Id užívateľa */
	/**
	 * OPRAVA 2026-11-23:
	 * - CSRF: signál je povolený len cez POST z rovnakého pôvodu (predtým stačil GET odkaz ?do=confirmedDeleteUser&id=...)
	 * - chýbajúce '/' v ceste k adresáru avatara ($wwwDir . "/" . $dir_to_user)
	 * - kontrola existencie užívateľa, nemožno zmazať seba
	 * - delUser() dostáva id užívateľa (predtým id profilu -> mazali sa záznamy iného užívateľa)
	 * - odstránené $this['usersGrid'] (komponent neexistuje) */
	#[\Nette\Application\Attributes\Requires(methods: 'POST', sameOrigin: true)]
	function handleConfirmedDeleteUser(int $id)
	{
		$user_d = $this->user_main->find($id);
		if ($user_d === null || $id == $this->user->getId()) {
			$this->flashRedirect('User:', 'Užívateľa nie je možné zmazať!', 'danger');
		}
		$path = $this->wwwDir . "/" . $this->dir_to_user . $id;
		try {
			if (is_dir($path)) { //Vymazanie adresaru s avatarom
				foreach (glob("$path/*.{jpg,jpeg,gif,png}", GLOB_BRACE) as $file) {
					@unlink($file);
				}
				@rmdir($path);
			}
			$id_profile = $user_d->id_user_profiles;
			$this->user_profiles->delUser($id);
			$this->user_main->zmaz($id);
			if ($id_profile !== null && $id_profile > 1) {
				$this->user_profiles->zmaz($id_profile);
			}
			$this->flashMessage('Užívateľ ' . $user_d->name . ' bol zmazaný!', 'success');
		} catch (DriverException $e) {
			$this->flashMessage('Došlo k chybe pri vymazávaní. Skúste neskôr znovu...' . $e->getMessage(), 'danger');
		}
		if ($this->isAjax()) {
			$this->redrawControl();
		} else {
			$this->redirect('User:');
		}
	}

	/* --------------------------------- KATEGORIE -------------------------------------------------------- */
	public function renderCategories()
	{
		$this->template->categories = $this->user_categories->findAll();
	}

	public function actionEditCategori($id = 0)
	{
		if ($id && ($categ = $this->user_categories->find((int)$id)) === null) { // OPRAVA 2026-11-23: find() vracia null, nie FALSE
			$this->setView('notFound');
		} elseif ($id) {
			$this["editCategoriForm"]->setDefaults($categ);
		}
	}

	/**
	 * Edit categori form component factory. Tovarnicka na formular pre editaciu kategorie */
	protected function createComponentEditCategoriForm(): Form
	{
		$form = $this->editCategoriForm->create();
		$form['uloz']->onClick[] = function ($button) {
			$this->flashOut(!count($button->getForm()->errors), 'User:categories', 'Kategória bola uložená!', 'Došlo k chybe a kategória sa neuložila. Skúste neskôr znovu...');
		};
		$form['cancel']->onClick[] = function () {
			$this->redirect('User:categories');
		};
		return $this->_vzhladForm($form);
	}

	/** Funkcia pre spracovanie signálu vymazavania
	 * @param int $id - id polozky v hlavnom menu
	 * @param string $nazov - nazov polozky z hl. menu - na zrusenie?
	 * @param string $druh - blizsia specifikacia, kde je to potrebne
	 */
	// OPRAVA 2026-11-23: ConfirmationDialog volá handler s jedným poľom parametrov (predtým ($id, $nazov, $druh) -> ArgumentCountError)
	function confirmedDelete(array $params)
	{
		$id = (int)($params['id'] ?? 0);
		if (($params['druh'] ?? '') === "categori" && $id > 0) {
			try {
				$this->user_categories->zmaz($id);
				$this->flashMessage('Kategória bola zmazaná!', 'success');
			} catch (DriverException $e) {
				$this->flashMessage('Došlo k chybe pri vymazávaní. Skúste neskôr znovu...' . $e->getMessage(), 'danger');
			}
			if (!$this->isAjax()) {
				$this->redirect('User:categories');
			}
		}
	}
}
