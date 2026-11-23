<?php

namespace DbTable;

use Nette\Database;
use Nette\Utils;

/**
 * Model, ktory sa stara o tabulku user_profiles
 * 
 * Posledna zmena 05.01.2023
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2023 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.1.0
 */
class User_profiles extends Table
{

	const
		COLUMN_LOG_IN_DATE_TIME = 'prihlas_teraz',
		COLUMN_LOG_IN_COUNTER = 'pocet_pr';

	/** @var string */
	protected $tableName = 'user_profiles';

	/**
	 * Aktualizuje datum a cas prihlasenia
	 * @param int $id Id uzívatela */
	private function logInDatetime(int $id)
	{
		$this->find($id)?->update([self::COLUMN_LOG_IN_DATE_TIME => date("Y-m-d H:i:s", Time())]); // OPRAVA 2026-11-23: null-safe
	}

	/**
	 * Aktualizuje pocitadlo prihlaseni
	 * @param int $id Id uzívatela*/
	private function logInCounter(int $id)
	{
		$user_profile = $this->find($id);
		if ($user_profile === null) return; // OPRAVA 2026-11-23: null-safe
		$log_in_counter = ($user_profile->{self::COLUMN_LOG_IN_COUNTER} + 1);
		$user_profile->update([self::COLUMN_LOG_IN_COUNTER => $log_in_counter]);
	}

	/**
	 * Spolocna funkcia pre aktualizacie po prihlaseni
	 * @param int $id Id uzívatela*/
	public function updateAfterLogIn(int $id)
	{
		$this->logInDatetime($id);
		$this->logInCounter($id);
	}

	/**
	 * Funkcia zisti max a sum prihlásenia
	 * Vráti pole max a sum pocet prihlaseni
	 */
	function getPocetPr(): array
	{
		return ['max' => $this->findAll()->max('pocet_pr'), 'sum' => (int)$this->findAll()->sum('pocet_pr')];
	}

	// OPRAVA 2026-11-23: odstránené emailUsersList() a emailUsersListStr() – tabuľka user_profiles nemá id_user_roles
	// a relácia 'users' neexistuje (nefunkčný, nepoužívaný kód; správna verzia je v DbTable\User_main).

	/** Pre zmazanie aktivít uzivatela
	 * @param int $clen_id_up
	 * @throws Database\DriverException
	 */
	/**
	 * OPRAVA 2026-11-23: parameter je teraz id UŽÍVATEĽA (user_main.id). Predtým sa posielalo id profilu,
	 * ale používalo sa ako id_user_main -> mazali sa prihlásenia a menil autor verzií INÉHO užívateľa.
	 * Metóda už nemaže profil – to robí volajúci (po zmazaní user_main kvôli FK). */
	public function delUser(int $id_user_main)
	{
		try {
			$this->connection->table('user_prihlasenie')->where(['id_user_main' => $id_user_main])->delete();
			$this->connection->table('user_in_categories')->where(['id_user_main' => $id_user_main])->delete();
			//      $this->connection->table('dokumenty')->where(['id_user_main'=>$clen_id_up])->update(['id_user_main'=>1]);
			//      $this->connection->table('oznam')->where(['id_user_main'=>$clen_id_up])->update(['id_user_main'=>1]);
			$this->connection->table('verzie')->where(['id_user_main' => $id_user_main])->update(['id_user_main' => 1]);
		} catch (Database\DriverException $e) {
			throw new Database\DriverException('DB error: ' . $e->getMessage());
		}
	}

	/**
	 * @throws Nette\Database\DriverException */
	public function saveUser(Utils\ArrayHash $values): ?Database\Table\ActiveRow
	{
		try {
			$id = (int)$values->id;
			unset($values->id);
			return $this->uloz($values, $id);
		} catch (Database\DriverException $e) {
			throw new Database\DriverException('Chyba ulozenia: ' . $e->getMessage());
		}
	}

	/** Pre vrátenie profilu užívateľa */
	public function getProfile(int $id): array
	{
		// OPRAVA 2026-11-23: toArray() na null pri neexistujúcom profile
		return $this->find($id)?->toArray() ?? [];
	}
}
