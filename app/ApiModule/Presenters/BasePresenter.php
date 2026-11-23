<?php

declare(strict_types=1);

namespace App\ApiModule\Presenters;

use DbTable;
use Language_support;
use Nette\Application\UI\Presenter;
use Nette\Http;
use Nette\Http\IResponse;
use Nette\Security\Permission;
use PeterVojtech\Email;
use Tracy\Debugger;

/**
 * Zakladny presenter pre vsetky presentery v module API
 * 
 * Posledna zmena(last change): 25.02.2025
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2025 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.1.4
 */
abstract class BasePresenter extends Presenter
{

	// -- DB
	/** @var DbTable\Hlavne_menu @inject */
	public $hlavne_menu;
	/** @var DbTable\Lang @inject*/
	public $lang;
	/** @var DbTable\User_permission @inject */
	public $user_permission;
	/** @var DbTable\User_roles @inject */
	public $user_roles;
	/** @var DbTable\Udaje @inject */
	public $udaje;
	/** @var DbTable\User_main @inject */
	public $user_main;
	/** @var DbTable\Verzie @inject */
	public $verzie;

	/** @var Email\EmailControl @inject */
	public $myMailer;

	/** @var string Skratka aktualneho jazyka 
	 * @persistent */
	public $language = 'sk';

	/** @var int Id aktuálneho jazyka */
	public $language_id = 1;

	/** @var Language_support\LanguageMain @inject */
	public $texty_presentera;

	/** @var int Uroven registracie uzivatela  */
	public $id_reg;

	/** @var array nastavenie z config-u */
	public $nastavenie;
	/** @var array - pole s chybami pri uploade */
	public $upload_error = [
		0 => "Bez chyby. Súbor úspešne nahraný.",
		1 => "Nahrávaný súbor je väčší ako systémom povolená hodnota!",
		2 => "Nahrávaný súbor je väčší ako je formulárom povolená hodnota!",
		3 => "Nahraný súbor bol nahraný len čiastočne...",
		4 => "Žiadny súbor nebol nahraný... Pravdepodobne ste vo formuláry žiaden nezvolili!",
		5 => "Upload error 5.",
		6 => "Chýbajúci dočasný priečinok!",
	];

	/** @var array Pole s hlavnymi udajmi webu */
	public $udaje_webu = [
		//"nazov" => "",
		//"h1part2" => "",
		//"description" => "",
		//'hl_udaje' => FALSE
	];

	/** @var Http\Request @inject*/
	public $httpRequest;
	/** @var string kmenovy nazov stranky pre rozne ucely typu www.neco.sk*/
	public $nazov_stranky;

	public function __construct(array $parameters)
	{
		// Nastavenie z config-u
		$this->nastavenie = $parameters;
	}

	/** Vychodzie nastavenia */
	protected function startup(): void
	{
		parent::startup(); // ??? je potrebné volať rodičovskú metódu?

		$httpRequest = $this->getHttpRequest();
		$httpResponse = $this->getHttpResponse();

		// Rozlíšenie prostredia podľa hostname
		$isLocalhost = in_array($httpRequest->getUrl()->getHost(), ['localhost', '127.0.0.1'], true);

		// OPRAVA 2026-11-23: Origin nikdy neobsahuje cestu (bolo 'https://test.bwfoto.sk/api').
		// CORS hlavičky sa posielajú len pre povolený origin, pri nezhode sa neposiela nič.
		$allowedOrigins = $isLocalhost
				? ['http://localhost:5173']
				: ['https://test.bwfoto.sk', 'https://bwfoto.sk', 'https://www.bwfoto.sk'];

		$origin = $httpRequest->getHeader('Origin');
		if ($origin && in_array($origin, $allowedOrigins, true)) {
				$httpResponse->setHeader('Access-Control-Allow-Origin', $origin);
				$httpResponse->setHeader('Vary', 'Origin');
				$httpResponse->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
				$httpResponse->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');
				$httpResponse->setHeader('Access-Control-Allow-Credentials', 'true');
		}

		if ($httpRequest->getMethod() === 'OPTIONS') {
				$httpResponse->setCode(IResponse::S204_NoContent); // 204 = no content
				$this->terminate(); // okamžité ukončenie requestu
		}

		// Sprava uzivatela
		$user = $this->getUser(); //Nacitanie uzivatela
		// Kontrola prihlasenia a nacitania urovne registracie
		$this->id_reg = ($user->isLoggedIn()) ? $user->getIdentity()->id_user_roles : 0;

		// Kontrola ACL
		// OPRAVA 2026-11-23: neexistujúci ACL zdroj už nevyhodí InvalidStateException (isAllowedSafe)
		// a neoprávnený prístup sa namiesto emailu adminovi len zaloguje (ochrana pred zahltením schránky).
		if (!$this->isAllowedSafe($this->getName(), $this->action)) {
			$message = ($this->id_reg) ?
				"Užívateľ: '" . $user->getIdentity()->name . "' požaduje vykonať akciu: '" : "Snaha o vykonanie akcie: ";
			$message .= $this->getName() . ":" . $this->action . "', na ktorú NIEJE oprávnenie!";

			Debugger::log($message . " IP: " . $httpRequest->getRemoteAddress(), 'api-access');
			$this->sendJson([
				'status' => 401,
				'message' => "Name: " . $this->getName() . " | Action: -> ". $this->action ." <- NOT allowed!"
			]);
		}

		$httpR = $this->httpRequest->getUrl();
		$this->nazov_stranky = $httpR->host . $httpR->scriptPath; // Nazov stranky v tvare www.nieco.sk
		$this->nazov_stranky = substr($this->nazov_stranky, 0, strlen($this->nazov_stranky) - 1);

		$this->texty_presentera->setLanguage($this->language);

		//Nacitanie hlavnych udajov webu
		$this->udaje_webu = array_merge($this->udaje_webu, $this->udaje->hlavneUdaje($this->language));
		//Vypocet max. velkosti suboru pre upload
		$ini_v = trim(ini_get("upload_max_filesize"));
		$s = ['g'=> 1<<30, 'm' => 1<<20, 'k' => 1<<10];
		// OPRAVA 2026-11-23: '?:' -> '??' (Undefined array key, ak je hodnota zadaná len číslom)
		$this->udaje_webu["upload_size"] = intval($ini_v) * ($s[strtolower(substr($ini_v,-1))] ?? 1);
	}

	/**
	 * OPRAVA 2026-11-23: Bezpečná kontrola ACL – ak zdroj v ACL neexistuje, vráti false
	 * namiesto vyhodenia Nette\InvalidStateException. */
	public function isAllowedSafe(string $resource, ?string $privilege = null): bool
	{
		$acl = $this->getUser()->getAuthorizator();
		if ($acl instanceof Permission && !$acl->hasResource($resource)) {
			return false;
		}
		return $this->getUser()->isAllowed($resource, $privilege);
	}

	/**
	 * OPRAVA 2026-11-23: Načítanie JSON tela requestu. Pri neplatnom JSON vráti prázdne pole
	 * (predtým json_decode() vracal null a nasledoval TypeError / Undefined array key). */
	protected function getJsonInput(): array
	{
		$data = json_decode((string) file_get_contents("php://input"), true);
		return is_array($data) ? $data : [];
	}

	/**
	 * OPRAVA 2026-11-23: Odoslanie admin emailu, ktorého zlyhanie nezhodí API request. */
	protected function sendAdminMailSafe(string $subject, string $text): void
	{
		try {
			$this->myMailer->sendAdminMail($subject, $text);
		} catch (\Nette\Mail\SendException $e) {
			Debugger::log($e, 'mail');
		}
	}

	/** 
	 * Odošle údaje o aktuálne prihlásenom užívateľovy 
	 * @var bool $is_log_out_action Ak sa to pouije pri odhlásení tak true */
	public function getActualUserInfo(bool $is_log_out_action = false): void
	{
		$out = [];
		if ($this->user->isLoggedIn()) {
			$user_i = $this->user->getIdentity();
			$exported_fields = ['id', 'id_user_roles', 'name', 'email', 'avatar', 'last_ip'];
			// OPRAVA 2026-11-23: ošetrenie chýbajúcich kľúčov a NULL hodnôt (prihlas_teraz, created, avatar)
			foreach ($exported_fields as $k) {
				$out['user'][$k] = $user_i->data[$k] ?? null;
			}
			$um = $this->user_main->getUser($this->user->id);
			$out['user']['prihlas_teraz'] = $um?->user_profiles?->prihlas_teraz?->format('d.m.Y H:i:s');
			$out['user']['user_role'] = $um?->user_roles?->name;
			$out['user']['pocet_pr'] = $um?->user_profiles?->pocet_pr;
			$out['user']['created'] = isset($user_i->data['created']) && $user_i->data['created'] instanceof \DateTimeInterface
				? $user_i->data['created']->format('d.m.Y H:i:s') : null;
			$out['status'] = '200';
		} else {
			$out = [
				'status' => $is_log_out_action ? '200' : '401',
				'error' => "Neprihlásený užívateľ"
			];
		}

		$out['user']['permission'] = $this->user_permission->getAllowedPermission($this->id_reg, true);

		$this->sendJson($out);
	}
}
