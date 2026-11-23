<?php

namespace App\ApiModule\Presenters;

use DbTable;
use Nette\Utils\Strings;

/**
 * Domáci presenter pre API.
 * Posledna zmena(last change): 25.02.2025
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2025 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.7
 * 
 * @help 1.) https://forum.nette.org/cs/28370-data-z-post-request-body-reactjs-appka-se-po-ceste-do-php-ztrati
 */
class HomepagePresenter extends BasePresenter
{
	// -- DB
	/** @var DbTable\Admin_menu @inject */
	public $admin_menu;
	/** @var DbTable\User_main @inject */
	public $user_main;
	/** @var DbTable\News @inject */
  public $news;

	public function actionMyAppSettings(): void
	{
		$hl_m_db_info = $this->user_main->getDBInfo();
		$adminerLink = $this->user->isLoggedIn() && $this->user->isInRole('admin') ?
			$this->template->baseUrl . "/www/adminer/?server=" . $hl_m_db_info['host'] . "&db=" . $hl_m_db_info['dbname'] : null;

		$admin = $this->user_main->findOneBy(['user_roles.role'=>'admin']);	
		// OPRAVA 2026-11-23: ak neexistuje admin alebo verzia, nespadne to na null

		$spravca = $this->user_main->findOneBy(['user_roles.role'=>'manager']);
		$last_version = $this->verzie->posledna(true);

		$out = array_merge($this->udaje_webu, [
				'config'				=> $this->nastavenie,
				'basePath'			=> $this->template->basePath,
				'adminLink'			=> $this->user->isAllowed('Admin:Homepage', 'default') ? $this->link(':Admin:Homepage:') : null,
				'adminerLink'		=> $adminerLink,
				'last_change'		=> $last_version['modified'] ?? null,
				'last_version'	=> $last_version,
				'user_admin' 		=> $admin !== null ? ['name' => $admin->name,
														'email'=> $admin->email,
														'email_u'	=> Strings::replace($admin->email, ['~@~' => '[@]', '~\.~' => '[dot]'])
													] : null,
				'user_spravca'	=> $spravca != null && ($admin === null || $admin->id != $spravca->id) ? [
														'name' => $spravca->name,
														'email'=> $spravca->email,
														'email_u'	=> Strings::replace($spravca->email, ['~@~' => '[@]', '~\.~' => '[dot]'])
														] : null,
				'php_version'		=> ['number' => PHP_VERSION,
														'server'	=> isset($_SERVER['SERVER_SOFTWARE']) ? "Server " . $_SERVER['SERVER_SOFTWARE'] : ""
														]
			]);

		$this->sendJson($out);
	}

	/** 
	 * Akcia pre vrátenie posledných noviniek 
	 * @param int $limit max. počet vrátených noviniek */
	public function actionGetNews(int $limit = 5) : void {
		$out = [];
		foreach ($this->news->findAll()->order("created DESC")->limit($limit) as $value) {
			$out[] = [
				'id'	=> $value->id,
				'text'	=> $value->text,
				'created' => $value->created->format('j.n.Y')
			];
		}
		$this->sendJson($out);
	}

	public function actionUpdateNews(int $id) : void {
		/* from POST: */
		// OPRAVA 2026-11-23: bezpečné načítanie JSON a ukladá sa len povolený stĺpec 'text' (predtým mass-assignment)
		$values = $this->getJsonInput(); // @help 1.)
		if (!isset($values['text'])) {
			$this->sendJson(['status' => 400, 'message' => 'Missing text']);
		}
		$data = ['text' => (string)$values['text']];
		if ($id == 0) {
			$data['created'] = date("Y-m-d H:i:s");
		} elseif ($this->news->find($id) === null) {
			$this->sendJson(['status' => 404, 'message' => 'Not found']);
		}
		$this->news->uloz($data, $id);
		$this->actionGetNews();
	}

	public function actionDeleteNews(int $id) : void {
		// OPRAVA 2026-11-23: len POST, kontrola existencie záznamu, bezpečná ACL kontrola
		if ($this->getHttpRequest()->isMethod('POST') && $id > 0 && $this->user->isLoggedIn()
			&& $this->isAllowedSafe("Api:Homepage", "delete") && ($n = $this->news->find($id)) !== null) {
			$n->delete();
			$this->actionGetNews();
		} else {
			$this->sendJson(['status' => 500]);
		}
	}

	public function actionGetAdminMenu() : void {
		$tmp = $this->admin_menu->getAdminMenu($this->id_reg);
		$out = [];
		foreach ($tmp as $k => $v) {
			$out[$k] = [
				'id'    => $v['id'],
				'link'  => $this->link("//:Admin:".$v['link']),
				'name'  => $v['name'],
				'avatar' => $v['avatar'],
				'vue_link'=> $v['vue_link']
			];
		}
		$this->sendJson($out);		
	}
}
