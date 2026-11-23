<?php

namespace App\ApiModule\Presenters;

use DbTable;
use Nette;
use Nette\Utils\Random;
use Nette\Utils\Validators;
use PeterVojtech\Email;

/**
 * Prezenter pre pristup k api užívateľa.
 * Posledna zmena(last change): 23.11.2026
 *
 * Modul: API
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2026 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.0.6
 */
class UserPresenter extends BasePresenter
{

	// -- DB
	/** @var DbTable\User_prihlasenie @inject */
	public $user_prihlasenie;
	/** @var DbTable\User_main @inject */
	public $user_main;
	/** @var DbTable\User_profiles @inject */
	public $user_profiles;

	/** @var Email\EmailControl @inject */
	public $myMailer;

	/** @var Nette\Security\Passwords */
	private $passwords;

	public function __construct(array $parameters, Nette\Security\Passwords $passwords)
	{
		// Nastavenie z config-u
		$this->nastavenie = $parameters;
		$this->passwords = $passwords;
	}

	/**
	 * Vráti posledné prihlásenia
	 * @param int $count Počet zobrazených prihlásení */
	public function actionGetLastLogin(int $count = 25): void
	{
		$this->sendJson($this->user_prihlasenie->getLastLogin($count, true));
	}

	/**
	 * Vymaže všetky záznamy o prihlásení z DB tab. user_prihlasenie
	 * Ak vracia 0 tak OK */
	public function actionDeleteAllLogin(): void
	{
		$this->sendJson(['result' => $this->user_prihlasenie->delAll()]);
	}

	/**
	 * Funkcia pre formulár na zostavenie zoznamu všetkých užívateľov
	 * Vráti pole uzivatelov vo formate: id => "meno priezvisko"
	 * @param int id Minimálna úroveň registrácie */
	public function actionUserChangeFormUsers(int $id = 5): void
	{
		$this->sendJson($this->user_main->uzivateliaForm(1, $id));
	}

	public function actionGetActualUserInfo(): void
	{
		$this->getActualUserInfo();
	}

	public function actionGetActualUserProfile(): void
	{
		// OPRAVA 2026-11-23: pre neprihláseného bol getIdentity() null -> fatal error
		if (!$this->user->isLoggedIn()) {
			$this->sendJson(['status' => 401, 'error' => 'Neprihlásený užívateľ']);
		}
		$this->sendJson($this->user_profiles->getProfile((int)$this->user->getIdentity()->id_user_profiles));
	}

	/**
	 * Otestuje či je užívateľ prihlásený a či má oprávnenie na požadovanú operáciu
	 * $_post = ['resource', 'action'] */
	public function actionIsAllowed(int $id): void
	{
		// OPRAVA 2026-11-23: bezpečné načítanie JSON a ACL kontrola bez výnimky pre neexistujúci zdroj
		$_post = $this->getJsonInput();

		$allowed = $this->user->isLoggedIn()	// Kontrola prihlásenia
			&& $this->user->getId() == $id			// Kontrola užívateľovho id
			&& isset($_post['resource'])
			&& $this->isAllowedSafe((string)$_post['resource'], isset($_post['action']) ? (string)$_post['action'] : null) ? 1 : 0; // Kontrola oprávnenia

		$this->sendJson(['result' => $allowed]);
	}

	/** Vráti údaje o užívateľovi bez hesla */
	public function actionGetUserInfo(int $id): void
	{
		// OPRAVA 2026-11-23: getUserForApi() už nevracia citlivé stĺpce (new_password_key, last_ip, ...)
		$this->sendJson($this->user_main->getUserForApi($id));
	}

	public function actionTestUserEmail(): void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON

		$this->sendJson(['status' => $this->user_main->testEmail((string)($_post['email'] ?? '')) ? 200 : 404]);
	}

	public function actionForgottenPassword() : void
	{
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$email = (string)($_post['email'] ?? '');

		if (!$this->user_main->testEmail($email)) {
			// OPRAVA 2026-11-23: namiesto emailu adminovi len log (ochrana pred zahltením schránky)
			\Tracy\Debugger::log("Pokus o obnovu hesla na neexistujúcom maily: '" . $email . "'.", 'api-access');
			$out = ['status' => '404', 'message'=>"Email not found!"];
		} else {
			$user_info = $this->user_main->findOneBy(['email' => $email]);

			$new_password_key = Random::generate(25);
			$params = [
				"site_name" => $this->nazov_stranky,
				"nadpis"    => sprintf($this->texty_presentera->translate('email_reset_nadpis'), $this->nazov_stranky),
				"email_reset_txt" => $this->texty_presentera->translate('email_reset_txt'),
				"email_nefunkcny_odkaz" => $this->texty_presentera->translate('email_nefunkcny_odkaz'),
				"email_pozdrav" => $this->texty_presentera->translate('email_pozdrav'),
				"nazov"     => $this->texty_presentera->translate('forgot_pass'),
				"odkaz"     => $this->link("//:Front:User:resetPassword", $user_info->id, $new_password_key),
				"basePath"	=> $this->template->basePath,
			];
			try {
				$this->myMailer->sendMail(1, $user_info->email, $this->texty_presentera->translate('forgot_pass'), null, $params, __DIR__ . '/../templates/emails/forgot_password.latte');
				$user_info->update([
					'new_password_key' => $new_password_key,
					'new_password_requested' => date("Y-m-d H:i:s", Time())
				]);
				$this->sendAdminMailSafe("Zabudnuté heslo", "Požiadavka na zabudnuté heslo užívateľa:" . $user_info->name);
				// OPRAVA 2026-11-23: z odpovede odstránené 'params' – obsahovali odkaz s kľúčom na reset hesla!
				$out = [
					'status' 	=> '200',
					'message'	=> $this->texty_presentera->translate('forgot_pass_email_ok'),
				];
			} catch (Email\SendException $e) {
				$out = ['status' => '404', 'message'=>$this->texty_presentera->translate('send_email_err')];
			}
		}

		$this->sendJson($out);
	}

	public function actionRegistration() {
		$_post = $this->getJsonInput(); // OPRAVA 2026-11-23: bezpečné načítanie JSON
		$email = (string)($_post['email'] ?? '');
		$name = trim((string)($_post['name'] ?? ''));
		$password = (string)($_post['password'] ?? '');

		// OPRAVA 2026-11-23: validácia vstupov (predtým žiadna – prázdne heslo, neplatný email, ...)
		if (!Validators::isEmail($email) || mb_strlen($name) < 2 || strlen($password) < 5) {
			$this->sendJson(['status' => '400', 'message' => 'Zadajte platný email, meno (min. 2 znaky) a heslo (min. 5 znakov)!']);
		}

		$new_password_key = Random::generate(25);
		// OPRAVA 2026-11-23: $out je vždy definované
		$out = ['status' => '500', 'message' => $this->texty_presentera->translate('register_save_err')];
		if ($this->user_main->testEmail($email)) {
			\Tracy\Debugger::log("Pokus o registráciu na existujúci mail: '" . $email . "'.", 'api-access');
			$out = ['status' => '404', 'message'=>"Email found!"];
		} else {
			// OPRAVA 2026-11-23: '$values->pohl' – premenná $values neexistovala
			$pohl = isset($_post['pohl']) && in_array($_post['pohl'], ['M', 'Z'], true) ? $_post['pohl'] : 'Z';
			if (($uloz_user_profiles = $this->user_profiles->uloz(['pohl' => $pohl])) !== FALSE) { //Ulozenie v poriadku
				$user_reg = $this->user_main->uloz([
					'id_user_profiles' => $uloz_user_profiles['id'],
					'name'      => $name,
					'password'  => $this->passwords->hash($password),
					'email'     => $email,
					'activated' => 0,
					'created'   => date("Y-m-d H:i:s", Time()),
				]);

				$params = [
					"site_name" => $this->nazov_stranky,
					"nadpis"    => sprintf($this->texty_presentera->translate('email_activate_nadpis'),$this->nazov_stranky),
					"email_activate_txt" 		=> $this->texty_presentera->translate('email_activate_txt'),
					"email_nefunkcny_odkaz" => $this->texty_presentera->translate('email_nefunkcny_odkaz'),
					"email_pozdrav" => $this->texty_presentera->translate('email_pozdrav'),
					"nazov"     => $this->texty_presentera->translate('register_aktivacia'),
					"odkaz" 		=> $this->link("//:Front:User:activateUser", $user_reg->id, $new_password_key),
					"basePath"	=> $this->template->basePath,
					"podpis"		=> "echo-msz.eu",
					"logo"			=> $this->template->basePath . "/www/images/logo_CC.png"
				];
				try {
					$this->myMailer->sendMail(
						1,
						$user_reg->email,
						$this->texty_presentera->translate('register_aktivacia'),
						null,
						$params, __DIR__ . '/../templates/emails/email_activate.latte'
					);
					$user_reg->update([
						'new_password_key' => $new_password_key,
						'new_password_requested' => date("Y-m-d H:i:s", Time())
					]);
					$this->sendAdminMailSafe("Registrácia užívateľa", "Požiadavka na registráciu užívateľa:" . $user_reg->name);
					// OPRAVA 2026-11-23: z odpovede odstránené 'params' – obsahovali aktivačný odkaz s kľúčom
					$out = [
						'status' 	=> '200',
						'message'	=>$this->texty_presentera->translate('register_email_ok'),
					];
				} catch (Email\SendException $e) {
					$out = ['status' => '404', 'message'=>$this->texty_presentera->translate('send_email_err')];
				}
			}
		}

		$this->sendJson($out);
	}

	/**
	 * Akcia pre reset hesla pri zabudnutom hesle.
	 * OPRAVA 2026-11-23: Pôvodná akcia bola skopírovaná z Front modulu (volala neexistujúce flashRedirect()
	 * a komponent resetPasswordForm). Teraz prijíma JSON {id, new_password_key, password, passwordConfirmation},
	 * overí kľúč (hash_equals + platnosť 1 deň) a nastaví nové heslo. */
	public function actionResetPassword(): void {
		$_post = $this->getJsonInput();
		$id = (int)($_post['id'] ?? 0);
		$key = (string)($_post['new_password_key'] ?? '');
		$password = (string)($_post['password'] ?? '');

		if (strlen($password) < 5 || $password !== (string)($_post['passwordConfirmation'] ?? '')) {
			$this->sendJson(['status' => '400', 'message' => ['error' => 'Heslo musí mať aspoň 5 znakov a heslá sa musia zhodovať!']]);
		}
		$user_main_data = $this->user_main->verifyPasswordKey($id, $key);
		if ($user_main_data === null) {
			$this->sendJson(['status' => '404', 'message' => ['error' => $this->texty_presentera->translate('reset_pass_err2')]]);
		}
		$user_main_data->update([
			'password' => $this->passwords->hash($password),
			'new_password_key' => NULL,
			'new_password_requested' => NULL
		]);
		$this->sendJson(['status' => 200, 'message' => $this->texty_presentera->translate('reset_pass_ok')]);
	}

	/**
	 * Overí kľúč na reset hesla.
	 * OPRAVA 2026-11-23: predtým vracal všetky údaje o užívateľovi (vrátane new_password_key) aj pri nesprávnom kľúči.
	 * Teraz vráti len stav a pri správnom kľúči meno a email. */
	public function actionGetUserNpk(int $id, string $new_password_key): void
	{
		$user_main_data = $this->user_main->verifyPasswordKey($id, $new_password_key);
		$this->sendJson($user_main_data !== null
			? ['status' => '200', 'params' => ['id' => $user_main_data->id, 'name' => $user_main_data->name, 'email' => $user_main_data->email]]
			: ['status' => '404']
		);
	}
}
