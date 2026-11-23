<?php

namespace DbTable;

use Nette;

/**
 * Model starajuci sa o tabulku user_permission
 * 
 * Posledna zmena 18.12.2023
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2023 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.0.0
 */
class User_permission extends Table
{
	/** @var string */
	protected $tableName = 'user_permission';

	/** 
	 * Hlada urovne registracie uzivatela v rozsahu od do */
	public function getAllowedPermission(int $id_user_roles = 0, bool $return_as_array = false): Nette\Database\Table\Selection|array
	{
		//dump($id_user_roles);
		$out = $this->findBy(['id_user_roles <= ' . $id_user_roles]);
		if ($return_as_array) {
			$_tmp = [];
			foreach ($out as $p) {
				//dump($p);
				// OPRAVA 2026-11-23: $ov = null (predtým 0 -> záznam na indexe 0 sa nikdy nenahradil, vznikali duplicity)
				$ov = null;
				foreach ($_tmp as $k => $v) {
					if ($v['resource'] == $p->user_resource->name && $v['id_user_roles'] < $p->id_user_roles)
						$ov = $k;
				}
				if ($ov !== null) {
					$_tmp[$ov] = [
						'resource' => $p->user_resource->name,
						'action' => $p->actions != null ? explode(",", $p->actions) : null,
						'id_user_roles' => $p->id_user_roles,
					];
				} else {
					$_tmp[] = [
						'resource' => $p->user_resource->name,
						'action' => $p->actions != null ? explode(",", $p->actions) : null,
						'id_user_roles' => $p->id_user_roles,
					];
				}
			}
			$out = $_tmp;
		}
		//dumpe($out);
		return $out;
	}

	// OPRAVA 2026-11-23: odstránené vsetky_urovne_array() a urovneReg() – boli skopírované z User_roles,
	// tabuľka user_permission nemá stĺpec 'role' a metóda hladaj_urovne() tu neexistuje. Používajte DbTable\User_roles.
}
