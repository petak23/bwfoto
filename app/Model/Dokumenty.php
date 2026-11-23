<?php

declare(strict_types=1);

namespace DbTable;

use Nette;

/**
 * Model, ktory sa stara o tabulku dokumenty
 * 
 * Posledna zmena 05.01.2023
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2023 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.1.3
 */
class Dokumenty extends Table
{
  /** @var string */
  protected $tableName = 'dokumenty';

  /** OPRAVA 2026-11-23: povolené prípony nahrávaných príloh (predtým bez obmedzenia -> dalo sa nahrať napr. .php) */
  public const ALLOWED_EXTENSIONS = [
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg',
    'pdf', 'txt', 'rtf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'csv',
    'zip', 'rar', '7z',
    'mp3', 'wav', 'ogg', 'm4a', 'mp4', 'webm', 'avi', 'mov',
  ];

  /** OPRAVA 2026-11-23: Test, či má súbor povolenú príponu */
  public static function isAllowedFile(Nette\Http\FileUpload $file): bool
  {
    $ext = strtolower(pathinfo($file->getSanitizedName(), PATHINFO_EXTENSION));
    return in_array($ext, self::ALLOWED_EXTENSIONS, true);
  }

  /** OPRAVA 2026-11-23: stĺpce, ktoré je možné meniť cez API (actionUpdate) */
  public const EDITABLE_COLUMNS = ['name', 'description', 'zobraz_v_texte', 'type'];

  /** 
   * Vracia vsetky prilohy polozky
   * @param int $id id_hlavne_menu prislusnej polozky */
  public function getPrilohy(int $id): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id])->order("pripona ASC");
  }

  /** 
   * Vracia vsetky viditelne prilohy polozky
   * @param int $id id_hlavne_menu prislusnej polozky
   * @param string $order Sposob zoradenia */
  public function getViditelnePrilohy(int $id, string $order = "pripona ASC"): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id, "zobraz_v_texte" => 1])->order($order);
  }

  /** 
   * Vracia vsetky viditelne prilohy - obrazky polozky
   * @param int $id id_hlavne_menu prislusnej polozky
   * @param string $order Sposob zoradenia */
  public function getVisibleImages(int $id, string $order = "pripona ASC"): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id, "zobraz_v_texte" => 1, "type" => 2])->order($order);
  }

  /** 
   * Vracia vsetky viditelne prilohy - video polozky
   * @param int $id id_hlavne_menu prislusnej polozky
   * @param string $order Sposob zoradenia */
  public function getVisibleVideos(int $id, string $order = "pripona ASC"): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id, "zobraz_v_texte" => 1, "type" => 3])->order($order);
  }

  /** 
   * Vracia vsetky viditelne prilohy - audio polozky
   * @param int $id id_hlavne_menu prislusnej polozky
   * @param string $order Sposob zoradenia */
  public function getVisibleAudios(int $id, string $order = "pripona ASC"): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id, "zobraz_v_texte" => 1, "type" => 4])->order($order);
  }

  /** 
   * Vracia vsetky viditelne prilohy - video polozky
   * @param int $id id_hlavne_menu prislusnej polozky
   * @param type $order Sposob zoradenia */
  public function getVisibleOther(int $id, string $order = "pripona ASC"): Nette\Database\Table\Selection
  {
    return $this->findBy(["id_hlavne_menu" => $id, "zobraz_v_texte" => 1, "type" => 1])->order($order);
  }

  /** 
   * Uloženie jednej prílohy
   * @param array $data 
   * @param mixed $id primary key */
  public function ulozPrilohu(array $data, $id): ?Nette\Database\Table\ActiveRow
  {
    $is_image = isset($data['is_image']) ? $data['is_image'] : false;
    unset($data['is_image']);
    $vysledok = $this->uloz($data, $id);
    // OPRAVA 2026-11-23: uloz() môže vrátiť aj int/bool – návratový typ je ?ActiveRow
    if (!$vysledok instanceof Nette\Database\Table\ActiveRow) {
      return null;
    }
    if ($is_image) { //Ak je to obrazok, tak prida znacku
      $vysledok = $this->repair($vysledok['id'], ['znacka' => '#I-' . $vysledok['id'] . '#']);
    }
    return $vysledok;
  }

  /**
   * Funkcia pre fotogalériu
   * @param int id Id_hlavne_menu */
  public function getForFotogalery(int $id): array
  {
    $out = [];
    foreach ($this->getViditelnePrilohy($id, "type ASC, id ASC") as $v) {
      $tf = $v->type == 1 ? $v->thumb_file : $v->main_file;
      $out[] = [
        'id' => $v->id,
        'type' => 'attachments' . $v->type,
        'name' => $v->name,
        'web_name' => $v->web_name,
        'description' => $v->description,
        'main_file' => $v->main_file, //($tf && is_file($tf)) ? $tf : '/ikonky/Free-file-icons-master/512px/'.strtolower($v->pripona).'.png',
        'thumb_file' => $v->thumb_file
      ];
    }
    return $out;
  }

  /**
   * Vráti konkrétny dokument s daným id 
   * @param int $id Id dokumentu */
  public function getDocument(int $id): array
  {
    // OPRAVA 2026-11-23: toArray() na null pri neexistujúcom dokumente
    $p = $this->find($id);
    return $p !== null ? $p->toArray() : ['error' => 'Document not found'];
  }


  /** Vráti všetky prílohy ako pole */
  public function getDocumentsArray(int $id_hlavne_menu): array
  {
    $t = $this->findBy(['id_hlavne_menu' => $id_hlavne_menu]);
    $o = [];
    foreach ($t as $p) {
      $o[] = $p->toArray();
    }
    return $o;
  }

  /**
   * Zpracovanie požiadavky na zmazanie.
   * Ak zmaže alebo neexistuje(nie je co mazat) tak true inak false
   * @param $id Id mazaného súboru. */
  public function removeFile(int $id): bool
  {
    $pr = $this->find($id);
    if ($pr !== null) {
      $o = $this->deleteFile($pr->main_file)
        ? (in_array(strtolower($pr->pripona), ['png', 'gif', 'jpg'])
          ? $this->deleteFile($pr->thumb_file) : true)
        : false;
      if ($o) {
        $pr->delete();
        return true;
      }
    }
    return false;
  }
}
