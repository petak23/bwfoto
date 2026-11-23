<?php
// OPRAVA 2026-11-23: konce riadkov prevedené z CR (starý Mac formát) na LF
namespace DbTable;
/**
 * Model, ktory sa stara o tabulku news
 * 
 * Posledna zmena 06.06.2017
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2017 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.0.0
 */
class News extends Table {
  /** @var string */
  protected $tableName = 'news';
}