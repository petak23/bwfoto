<?php

namespace App\FrontModule\Presenters;

use DbTable;
use Exception; // OPRAVA 2026-11-23: bez importu catch (Exception) chytal neexistujúcu App\FrontModule\Presenters\Exception
use Language_support;
use Latte;
use Nette\Application\UI\Form;
use Nette\Mail\Message;
use Nette\Mail\SendmailMailer;
use Nette\Security\Passwords;
use Nette\Utils\Random;

/**
 * Prezenter pre spravu uzivatela po prihlásení.
 * (c) Ing. Peter VOJTECH ml.
 * Posledna zmena(last change): 11.03.2024
 *
 *	Modul: FRONT
 *
 * @author Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2024 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version 1.2.3
 */
class UserLogPresenter extends BasePresenter
{

  // -- DB
  /** @var DbTable\User_main @inject */
  public $user_main;
  /** @var DbTable\User_profiles @inject */
  public $user_profiles;

  /** @var \Nette\Database\Table\ActiveRow|FALSE */
  private $uzivatel;
  /** @var Passwords */
  private $passwords;

  // -- Forms
  /** @var \App\FrontModule\Forms\UserLog\UserEditFormFactory @inject*/
  public $userEditFormFactory;

  public function __construct($parameters, Passwords $passwords)
  {
    parent::__construct($parameters);
    $this->passwords = $passwords;
  }

  protected function startup()
  {
    parent::startup();
    if ($this->action != 'activateNewEmail') {
      if (!$this->user->isLoggedIn()) { //Neprihlaseneho presmeruj
        $this->flashRedirect(['User:', ['backlink' => $this->storeRequest()]], $this->texty_presentera->translate('base_nie_je_opravnenie1') . '<br/>' . $this->texty_presentera->translate('base_prihlaste_sa'), 'danger,n');
      }
    }
    //Najdem aktualne prihlaseneho clena
    // OPRAVA 2026-11-23: pre akciu activateNewEmail môže byť užívateľ neprihlásený -> getIdentity() je null
    $this->uzivatel = $this->user->isLoggedIn() ? $this->user_main->find($this->user->getId()) : null;
    if ($this->action != 'activateNewEmail' && $this->uzivatel === null) {
      $this->user->logout(true);
      $this->flashRedirect('User:', $this->texty_presentera->translate('base_nie_je_opravnenie1'), 'danger');
    }
  }

  public function actionDefault()
  {
    $this["userEditForm"]->setDefaults($this->uzivatel);
    // OPRAVA 2026-11-23: relácia sa volá user_profiles (predtým user_profile -> chyba); null-safe;
    // 'avatar' je upload pole – predvolená hodnota sa mu nenastavuje
    $this["userEditForm"]->setDefaults([
      'news'  => $this->uzivatel->user_profiles?->news,
      'pohl'  => $this->uzivatel->user_profiles?->pohl
    ]);
  }

  public function renderDefault()
  {
    $this->template->uzivatel = $this->uzivatel;
    $this->template->zdroj_na_zmazanie = $this->texty_presentera->translate('delete_user_user');
    $this->template->user_view_fields = $this->nastavenie['user_view_fields'];
    $this->template->setTranslator($this->texty_presentera);
  }

  /**
   * Edit user form component factory. */
  protected function createComponentUserEditForm(): Form
  {
    $form = $this->userEditFormFactory->create(
      $this->template->basePath,
      $this->language
    );
    $form['uloz']->onClick[] = function ($form) {
      $this->flashOut(!count($form->errors), 'UserLog:', $this->texty_presentera->translate('user_edit_save_ok'), $this->texty_presentera->translate('user_edit_save_err'));
    };
    $form['cancel']->onClick[] = function () {
      $this->redirect('UserLog:');
    };
    $form = $this->_vzhladForm($form);
    $renderer = $form->getRenderer();
    $renderer->wrappers['pair']['container'] = 'div class="form-group1 row"';
    $renderer->wrappers['label']['container'] = 'div class="col-12 col-md-4 control-label"';
    $renderer->wrappers['control']['container'] = 'div class="col-12 col-md-8 control-field"';
    return $form;
  }

  public function actionMailChange()
  {
    $this->template->h2 = sprintf($this->texty_presentera->translate('mail_change_h2'), $this->uzivatel->name);
    $this->template->email = sprintf($this->texty_presentera->translate('mail_change_txt'), $this->uzivatel->email);
  }

  /**
   * Mail change component factory. */
  protected function createComponentMailChangeForm(): Form
  {
    $form = new Form();
    $form->addProtection();
    $form->setTranslator($this->texty_presentera);
    $form->addHidden('id', $this->uzivatel->id);
    $form->addPassword('heslo', 'MailChangeForm_heslo', 50, 80)
      ->setRequired('MailChangeForm_heslo_sr');
    $form->addText('email', 'MailChangeForm_new_email', 50, 80)
      ->addRule(Form::EMAIL, 'MailChangeForm_new_email_ar')
      ->setRequired('MailChangeForm_new_email_sr');
    $form->addSubmit('uloz', 'base_save')
      ->setHtmlAttribute('class', 'btn btn-success')
      ->onClick[] = [$this, 'userMailChangeFormSubmitted'];
    $form->addSubmit('cancel', 'Cancel')
      ->setHtmlAttribute('class', 'btn btn-default')
      ->setValidationScope([])
      ->onClick[] = function () {
      $this->redirect('UserLog:');
    };
    return $this->_vzhladForm($form);
  }

  public function userMailChangeFormSubmitted($button)
  {
    $values = $button->getForm()->getValues();   //Nacitanie hodnot formulara
    if (!$this->passwords->verify($values->heslo, $this->uzivatel->password)) {
      $this->flashRedirect('this', $this->texty_presentera->translate('pass_incorect'), 'danger');
    }
    // Over, ci dany email uz existuje. Ak ano konaj.
    if ($this->user_main->testEmail($values->email)) {
      $this->flashMessage(sprintf($this->texty_presentera->translate('mail_change_email_duble'), $values->email), 'danger');
      return;
    }
    //Vygeneruj kluc pre zmenu e-mailu
    $email_key = Random::generate(25); //$this->hasser->HashPassword($values->email.date("Y-m-d H:i:s", Time()));
    $uzivatel = $this->user_main->find(1); //Najdenie odosielatela emailu
    $from_email = $uzivatel?->email ?? $this->nastavenie['admin_email']; // OPRAVA 2026-11-23: null-safe odosielateľ
    $templ = new Latte\Engine;
    $params = [
      "site_name" => $this->nazov_stranky,
      "nadpis"    => sprintf($this->texty_presentera->translate('email_change_mail_nadpis'), $this->nazov_stranky),
      "email_change_mail_txt" => sprintf($this->texty_presentera->translate('email_change_mail_txt'), $this->nazov_stranky),
      "email_change_mail_txt1" => $this->texty_presentera->translate('email_change_mail_txt1'),
      "email_nefunkcny_odkaz" => $this->texty_presentera->translate('email_nefunkcny_odkaz'),
      "email_pozdrav" => $this->texty_presentera->translate('email_pozdrav'),
      "nazov"     => $this->texty_presentera->translate('mail_change'),
      "odkaz"     => 'http://' . $this->nazov_stranky . $this->link("UserLog:activateNewEmail", $this->uzivatel->id, $email_key),
    ];
    $mail = new Message;
    $mail->setFrom($this->nazov_stranky . ' <' . $from_email . '>')
      ->addTo($values->email)
      ->setSubject($this->texty_presentera->translate('mail_change'))
      ->setHtmlBody($templ->renderToString(__DIR__ . '/../templates/UserLog/email_change-html.latte', $params));
    try {
      $sendmail = new SendmailMailer;
      $sendmail->send($mail);
      $this->uzivatel->update(['new_email' => $values->email, 'new_email_key' => $email_key]);
      $this->flashRedirect('UserLog:', $this->texty_presentera->translate('mail_change_send_ok'), 'success');
    } catch (Exception $e) {
      $this->flashMessage($this->texty_presentera->translate('mail_change_send_err') . $e->getMessage(), 'danger');
    }
  }

  // OPRAVA 2026-11-23: typy parametrov, kontrola null, porovnanie kľúča cez hash_equals() (predtým '==' a "" == NULL bolo true)
  public function actionActivateNewEmail(int $id, string $new_email_key)
  {
    $user_main_data = $this->user_main->find($id);
    if ($user_main_data !== null && strlen($new_email_key) && $user_main_data->new_email_key !== null
        && $user_main_data->new_email !== null && hash_equals((string)$user_main_data->new_email_key, $new_email_key)) { //Aktivacia prebeha v poriadku
      try {
        $this->user_main->uloz([
          'email' => $user_main_data->new_email,
          'new_email' => NULL,
          'new_email_key' => NULL
        ], $user_main_data->id);
        $this->flashMessage($this->texty_presentera->translate('activate_mail_ok') . ($this->user->isLoggedIn() ? '' : $this->texty_presentera->translate('activate_mail_login')), 'success');
      } catch (Exception $e) {
        $this->flashMessage($this->texty_presentera->translate('activate_mail_err') . $e->getMessage(), 'danger,n');
      }
    } else {
      $this->flashMessage($this->texty_presentera->translate('activate_mail_err1'), 'danger');
    }   //Neuspesna aktivacia
    $this->redirect('Homepage:');
  }

  public function actionPasswordChange()
  {
    $this->template->h2 = sprintf($this->texty_presentera->translate('pass_change_h2'), $this->uzivatel->name);
  }

  /**
   * Password change form component factory. */
  protected function createComponentPasswordChangeForm(): Form
  {
    $form = new Form();
    $form->addProtection();
    $form->setTranslator($this->texty_presentera);
    $form->addHidden('id', $this->uzivatel->id);
    $form->addPassword('heslo', 'PasswordChangeForm_heslo', 50, 80)
      ->setRequired('PasswordChangeForm_heslo_sr');
    $form->addPassword('new_heslo', 'PasswordChangeForm_new_heslo', 50, 80)
      ->addRule(Form::MIN_LENGTH, 'PasswordChangeForm_new_heslo_ar', 3)
      ->setRequired('PasswordChangeForm_new_heslo_sr');
    $form->addPassword('new_heslo2', 'PasswordChangeForm_new_heslo2', 50, 80)
      ->addRule(Form::EQUAL, 'PasswordChangeForm_new_heslo2_ar', $form['new_heslo'])
      ->setRequired('PasswordChangeForm_new_heslo2_sr')
      ->setOmitted(); // https://doc.nette.org/cs/3.1/form-presenter#toc-validacni-pravidla;
    $form->addSubmit('uloz', 'base_save')
      ->setHtmlAttribute('class', 'btn btn-success')
      ->onClick[] = [$this, 'userPasswordChangeFormSubmitted'];
    $form->addSubmit('cancel', 'Cancel')
      ->setHtmlAttribute('class', 'btn btn-default')
      ->setValidationScope([])
      ->onClick[] = function () {
      $this->redirect('UserLog:');
    };
    return $this->_vzhladForm($form);
  }

  public function userPasswordChangeFormSubmitted(Form $form, $values)
  {
    if (!$this->passwords->verify($values->heslo, $this->uzivatel->password)) {
      $this->flashRedirect('this', $this->texty_presentera->translate('pass_incorect'), 'danger');
    }
    //Vygeneruj kluc pre zmenu hesla
    $new_password = $this->passwords->hash($values->new_heslo);
    unset($values->new_heslo);
    try {
      $this->uzivatel->update(['password' => $new_password]);
      $this->flashMessage($this->texty_presentera->translate('pass_change_ok'), 'success');
    } catch (Exception $e) {
      $this->flashMessage($this->texty_presentera->translate('pass_change_err') . $e->getMessage(), 'danger,n');
    }
    $this->redirect('UserLog:');
  }

  /*********** signal processing ***********/
  /**
   * OPRAVA 2026-11-23: ConfirmationDialog volá handler s jedným poľom parametrov (predtým ($id, $nazov) -> ArgumentCountError).
   * Zmazať sa dá len vlastný účet (predtým IDOR – ľubovoľné id), $this->context v Nette 3 neexistuje,
   * profil sa hľadá cez user_main.id_user_profiles (user_profiles nemá stĺpec id_user_main)
   * a user_main sa už neopravuje podľa id profilu. */
  function confirmedDelete(array $params)
  {
    if (!$this->nastavenie['user_view_fields']['delete']) {
      $this->flashRedirect("User:", $this->texty_presentera->translate('base_nie_je_opravnenie1'), "danger");
      return;
    }
    $id = (int)($params['id'] ?? 0);
    $nazov = (string)($params['nazov'] ?? '');
    if ($this->uzivatel === null || $id !== (int)$this->uzivatel->id) {
      $this->flashRedirect("UserLog:", $this->texty_presentera->translate('base_nie_je_opravnenie1'), "danger");
      return;
    }
    $path = $this->nastavenie['wwwDir'] . "/" . $this->nastavenie['dir_to_user'] . $id;
    if (is_dir($path)) { //Vymazanie adresaru s avatarom
      foreach (glob("$path/*.{jpg,jpeg,gif,png}", GLOB_BRACE) as $file) {
        @unlink($file);
      }
      @rmdir($path);
    }
    $uzivatel_id_up = $this->uzivatel->id_user_profiles;
    try {
      $this->getUser()->logout(TRUE);
      $this->connection_cleanup($id);
      $this->user_main->zmaz($id);
      if ($uzivatel_id_up !== null) {
        $this->user_profiles->zmaz($uzivatel_id_up);
      }
      $this->flashMessage(sprintf($this->texty_presentera->translate('delete_user_ok'), $nazov), 'success');
    } catch (Exception $e) {
      $this->flashMessage($this->texty_presentera->translate('delete_user_err') . $e->getMessage(), 'danger');
    }
    if (!$this->isAjax()) {
      $this->redirect('User:');
    }
  }

  /** OPRAVA 2026-11-23: odstránenie záznamov viazaných na užívateľa pred jeho zmazaním */
  private function connection_cleanup(int $id_user_main): void
  {
    $this->user_profiles->delUser($id_user_main);
  }
}
