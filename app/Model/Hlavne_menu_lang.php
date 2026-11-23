<?php

namespace DbTable;

use Nette;

/**
 * Model starajuci sa o tabulku hlavne_menu_lang
 * 
 * Posledna zmena 02.01.2026
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2026 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.2.4
 */
class Hlavne_menu_lang extends Table
{
	public const
		NOT_EXIST = 1,
		MISSING_PERMISSIONS = 2;

	/** @var string */
	protected $tableName = 'hlavne_menu_lang';

	/** @var string */
	private $avatar_path;

	/** @var Nette\Database\Table\Selection */
	protected $hlavne_menu;

	public function __construct(
		string $dir_to_slider,
		Nette\Database\Explorer $db
	) {
		parent::__construct($db);
		$this->avatar_path = $dir_to_slider;
		$this->hlavne_menu = $this->connection->table("hlavne_menu");
	}

	/** Funkcia pre ziskanie info o konkretnom clanku na zaklade spec_nazov, language_id 
	 * a min. urovne registracie uzivatela
	 * @param string $spec_nazov - specificky nazov clanku v hl. menu
	 * @param int $language_id - id jazykovej mutacie clanku. Ak nemam tak 1 - sk
	 * @param int $id_user_roles - min. uroven registracie uzivatela. Ak nemam tak sa berie 5
	 * @throws ArticleMainMenuException */
	public function getOneArticleSp(string $spec_nazov, int $language_id = 1, int $id_user_roles = 5): Nette\Database\Table\ActiveRow
	{
		$articles = clone $this;
		//Najdi v tabulke hlavne_menu polozku podla spec. nazvu a urovne registracie
		$tmp_article = $articles->getTable()->where(["hlavne_menu.spec_nazov" => $spec_nazov, "id_lang" => $language_id]);
		if ($tmp_article->count() == 0) {
			throw new ArticleMainMenuException("Article not exist", self::NOT_EXIST);
		} else { // Article found
			$tmp_article_final = $tmp_article->where("hlavne_menu.id_user_roles <= ?", $id_user_roles)->fetch();
			if ($tmp_article_final === null) {
				throw new ArticleMainMenuException("Missing permissions", self::MISSING_PERMISSIONS);
			} else {
				return $tmp_article_final;
			}
		}
	}

	/** 
	 * Funkcia pre ziskanie info o konkretnom clanku na zaklade id, language_id 
	 * a min. urovne registracie uzivatela
	 * @param int $id_hlavne_menu Id polozky v tabulke "hlavne_menu"
	 * @param int $id_lang Id jazykovej mutacie clanku v tabulke "lang". Ak nemam tak 1 - sk. 
	 * @param int $id_user_roles Min. uroven registracie uzivatela. Ak nemam tak sa berie 0 - guest
	 * @throws ArticleMainMenuException */
	public function getOneArticleId(int $id_hlavne_menu, int $id_lang = 1, int $id_user_roles = 0): Nette\Database\Table\ActiveRow
	{
		$articles = clone $this;
		//Najdi v tabulke hlavne_menu polozku podla id
		$tmp_article = $articles->getTable()->where(["id_hlavne_menu" => $id_hlavne_menu, "id_lang" => $id_lang]);
		if ($tmp_article->count() == 0) {
			throw new ArticleMainMenuException("Article not exist", self::NOT_EXIST);
		} else { // Article found
			$tmp_article_final = $tmp_article->where("hlavne_menu.id_user_roles <= ?", $id_user_roles)->fetch();
			if ($tmp_article_final == null) {
				throw new ArticleMainMenuException("Missing permissions", self::MISSING_PERMISSIONS);
			} else {
				return $tmp_article_final;
			}
		}
	}

	/**
	 * Funkcia pre ulozenie textov clanku */
	public function ulozTextClanku(Nette\Utils\ArrayHash $values): void
	{
		$uloz_txt = [];
		foreach ($values as $k => $v) {
			$a = explode("_", (string)$k, 2);
			// Ak v texte a anotacii je len prazdny text, tak uloz null
			$uloz_txt[$a[0]][$a[1]] = in_array($a[1], ["text", "anotacia"]) ? (strlen((string)$v) ? $v : null) : $v;
		}
		$utc = count($uloz_txt);
		foreach ($uloz_txt as $ke => $ut) {
			$cid = $ut["id"];
			unset($ut['id']);
			$uloz_t = $this->uloz($ut, $cid);
		}
	}

	/** 
	 * Ulozi texty pre tabulku hlavne_menu_lang */
	public function ulozPolozku(Nette\Utils\ArrayHash $values, Nette\Database\Table\Selection $jazyky, int $id = 0): bool
	{
		$ulozenie = 0;
		foreach ($jazyky as $j) {
			// OPRAVA 2026-11-23: $ut sa nenulovalo medzi jazykmi -> existujúcemu jazyku sa prepísalo
			// id_lang a id_hlavne_menu hodnotami predchádzajúceho (novo pridaného) jazyka
			$ut = [];
			foreach (["menu_name", "h1part2", "view_name"] as $f) {
				$new = (string)($values->{$j->skratka . "_" . $f} ?? '');
				$ut[$f] = strlen($new) ? $new : NULL;
			}
			$hlid = $values->{$j->skratka . "_id"};
			if ($hlid == 0) { //pridavam
				$ut["id_lang"] = $j->id;
				$ut["id_hlavne_menu"] = $id;
			}
			if ($this->uloz($ut, $hlid) !== FALSE) { //Ulozenie v poriadku
				$ulozenie++;
			}
		}
		return ($ulozenie == count($jazyky));
	}

	/** 
	 * Ulozi texty nadpisov pre daný jazyk */
	public function h1Save(int $id, array $values): bool
	{
		// OPRAVA 2026-11-23: kontrola existencie záznamu (predtým null->id_hlavne_menu)
		$_tmp = $this->find($id);
		if ($_tmp === null) {
			return false;
		}
		if (isset($values['template'])) {
			$this->hlavne_menu->get($_tmp->id_hlavne_menu)?->update(['id_hlavne_menu_template' => (int)$values['template']]);
			unset($values['template']);
		}
		return count($values) ? (bool)$this->uloz($values, $id) : true;
	}

	/**
	 * Pre danu polozku vrati len platne podclanky
	 * @param int $id_lang Id jazyka */
	public function subArticleToView(int $id_lang, int $id_nadradenej): Nette\Database\Table\Selection
	{
		return $this->findBy(["id_lang" => $id_lang, "hlavne_menu.id_nadradenej" => $id_nadradenej])
			->where("datum_platnosti ? OR datum_platnosti >= ? ", NULL, date("Y-m-d", strtotime("0 day")));
	}

	public function saveText(int $id_hlavne_menu, int $id_lang, $text): bool
	{
		// OPRAVA 2026-11-23: update() na null, ak preklad neexistuje
		$row = $this->findOneBy(['id_hlavne_menu' => $id_hlavne_menu, 'id_lang' => $id_lang]);
		return $row !== null ? $row->update(['text_c' => $text]) : false;
	}

	/** 
	 * Funkcia pre ziskanie info o konkretnom clanku na zaklade id
	 * a min. urovne registracie uzivatela
	 * @param int $id hlavne_menu_lang.id
	 * @param int $id_user_roles Min. uroven registracie uzivatela. Ak nemam tak sa berie 0 - guest
	 * @throws ArticleMainMenuException */
	public function getOneArticleAPI(int $id, int $id_user_roles = 0): array
	{
		$articles = clone $this;

		//Najdi v tabulke hlavne_menu_lang polozku podla id
		$tmp_article = $articles->find($id);
		if ($tmp_article == null) {
			throw new ArticleMainMenuException("Article not exist", self::NOT_EXIST);
		} else { // Article found
			// Test úrovne oprávnenia úžívateľa
			if ($tmp_article->hlavne_menu->id_user_roles <= $id_user_roles) {
				$out = $tmp_article->toArray();
				$out['datum_platnosti'] = $tmp_article->hlavne_menu->datum_platnosti !== null ? $tmp_article->hlavne_menu->datum_platnosti->format('j.n.Y') : null;
				$out['modified'] = $tmp_article->hlavne_menu->modified->format('j.n.Y');
				$out['owner'] = $tmp_article->hlavne_menu->user_main->name;
				$out['id_user_main'] = $tmp_article->hlavne_menu->id_user_main;
				$out['avatar'] = isset($tmp_article->hlavne_menu->avatar) && is_file($this->avatar_path . $tmp_article->hlavne_menu->avatar) ? $this->avatar_path . $tmp_article->hlavne_menu->avatar : null;
				$out['template'] = $tmp_article->hlavne_menu->id_hlavne_menu_template;
				$out['url_name'] = $tmp_article->hlavne_menu->spec_nazov;
				return $out;
			} else {
				throw new ArticleMainMenuException("Missing permissions", self::MISSING_PERMISSIONS);
			}
		}
	}

	/** 
	 * Funkcia pre ziskanie info o konkretnom clanku na zaklade id
	 * a min. urovne registracie uzivatela
	 * @param string $web_name hlavne_menu.spec_nazov
	 * @param int $id_user_roles Min. uroven registracie uzivatela. Ak nemam tak sa berie 0 - guest
	 * @throws ArticleMainMenuException */
	public function getOneArticleSpAPI(String $web_name, int $id_user_roles = 0): array
	{
		$articles = clone $this;

		//Najdi v tabulke hlavne_menu_lang polozku podla id
		$tmp_article = $articles->findOneBy(['hlavne_menu.spec_nazov' => $web_name]);
		if ($tmp_article == null) {
			throw new ArticleMainMenuException("Article not exist", self::NOT_EXIST);
		} else { // Article found
			// Test úrovne oprávnenia úžívateľa
			if ($tmp_article->hlavne_menu->id_user_roles <= $id_user_roles) {
				$out = $tmp_article->toArray();
				$out['datum_platnosti'] = $tmp_article->hlavne_menu->datum_platnosti !== null ? $tmp_article->hlavne_menu->datum_platnosti->format('j.n.Y') : null;
				$out['modified'] = $tmp_article->hlavne_menu->modified->format('j.n.Y');
				$out['owner'] = $tmp_article->hlavne_menu->user_main->name;
				$out['avatar'] = isset($tmp_article->hlavne_menu->avatar) && is_file($this->avatar_path . $tmp_article->hlavne_menu->avatar) ? $this->avatar_path . $tmp_article->hlavne_menu->avatar : null;
				return $out;
			} else {
				throw new ArticleMainMenuException("Missing permissions", self::MISSING_PERMISSIONS);
			}
		}
	}
}

/**
 * Exception for a unique constraint violation.
 */
// OPRAVA 2026-11-23: predok zmenený z ConstraintViolationException (nesúvisí s DB obmedzeniami) na \RuntimeException.
// Pozn.: \RuntimeException zachová správanie catch blokov, ktoré chytajú presne ArticleMainMenuException.
class ArticleMainMenuException extends \RuntimeException
{
}
