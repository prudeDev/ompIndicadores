<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresSushiClientDAO.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresSushiClientDAO
 * @ingroup plugins_generic_indicadores
 *
 * @brief Libraries allowed to harvest the SUSHI service of a press. Each one
 *        has a customer_id and an API key; only the key's hash is stored.
 */

use Illuminate\Database\Capsule\Manager as Capsule;

class IndicadoresSushiClientDAO {

	/**
	 * Add a client. The key is returned here only.
	 *
	 * @return array the client, with apiKey
	 */
	public static function create($contextId, $name, $customerId = null) {
		$customerId = $customerId ?: bin2hex(random_bytes(8));
		$apiKey = bin2hex(random_bytes(24));
		$id = Capsule::table('indicadores_sushi_clientes')->insertGetId(array(
			'context_id' => (int) $contextId,
			'name' => mb_substr(trim($name), 0, 255),
			'customer_id' => $customerId,
			'api_key_hash' => hash('sha256', $apiKey),
			'enabled' => true,
			'date_created' => Core::getCurrentDate(),
		), 'cliente_id');
		$client = self::get($id);
		$client['apiKey'] = $apiKey;
		return $client;
	}

	public static function exists($contextId, $customerId) {
		return Capsule::table('indicadores_sushi_clientes')
			->where('context_id', (int) $contextId)->where('customer_id', (string) $customerId)->exists();
	}

	public static function get($id) {
		$row = Capsule::table('indicadores_sushi_clientes')->where('cliente_id', (int) $id)->first();
		return $row ? self::toArray($row) : null;
	}

	public static function all($contextId) {
		$rows = Capsule::table('indicadores_sushi_clientes')->where('context_id', (int) $contextId)->orderBy('name')->get();
		$clients = array();
		foreach ($rows as $row) $clients[] = self::toArray($row);
		return $clients;
	}

	public static function setEnabled($id, $enabled) {
		Capsule::table('indicadores_sushi_clientes')->where('cliente_id', (int) $id)->update(array('enabled' => (bool) $enabled));
	}

	public static function delete($id) {
		Capsule::table('indicadores_sushi_clientes')->where('cliente_id', (int) $id)->delete();
	}

	/**
	 * Check a SUSHI request.
	 *
	 * @return array|string the client, or the failure: 'customer' | 'key' | 'disabled'
	 */
	public static function authenticate($contextId, $customerId, $apiKey) {
		$row = Capsule::table('indicadores_sushi_clientes')
			->where('context_id', (int) $contextId)->where('customer_id', (string) $customerId)->first();
		if (!$row) {
			return 'customer';
		}
		if (!hash_equals($row->api_key_hash, hash('sha256', (string) $apiKey))) {
			return 'key';
		}
		if (!$row->enabled) {
			return 'disabled';
		}
		Capsule::table('indicadores_sushi_clientes')->where('cliente_id', $row->cliente_id)->update(array('date_last_used' => Core::getCurrentDate()));
		return self::toArray($row);
	}

	protected static function toArray($row) {
		return array(
			'id' => (int) $row->cliente_id,
			'contextId' => (int) $row->context_id,
			'name' => $row->name,
			'customerId' => $row->customer_id,
			'enabled' => (bool) $row->enabled,
			'dateCreated' => $row->date_created,
			'dateLastUsed' => $row->date_last_used,
		);
	}
}
