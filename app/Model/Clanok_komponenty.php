<?php

namespace DbTable;

/**
 * Model, ktory sa stara o tabulku clanok_komponenty
 * 
 * Posledna zmena(last change): 05.01.2023
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2023 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.0.8
 */
class Clanok_komponenty extends Table
{
  /** @var string */
  protected $tableName = 'clanok_komponenty';

  /** Testuje, jedinecne komponenty ci su uz pridane k clanku. Ak ano vypusti
   * @param array $komponenty Pole dostupnych komponent
   * @param int $id_hlavne_menu Id clanku */
  public function testJedinecnosti(array $komponenty, int $id_hlavne_menu): array
  {
    $out = [];
    foreach ($komponenty as $k => $v) { //kontrola jedinecnych komponent. Ak uz su priradene tak sa vypustia
      if ($v["jedinecna"]) {
        // OPRAVA 2026-11-23: findOneBy() vracia null (nie FALSE) -> jedinečné komponenty sa nikdy neponúkli
        if ($this->findOneBy(["id_hlavne_menu" => $id_hlavne_menu, "spec_nazov" => $k]) === null) {
          $out[$k] = $v;
        }
      } else {
        $out[$k] = $v;
      }
    }
    return $out;
  }

  /** Vracia vsetky komponenty priradene k polozke
   * @param int $id_hlavne_menu Id prislusneho clanku
   * @param array $komponenty Info o komponentach */
  public function getKomponenty(int $id_hlavne_menu, array $komponenty): array
  {
    $out = [];
    $pom = $this->getTable()->where("id_hlavne_menu", $id_hlavne_menu);
    foreach ($pom as $value) {
      // OPRAVA 2026-11-23: komponent z DB, ktorý nie je v komponenty.neon, sa preskočí
      // (predtým Undefined array key a array_keys(null) -> TypeError)
      if (!isset($komponenty[$value->spec_nazov])) {
        continue;
      }
      $tmp_komp = [];
      $tmp_komp['nazov'] = $value->spec_nazov;
      $tmp_komp['jedinecna'] = $komponenty[$value->spec_nazov]['jedinecna'] ?? false;
      if (isset($value->parametre)) {
        $tnk = array_keys(is_array($komponenty[$value->spec_nazov]['parametre'] ?? null) ? $komponenty[$value->spec_nazov]['parametre'] : []);
        $ttk = explode(",", $value->parametre);
        // OPRAVA 2026-11-23: array_combine() pri rozdielnom počte prvkov vyhodí ValueError -> zarovnanie dĺžok
        $ttk = array_pad(array_slice($ttk, 0, count($tnk)), count($tnk), null);
        $tmp_komp['parametre'] = count($tnk) ? array_combine($tnk, $ttk) : [];
      }
      if (isset($komponenty[$value->spec_nazov]['route'])) {
        $tmp_komp['route'] = $komponenty[$value->spec_nazov]['route'];
      }
      $out[] = $tmp_komp;
    }
    return $out;
  }

  /** Vracia nazvy vsetkych komponent priradenych k polozke
   * @param int $id_hlavne_menu Id prislusneho clanku */
  public function getKomponentyName(int $id_hlavne_menu): array
  {
    $out = [];
    $pom = $this->getTable()->where("id_hlavne_menu", $id_hlavne_menu);
    foreach ($pom as $value) {
      $out[] = $value->spec_nazov;
    }
    return $out;
  }
}
