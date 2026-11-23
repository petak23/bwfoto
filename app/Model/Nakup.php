<?php

namespace DbTable;

use Nette\Database;
use Nette\Utils\Json;

/**
 * Model, ktory sa stara o tabulku nakup
 * 
 * Posledna zmena 11.03.2025
 * 
 * @author     Ing. Peter VOJTECH ml. <petak23@gmail.com>
 * @copyright  Copyright (c) 2012 - 2025 Ing. Peter VOJTECH ml.
 * @license
 * @link       http://petak23.echo-msz.eu
 * @version    1.0.3
 */
class Nakup extends Table
{
	/** @var string */
	protected $tableName = 'nakup';

	/** @var Database\Table\Selection */
	protected $nakup_status;

	public function __construct(
		Database\Explorer $db
	) {
		parent::__construct($db);
		$this->nakup_status = $this->connection->table("nakup_status");
	}

	public function add(int $id_user_main, array $data): Database\Table\ActiveRow
	{
		$firstOfThisMonth = strtotime(date('Y-m') . '-01 00:00:00');
		$c = count($this->findAll()->where('created >= ?', date("Y-m-d H:i:s", $firstOfThisMonth)));

		return $this->pridaj(
			[
				'id_user_main' => $id_user_main,
				'shipping' => Json::encode($data['shipping']),
				'products' => Json::encode($data['product']),
				'created' => date("Y-m-d H:i:s", time()),
				'price' => (float)$data['final_price'], // OPRAVA 2026-11-23: final_price je prepočítaná na serveri v Api ProductsPresenter::actionNakup()
				'code'	=> date("Ym", time()) . ($c + 1),
			]
		);
	}

	public function getLast(int $pocet = 10): array
	{
		// OPRAVA 2026-11-23: parameter $pocet sa ignoroval (natvrdo 10)
		$o = $this->findAll()->order("created DESC")->limit($pocet);
		$out = [];
		foreach ($o as $v) {
			$out[] = [
				'id'	=> $v->id,
				'user_name' => $v->user_main->name,
				'email'	=> $v->user_main->email,
				// OPRAVA 2026-11-23: relácia sa volá user_profiles (predtým user_profile -> chyba)
				'user_profile'	=> [
					'phone'	=> $v->user_main->user_profiles?->phone,
					'street' => $v->user_main->user_profiles?->street,
					'town' => $v->user_main->user_profiles?->town,
					'psc' => $v->user_main->user_profiles?->psc,
					'country' => $v->user_main->user_profiles?->country,
					'adress2' => $v->user_main->user_profiles?->adress2 != null ? JSON::decode($v->user_main->user_profiles?->adress2) : null,
					'firm'	=> $v->user_main->user_profiles?->firm != null ? JSON::decode($v->user_main->user_profiles?->firm) : null,
				],
				'created'	=> $v->created->format("d.m.Y H:i:s"),
				'price'		=> $v->price,
				'code'		=> $v->code,
				'status'	=> $v->nakup_status->name,
				'shipping' => JSON::decode($v->shipping),
				'products' => JSON::decode($v->products),
				'id_nakup_status' => $v->id_nakup_status,

			];
		}
		return $out;
	}

	public function getNakupStatus(): array
	{
		return $this->nakup_status->fetchPairs("id", "name");
	}

	// OPRAVA 2026-11-23: pri neexistujúcom nákupe vráti null (predtým null->id_nakup_status)
	public function changeNakupStatus(int $id_nakup, int $change_to): ?array
	{
		$n = $this->find($id_nakup);
		if ($n === null) {
			return null;
		}
		$old_status = $n->id_nakup_status;
		$out = $this->repair($id_nakup, ["id_nakup_status" => $change_to]);
		return array_merge($out->toArray(), ['old_nakup_status' => $old_status]);
	}
}
