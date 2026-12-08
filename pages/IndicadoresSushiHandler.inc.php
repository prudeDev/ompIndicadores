<?php

/**
 * @file plugins/generic/indicadores/pages/IndicadoresSushiHandler.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresSushiHandler
 * @ingroup plugins_generic_indicadores
 *
 * @brief COUNTER_SUSHI API, Release 5.1, for the libraries the press allows:
 *
 *        /index.php/<press>/sushi/r51/status
 *        /index.php/<press>/sushi/r51/members?customer_id=&api_key=
 *        /index.php/<press>/sushi/r51/reports?customer_id=&api_key=
 *        /index.php/<press>/sushi/r51/reports/tr?customer_id=&api_key=&begin_date=&end_date=
 *        /index.php/<press>/sushi/r51/reports/ir?...
 *
 *        Dates are YYYY-MM or YYYY-MM-DD; `format=tsv` returns the tabular
 *        report instead of JSON.
 */

import('classes.handler.Handler');
import('plugins.generic.indicadores.classes.IndicadoresBooks');
import('plugins.generic.indicadores.classes.IndicadoresSchemaMigration');
import('plugins.generic.indicadores.classes.IndicadoresSushiClientDAO');
import('plugins.generic.indicadores.classes.counter.IndicadoresCounterReport');

class IndicadoresSushiHandler extends Handler {

	/** @var IndicadoresPlugin set by the plugin before dispatch */
	public static $plugin;

	/**
	 * Everything under /sushi/r51/.
	 */
	public function r51($args, $request) {
		$context = $request->getContext();
		if (!$context || !self::$plugin) {
			$request->getDispatcher()->handle404();
		}
		IndicadoresSchemaMigration::ensure();

		$path = strtolower(implode('/', array_map('strval', $args)));
		if ($path === 'status') {
			return $this->send(200, array(array(
				'Description' => $context->getLocalizedName() . ' COUNTER_SUSHI',
				'Service_Active' => true,
				'Registry_Record' => self::$plugin->getSetting($context->getId(), 'registryRecord') ?: null,
				'Alerts' => array(),
			)));
		}
		if (!in_array($path, array('members', 'reports', 'reports/tr', 'reports/ir'), true)) {
			return $this->exception(404, 3000, 'Report Not Supported', $path);
		}

		$customerId = (string) $request->getUserVar('customer_id');
		$apiKey = (string) $request->getUserVar('api_key');
		if ($customerId === '' || $apiKey === '') {
			return $this->exception(400, 1030, 'Insufficient Information to Process Request', 'customer_id and api_key are required');
		}
		$client = IndicadoresSushiClientDAO::authenticate($context->getId(), $customerId, $apiKey);
		if ($client === 'customer') {
			return $this->exception(403, 2010, 'Requestor is Not Authorized to Access Usage for Institution', $customerId);
		}
		if ($client === 'key') {
			return $this->exception(401, 2020, 'API Key Invalid');
		}
		if ($client === 'disabled') {
			return $this->exception(401, 2000, 'Requestor Not Authorized to Access Service');
		}

		if ($path === 'members') {
			return $this->send(200, array(array(
				'Customer_ID' => $client['customerId'],
				'Name' => $client['name'],
			)));
		}

		if ($path === 'reports') {
			$reports = array();
			foreach (IndicadoresCounterReport::REPORTS as $id => $report) {
				$reports[] = array(
					'Report_Name' => $report['name'],
					'Report_ID' => $id,
					'Release' => IndicadoresCounterReport::RELEASE,
					'Report_Description' => $id === 'TR' ? 'Usage of the books of the press' : 'Usage of the chapters of the press',
					'Path' => '/reports/' . strtolower($id),
				);
			}
			return $this->send(200, $reports);
		}

		$reportId = strtoupper(substr($path, strlen('reports/')));
		$from = self::monthOf($request->getUserVar('begin_date'));
		$to = self::monthOf($request->getUserVar('end_date'));
		if (!$from || !$to || $from > $to) {
			return $this->exception(400, 3020, 'Invalid Date Arguments', 'begin_date and end_date as YYYY-MM or YYYY-MM-DD');
		}
		$current = date('Ym');
		if ($from >= $current) {
			return $this->exception(400, 3031, 'Usage Not Ready for Requested Dates');
		}
		if ($to >= $current) {
			$to = date('Ym', strtotime(date('Y-m-01') . ' -1 month'));
		}

		$items = IndicadoresBooks::counterItems($context, $reportId, $from, $to, $request);
		$report = IndicadoresCounterReport::build($reportId, IndicadoresBooks::counterHeader($context, self::$plugin), $items, $from, $to);
		if (!$report['Report_Items']) {
			$report['Report_Header']['Exceptions'] = array(array(
				'Code' => 3030,
				'Message' => 'No Usage Available for Requested Dates',
			));
		}

		if (strtolower((string) $request->getUserVar('format')) === 'tsv') {
			header('Content-Type: text/tab-separated-values; charset=utf-8');
			header('Content-Disposition: attachment; filename="' . $reportId . '_' . $from . '_' . $to . '.tsv"');
			echo IndicadoresCounterReport::toTsv($report, $from, $to);
			exit;
		}
		return $this->send(200, $report);
	}

	/**
	 * "2026-03" or "2026-03-15" → "202603"
	 */
	public static function monthOf($value) {
		if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])(?:-(\d{2}))?$/', trim((string) $value), $m)) {
			return null;
		}
		return $m[1] . $m[2];
	}

	protected function exception($status, $code, $message, $data = null) {
		$exception = array('Code' => $code, 'Message' => $message);
		if ($data !== null) $exception['Data'] = (string) $data;
		return $this->send($status, $exception);
	}

	protected function send($status, $body) {
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		header('Access-Control-Allow-Origin: *');
		echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}
