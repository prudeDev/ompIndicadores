<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresSchemaMigration.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresSchemaMigration
 * @ingroup plugins_generic_indicadores
 *
 * @brief Tables of the plugin:
 *        indicadores_clics           clicks to remote PDFs (publication
 *                                    formats with a remote URL)
 *        indicadores_sushi_clientes  libraries allowed to harvest SUSHI
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Capsule\Manager as Capsule;

class IndicadoresSchemaMigration extends Migration {

	/** @var bool tables checked in this request */
	protected static $ensured = false;

	public function up() {
		if (!Capsule::schema()->hasTable('indicadores_clics')) {
			Capsule::schema()->create('indicadores_clics', function (Blueprint $table) {
				$table->bigIncrements('clic_id');
				$table->bigInteger('context_id');
				$table->bigInteger('submission_id');
				$table->bigInteger('publication_format_id');
				$table->dateTime('date_clicked');
				$table->string('month', 6);
				// sha256 of ip + user agent + format: no personal data is kept
				$table->string('session_hash', 64);
				$table->string('country_id', 2)->nullable();
				$table->boolean('is_robot')->default(false);
				$table->boolean('is_double')->default(false);
				$table->index(array('context_id', 'month'), 'indicadores_clics_context_month');
				$table->index(array('submission_id', 'month'), 'indicadores_clics_submission_month');
				$table->index(array('session_hash', 'date_clicked'), 'indicadores_clics_session');
			});
		}
		if (!Capsule::schema()->hasTable('indicadores_sushi_clientes')) {
			Capsule::schema()->create('indicadores_sushi_clientes', function (Blueprint $table) {
				$table->bigIncrements('cliente_id');
				$table->bigInteger('context_id');
				$table->string('name', 255);
				$table->string('customer_id', 64);
				// sha256 of the key: the key itself is shown only once
				$table->string('api_key_hash', 64);
				$table->boolean('enabled')->default(true);
				$table->dateTime('date_created');
				$table->dateTime('date_last_used')->nullable();
				$table->unique(array('context_id', 'customer_id'), 'indicadores_sushi_clientes_customer');
			});
		}
	}

	public function down() {
		Capsule::schema()->dropIfExists('indicadores_clics');
		Capsule::schema()->dropIfExists('indicadores_sushi_clientes');
	}

	/**
	 * Create the tables if they are missing (plugin copied without running
	 * the upgrade). Cheap: checks once per request.
	 */
	public static function ensure() {
		if (self::$ensured) {
			return;
		}
		self::$ensured = true;
		if (!Capsule::schema()->hasTable('indicadores_clics') || !Capsule::schema()->hasTable('indicadores_sushi_clientes')) {
			(new self())->up();
		}
	}
}
