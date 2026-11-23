<?php

namespace App\ApiModule\Presenters;

use DbTable;
use Nette;
//use Firebase\JWT\JWT; // https://github.com/firebase/php-jwt
use Nette\Utils\Validators;

/**
 * Prezenter pre pristup k api prihlasovania a odhlasovania užívateľov.
 * Posledna zmena(last change): 14.11.2024
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2024 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.3
 * @help 1.) https://forum.nette.org/cs/28370-data-z-post-request-body-reactjs-appka-se-po-ceste-do-php-ztrati
 * @help 2.) https://www.php.net/manual/en/function.checkdnsrr.php#48157
 */
class SignPresenter extends BasePresenter
{

	// -- DB
	/** @var DbTable\User_main @inject */
	public $user_main;

	/** Akcia pre prihlásenie */
	/*public function actionIn(): void
	{
		$_post = json_decode(file_get_contents("php://input"), true); // @help 1.)
		$email = isset($_post['email']) ? $_post['email'] : $this->pok_log["email"];
		$password = isset($_post['password']) ?	$_post['password'] : $this->pok_log["password"];

		try {
			$this->user->login($email, $password);

			$privateKey = openssl_pkey_get_private(
				file_get_contents(__DIR__ . '/../../ssl/private_key.pem'),
				$this->config->getPassPhase()
			);

			$user_data = $this->user_main->getUser(
				$this->user->getId(),
				$this->user,
				$this->template->baseUrl,
				true
			);
			// Payload data you want to include in the token
			$payload = [
				'user_id' => $user_data['id'],
				'email' => $user_data['email'],
				'exp' => time() + 7200, // Token expiration time (2 hour)
			];

			// Generate JWT token with private key
			$jwt = JWT::encode($payload, $privateKey, 'RS256');

			$httpResponse = $this->getHttpResponse();
			$httpResponse->addHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
			$httpResponse->addHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS, DELETE, PUT');
			//$httpResponse->addHeader('Access-Control-Allow-Headers', 'DNT,User-Agent,X-Requested-With,If-Modified-Since,Cache-Control,Content-Type,Range,Authorization');
			//$httpResponse->addHeader("Access-Control-Allow-Headers", "Origin, X-Requested-With, Content-Type, Accept");
			$httpResponse->addHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

			$this->sendJson([
				'token' => $jwt,
				'user_data' => $user_data,
			]);
		} catch (Nette\Security\AuthenticationException $e) {
			$this->sendJson(['error' => 'Uživateľské meno alebo heslo je nesprávne!!!']);
		}
	}*/


	/** @var Nette\Caching\Storage @inject */
	public $cacheStorage;

	/** OPRAVA 2026-11-23: max. počet neúspešných prihlásení z jednej IP za 15 minút (ochrana pred brute-force) */
	private const MAX_FAILED_LOGINS = 5;

	public function actionIn(): void
	{
		// OPRAVA 2026-11-23: bezpečné načítanie JSON, obmedzenie počtu neúspešných pokusov o prihlásenie
		$_post = $this->getJsonInput(); // @help 1.)
		$cache = new Nette\Caching\Cache($this->cacheStorage, 'api-sign-in');
		$ip_key = 'fail_' . md5((string) $this->getHttpRequest()->getRemoteAddress());
		$failed = (int) $cache->load($ip_key);
		if ($failed >= self::MAX_FAILED_LOGINS) {
			$this->sendJson(['status' => 429, 'error' => 'Príliš veľa neúspešných pokusov o prihlásenie. Skúste to znovu o 15 minút.']);
		}

		try {
			/*if (!Validators::isEmail($_post['email'])) { 
				throw new Nette\InvalidArgumentException;
			}*/

			// Kontroly. Pri chybe vyhadzuje výnimku: Nette\Utils\AssertionException
			Validators::assert($_post['email'] ?? null, 'email', 'Nesprávny tvar emailu'); // Kontrola, či bol zadaný email v správnom tvare

			/*if (!checkdnsrr(array_pop(explode("@", $_post['email'])), "MX")) { // @help 2.)
				throw new Nette\Utils\AssertionException('Daná doména pre email neexzistuje!');					// Kontrola, či daná doména existuje
			}*/

			Validators::assert($_post['password'] ?? null, 'string:3..', 'Heslo musí mať aspoň 3 znaky!'); // Kontrola, či heslo má aspoň 3 znaky

			$this->user->login($_post['email'], $_post['password']);
			$cache->remove($ip_key);

			$message = "Užívateľ: '" . $this->user->getIdentity()->name . "' sa prihlásil";
			$this->sendAdminMailSafe("Prihlásenie", $message); // OPRAVA 2026-11-23: zlyhanie mailu nezhodí prihlásenie

			$this->getActualUserInfo();
		} catch (Nette\Security\AuthenticationException $e) {
			// OPRAVA 2026-11-23: neúspešný pokus sa zaráta a zaloguje (predtým email adminovi pri každom pokuse)
			$cache->save($ip_key, $failed + 1, [Nette\Caching\Cache::Expire => '15 minutes']);
			$message = "Pokus o prihlásenie z emailu: '" . $_post['email'] . "' sa nepodaril z dôvodu: " . $e->getMessage();
			\Tracy\Debugger::log($message . " IP: " . $this->getHttpRequest()->getRemoteAddress(), 'api-access');
			$this->sendJson(['status' => 500, 'error' => 'Uživateľské meno alebo heslo je nesprávne!!!']);
		} catch (Nette\Utils\AssertionException $e) {
			$this->sendJson(['status' => 500, 'error' => 'Zadajte hodnoty v správnom tvare!!!']);
		}
	}

	public function actionOut(): void
	{
		$this->user->logout(true);
		$this->getActualUserInfo(true);
	}
}
