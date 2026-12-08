<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresClicDAO.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresClicDAO
 * @ingroup plugins_generic_indicadores
 *
 * @brief Clicks to remote PDFs. A click is kept even when it comes from a
 *        robot or repeats within 30 seconds, but only the valid ones are
 *        counted (COUNTER double-click rule).
 */

import('plugins.generic.indicadores.classes.IndicadoresRobots');

use Illuminate\Database\Capsule\Manager as Capsule;

class IndicadoresClicDAO {

	/** Seconds within which a repeated click of the same session is a double click. */
	const DOUBLE_CLICK_SECONDS = 30;

	/**
	 * Record a click.
	 *
	 * @return array {isRobot, isDouble}
	 */
	public static function record($contextId, $submissionId, $formatId, $ip, $userAgent, $countryId = null, $now = null) {
		$now = $now ?: time();
		$hash = hash('sha256', $ip . '|' . $userAgent . '|' . $formatId . '|' . Config::getVar('security', 'salt', ''));
		$isRobot = IndicadoresRobots::isRobot($userAgent);
		$isDouble = Capsule::table('indicadores_clics')
			->where('session_hash', $hash)
			->where('date_clicked', '>=', date('Y-m-d H:i:s', $now - self::DOUBLE_CLICK_SECONDS))
			->exists();

		Capsule::table('indicadores_clics')->insert(array(
			'context_id' => (int) $contextId,
			'submission_id' => (int) $submissionId,
			'publication_format_id' => (int) $formatId,
			'date_clicked' => date('Y-m-d H:i:s', $now),
			'month' => date('Ym', $now),
			'session_hash' => $hash,
			'country_id' => $countryId ? strtoupper(substr($countryId, 0, 2)) : null,
			'is_robot' => $isRobot,
			'is_double' => $isDouble,
		));
		return array('isRobot' => $isRobot, 'isDouble' => $isDouble);
	}

	/**
	 * Valid clicks by book, format and month.
	 *
	 * @param int $contextId
	 * @param string $from YYYYMM
	 * @param string $to YYYYMM
	 * @param array|null $submissionIds
	 * @return array [submissionId][formatId][YYYYMM] => count
	 */
	public static function countsByFormat($contextId, $from, $to, $submissionIds = null) {
		$query = Capsule::table('indicadores_clics')
			->select('submission_id', 'publication_format_id', 'month', Capsule::raw('COUNT(*) as total'))
			->where('context_id', (int) $contextId)
			->where('is_robot', false)
			->where('is_double', false)
			->whereBetween('month', array($from, $to))
			->groupBy('submission_id', 'publication_format_id', 'month');
		if ($submissionIds !== null) {
			$query->whereIn('submission_id', array_map('intval', $submissionIds));
		}
		$counts = array();
		foreach ($query->get() as $row) {
			$counts[(int) $row->submission_id][(int) $row->publication_format_id][$row->month] = (int) $row->total;
		}
		return $counts;
	}

	/**
	 * Valid clicks by book and month.
	 *
	 * @return array [submissionId][YYYYMM] => count
	 */
	public static function counts($contextId, $from, $to, $submissionIds = null) {
		$counts = array();
		foreach (self::countsByFormat($contextId, $from, $to, $submissionIds) as $id => $formats) {
			foreach ($formats as $byMonth) {
				foreach ($byMonth as $month => $n) {
					$counts[$id][$month] = (isset($counts[$id][$month]) ? $counts[$id][$month] : 0) + $n;
				}
			}
		}
		return $counts;
	}
}
