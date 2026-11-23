<?php

declare(strict_types=1);

namespace App\ApiModule\Presenters;

use App\ApiModule\Components\Menu;
use DbTable;
use Nette\Utils\Json;

/**
 * Prezenter pre pristup k api hlavneho menu a pridružených vecí ako je aj obsah článku.
 * Posledna zmena(last change): 21.08.2024
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2024 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.1.5
 * 
 * @help 1.) https://forum.nette.org/cs/28370-data-z-post-request-body-reactjs-appka-se-po-ceste-do-php-ztrati
 */
class MenuPresenter extends BasePresenter
{

	// -- DB
	/** @var DbTable\Admin_menu @inject */
	public $admin_menu;
	/** @var DbTable\Fotocollage_settings @inject */
	public $fotocollage_settings;
	/** @var DbTable\Hlavne_menu_lang @inject */
	public $hlavne_menu_lang;
	/** @var DbTable\Hlavne_menu_template $hlavne_menu_template @inject */
	public $hlavne_menu_template;

	/** Vráti kompletné menu v json formáte */
	public function actionGetMenu(): void
	{
		$menu = new Menu\Menu;
		$menu->setNastavenie($this->nastavenie);
		$hl_m = $this->hlavne_menu->getMenuAdmin(1);
		if (count($hl_m)) {
			$menu->fromTable($hl_m, function ($node, $row) {
				foreach (
					["name", "tooltip", "avatar", "anotacia", 
						"node_class", "id", "datum_platnosti", 
						'view_name', 'anotacia'
					] as $v) {
					$node->$v = $row['node']->$v;
				}
				$node->vue_link = $row['node']->spec_nazov != null ? "/clanky/" . $row['node']->spec_nazov : "/";
				return $row['nadradena'] ? $row['nadradena'] : null;
			});
		}
		$this->sendJson($menu->getApiMenu());
	}

	/** 
	 * Akcia vráti konkrétne submenu pre nadradenú položku v závislosti od oprávnenia užívateľa
	 * @param int $id Id nadradenej polozky */
	public function actionGetSubmenu(int $id): void
	{
		// OPRAVA 2026-11-23: jazyk podľa $this->language (predtým natvrdo id_lang = 1),
		// výsledok ako zoznam (predtým kľúč = poradie -> položky s rovnakým poradím sa prepisovali)
		$tmp = $this->hlavne_menu_lang
			->findBy([
				'hlavne_menu.id_nadradenej' => $id, 
				'id_lang' => $this->lang->getLngId($this->language),
				'hlavne_menu.id_user_roles <=' => $this->id_reg,
			])
			->order('hlavne_menu.poradie ASC');
		$out = [];
		foreach ($tmp as $v) { 
			$out[] = [
				'id'    => $v->id_hlavne_menu,
				'order'  => $v->hlavne_menu->poradie,
				'name'  => $v->menu_name,
				'vue_link' => "/clanky/" . $v->hlavne_menu->spec_nazov,  // link pre vue-router
				'avatar' => $v->hlavne_menu->avatar,
				'node_class' => ($v->hlavne_menu->ikonka !== null && strlen($v->hlavne_menu->ikonka) > 2) ? $v->hlavne_menu->ikonka : null,
			];
		}
		$this->sendJson($out);
	}

	/**
	 * Uloženie zmeny v poradí submenu */
	public function actionSaveOrderSubmenu(?int $id = null): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON

		$this->sendJson([
			'result' => is_array($_post['items'] ?? null) && $this->hlavne_menu->saveOrderSubmenu($_post['items']) ? 'OK' : 'ERR'
		]);
	}

	/** Vráti administračné menu podľa úrovne registrácie */
	public function actionGetAdminMenu(): void
	{
		$am = $this->admin_menu->getAdminMenu($this->id_reg);

		foreach ($am as $k => $v) {
			$am[$k]['link'] = $this->link(':Admin:' . $v['link']);
		}

		$this->sendJson($am);
	}

	/** Vráti jednu položku hlavne_menu_lang */
	/*public function actionGetOneMenuArticle(?int $id = null): void {
		$tmp = $this->hlavne_menu_lang->getOneArticleId($id, 1, $this->id_reg);
		$this->sendJson($tmp->toArray());
	}*/

	/** Akcia uloží editovaný text článku */
	public function actionTextsSave(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$this->checkArticleEdit($id); // OPRAVA 2026-11-23: kontrola oprávnenia na editáciu článku

		$_tp = $this->hlavne_menu_lang->saveText($id, $this->lang->getLngId($this->language), $_post['texts'] ?? null) ? 'OK' : 'ERR';
		$this->actionGetOneMenuArticle($id, $_tp);
	}

	/** 
	 * Akcia uloží editovaný text článku 
	 * @param int $id hlavne_menu_lang.id  */
	public function actionH1Save(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$hml = $this->hlavne_menu_lang->find($id);
		$this->checkArticleEdit($hml?->id_hlavne_menu ?? 0); // OPRAVA 2026-11-23: kontrola oprávnenia na editáciu článku
		// OPRAVA 2026-11-23: ukladajú sa len povolené stĺpce (predtým mass-assignment)
		$article = array_intersect_key(is_array($_post['article'] ?? null) ? $_post['article'] : [],
			array_flip(['menu_name', 'h1part2', 'view_name', 'anotacia', 'text', 'text_c', 'template']));

		$_tp = $this->hlavne_menu_lang->h1Save($id, $article)  ? 'OK' : 'ERR';
		$this->actionGetOneMenuArticle($id, $_tp);
	}

	/** Vráti jednu položku hlavne_menu */
	public function actionGetOneHlavneMenuArticle(?int $id = null): void
	{
		$tmp = $this->hlavne_menu->findOneBy(['id' => $id, 'id_user_roles <=' . $this->id_reg]);
		// OPRAVA 2026-11-23: toArray() na null pri nenájdenej položke / bez oprávnenia
		$this->sendJson($tmp !== null ? $tmp->toArray() : ['error' => DbTable\Hlavne_menu_lang::NOT_EXIST, 'message' => 'Article not exist']);
	}

	/** Vráti jednu položku hlavne_menu_lang */
	public function actionGetOneMenuArticle(int $id, string|null $result = null): void
	{
		try {
			$tmp = $this->hlavne_menu_lang->getOneArticleAPI($id, $this->id_reg);
		} catch (DbTable\ArticleMainMenuException $e) {
			$tmp = ['error' => $e->getCode(), 'message'=> $e->getMessage()];
		}
		if ($result != null) {
			$tmp = array_merge($tmp, ['result' => $result]);
		}
		$this->sendJson($tmp);
	}

	/** Vráti jednu položku hlavne_menu_lang */
	public function actionGetOneMenuArticleSp(String $id): void
	{
		try {
			$tmp = $this->hlavne_menu_lang->getOneArticleSpAPI($id, $this->id_reg);
		} catch (DbTable\ArticleMainMenuException $e) {
			$tmp = ['error' => $e->getCode()];
		}
		$this->sendJson($tmp);
	}

	/** Akcia uloží okrajové rámčeky pre položku */
	public function actionSaveBorder(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$this->checkArticleEdit($id); // OPRAVA 2026-11-23: kontrola oprávnenia na editáciu článku

		$r = is_array($_post['borders'] ?? null) ? $this->hlavne_menu->changeBorders($_post['borders'], $id) : null;
		$this->sendJson([
			'result' => $r?->toArray(),
		]);
	}

	/** Vráti jednu položku hlavne_menu_lang */
	public function actionGetForFormTemplate(): void
	{
		try {
			$tmp = $this->hlavne_menu_template->formItems();
		} catch (DbTable\ArticleMainMenuException $e) {
			$tmp = ['error' => $e->getCode()];
		}
		$this->sendJson($tmp);
	}

	/**
	 * Robí zmeny v tabuľke hlavne_menu	 */
	public function actionSaveMainMenuField(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$this->checkArticleEdit($id); // OPRAVA 2026-11-23: kontrola oprávnenia na editáciu článku

		// OPRAVA 2026-11-23: ukladajú sa len povolené stĺpce (predtým mass-assignment ľubovoľných stĺpcov).
		// Zmena vlastníka (id_user_main) je povolená len vlastníkovi alebo adminovi (checkArticleEdit).
		$allowed = ['id_user_main', 'datum_platnosti', 'id_dlzka_novinky', 'id_hlavne_menu_opravnenie',
			'id_user_categories', 'id_hlavne_menu_template', 'komentar', 'aktualny_projekt', 'redirect_id'];
		$data = array_intersect_key(is_array($_post['data'] ?? null) ? $_post['data'] : [], array_flip($allowed));
		if (isset($data['id_user_main']) && !$this->isArticleOwner($id)) {
			unset($data['id_user_main']);
		}
		if (count($data)) {
			$this->hlavne_menu->uloz($data, $id);
		}

		$this->actionGetOneMenuArticle((int)($_post['id_hlavne_menu_lang'] ?? 0));
	}

	/**
	 * Vráti nastavenie fotokoláže pre daný článok. Ak neexzistuje tak vytvorý a vráti prednastavenú schému.
	 * @param int $id id_hlavne_menu */
	public function actionGetFotocollageSettings(int $id): void
	{
		$_t = $this->fotocollage_settings->getSettings($id);

		$this->sendJson(Json::decode($_t->settings));
	}

	/**
	 * Robí zmeny v tabuľke hlavne_menu	 */
	public function actionSaveFotocollageSettings(int $id): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$this->checkArticleEdit($id); // OPRAVA 2026-11-23: kontrola oprávnenia na editáciu článku

		$_t = $this->fotocollage_settings->save($id, $_post['data'] ?? []);

		$this->sendJson(Json::decode($_t->settings));
	}

	/**
	 * OPRAVA 2026-11-23: Je prihlásený užívateľ vlastníkom článku (alebo admin)? */
	private function isArticleOwner(int $id_hlavne_menu): bool
	{
		if (!$this->user->isLoggedIn()) return false;
		if ($this->user->isInRole('admin')) return true;
		$hm = $this->hlavne_menu->find($id_hlavne_menu);
		return $hm !== null && $hm->id_user_main == $this->user->getId();
	}

	/**
	 * OPRAVA 2026-11-23: Kontrola, či môže prihlásený užívateľ editovať článok
	 * (vlastník, admin, alebo vlastník povolil editáciu – bit 2 v id_hlavne_menu_opravnenie).
	 * Predtým sa API spoliehalo len na ACL akcie a ktokoľvek s oprávnením na akciu mohol meniť cudzie články. */
	private function checkArticleEdit(int $id_hlavne_menu): void
	{
		$hm = $this->hlavne_menu->find($id_hlavne_menu);
		$ok = $hm !== null && $this->user->isLoggedIn()
			&& ($this->isArticleOwner($id_hlavne_menu) || ($hm->id_hlavne_menu_opravnenie & 2))
			&& $hm->id_user_roles <= $this->id_reg;
		if (!$ok) {
			$this->sendJson(['status' => 401, 'result' => 'ERR', 'message' => 'Na editáciu tohto článku nemáte oprávnenie!']);
		}
	}
}
