<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresStats.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresStats
 * @ingroup plugins_generic_indicadores
 *
 * @brief Usage of the books of a press, by month:
 *          views      visits to the book page (metrics, assoc submission)
 *          downloads  downloads of the files of its formats (metrics,
 *                     assoc submission file), also split by format and chapter
 *          clicks     valid clicks to remote PDFs (indicadores_clics)
 *
 *        OMP's usageStats plugin already leaves robots and double clicks
 *        out of `metrics`; IndicadoresClicDAO does the same for the clicks.
 */

import('plugins.generic.indicadores.classes.IndicadoresClicDAO');

use Illuminate\Database\Capsule\Manager as Capsule;

class IndicadoresStats {

	/**
	 * Period from "YYYY-MM" values. Default: the last 12 full months.
	 *
	 * @return array|null [from YYYYMM, to YYYYMM], null when not valid
	 */
	public static function period($desde, $hasta, $now = null) {
		$now = $now ?: time();
		if (!$desde && !$hasta) {
			$to = date('Ym', strtotime(date('Y-m-01', $now) . ' -1 month'));
			$from = date('Ym', strtotime(date('Y-m-01', $now) . ' -12 months'));
			return array($from, $to);
		}
		$from = self::month($desde ?: $hasta);
		$to = self::month($hasta ?: date('Y-m', $now));
		if (!$from || !$to || $from > $to) {
			return null;
		}
		return array($from, $to);
	}

	/**
	 * "2026-03" → "202603"
	 */
	public static function month($value) {
		if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $value, $m)) {
			return null;
		}
		return $m[1] . $m[2];
	}

	/**
	 * Every month of the period, as YYYYMM.
	 */
	public static function months($from, $to) {
		$months = array();
		$t = mktime(0, 0, 0, (int) substr($from, 4, 2), 1, (int) substr($from, 0, 4));
		while (($m = date('Ym', $t)) <= $to) {
			$months[] = $m;
			$t = strtotime('+1 month', $t);
		}
		return $months;
	}

	/**
	 * Usage by book.
	 *
	 * @param int $contextId
	 * @param string $from YYYYMM
	 * @param string $to YYYYMM
	 * @param array|null $submissionIds null for every book
	 * @return array [submissionId => {views, downloads, clicks, formats, chapters}]
	 *   each value a [YYYYMM => count] map (formats and chapters: [id => map])
	 */
	public static function usage($contextId, $from, $to, $submissionIds = null) {
		$books = array();
		$touch = function ($id) use (&$books) {
			if (!isset($books[$id])) {
				$books[$id] = array('views' => array(), 'downloads' => array(), 'clicks' => array(), 'formats' => array(), 'chapters' => array());
			}
		};

		$base = function () use ($contextId, $from, $to, $submissionIds) {
			$query = Capsule::table('metrics')
				->where('metric_type', METRIC_TYPE_COUNTER)
				->where('context_id', (int) $contextId)
				->whereBetween('month', array($from, $to));
			if ($submissionIds !== null) {
				$query->whereIn('submission_id', array_map('intval', $submissionIds));
			}
			return $query;
		};

		$views = $base()
			->where('assoc_type', ASSOC_TYPE_SUBMISSION)
			->select('submission_id', 'month', Capsule::raw('SUM(metric) as total'))
			->groupBy('submission_id', 'month')
			->get();
		foreach ($views as $row) {
			$id = (int) $row->submission_id;
			$touch($id);
			$books[$id]['views'][$row->month] = (int) $row->total;
		}

		$downloads = $base()
			->where('assoc_type', ASSOC_TYPE_SUBMISSION_FILE)
			->select('submission_id', 'representation_id', 'assoc_id', 'month', Capsule::raw('SUM(metric) as total'))
			->groupBy('submission_id', 'representation_id', 'assoc_id', 'month')
			->get();
		$fileIds = array();
		foreach ($downloads as $row) $fileIds[(int) $row->assoc_id] = true;
		$chapterOf = self::chapterOfFiles(array_keys($fileIds));

		foreach ($downloads as $row) {
			$id = (int) $row->submission_id;
			$touch($id);
			$total = (int) $row->total;
			self::add($books[$id]['downloads'], $row->month, $total);
			if ($row->representation_id) {
				$formatId = (int) $row->representation_id;
				if (!isset($books[$id]['formats'][$formatId])) $books[$id]['formats'][$formatId] = array();
				self::add($books[$id]['formats'][$formatId], $row->month, $total);
			}
			$fileId = (int) $row->assoc_id;
			if (isset($chapterOf[$fileId])) {
				$chapterId = $chapterOf[$fileId];
				if (!isset($books[$id]['chapters'][$chapterId])) $books[$id]['chapters'][$chapterId] = array();
				self::add($books[$id]['chapters'][$chapterId], $row->month, $total);
			}
		}

		foreach (IndicadoresClicDAO::counts($contextId, $from, $to, $submissionIds) as $id => $byMonth) {
			$touch($id);
			$books[$id]['clicks'] = $byMonth;
		}
		foreach (IndicadoresClicDAO::countsByFormat($contextId, $from, $to, $submissionIds) as $id => $formats) {
			foreach ($formats as $formatId => $byMonth) {
				if (!isset($books[$id]['formats'][$formatId])) $books[$id]['formats'][$formatId] = array();
				foreach ($byMonth as $month => $n) self::add($books[$id]['formats'][$formatId], $month, $n);
			}
		}

		return $books;
	}

	/**
	 * Totals of one book's usage.
	 */
	public static function totals($usage) {
		$views = array_sum($usage['views']);
		$downloads = array_sum($usage['downloads']);
		$clicks = array_sum($usage['clicks']);
		return array('views' => $views, 'downloads' => $downloads, 'remoteClicks' => $clicks, 'requests' => $downloads + $clicks);
	}

	/**
	 * Month by month, with every month of the period present.
	 */
	public static function timeline($usage, $from, $to) {
		$rows = array();
		foreach (self::months($from, $to) as $m) {
			$downloads = isset($usage['downloads'][$m]) ? $usage['downloads'][$m] : 0;
			$clicks = isset($usage['clicks'][$m]) ? $usage['clicks'][$m] : 0;
			$rows[] = array(
				'month' => substr($m, 0, 4) . '-' . substr($m, 4, 2),
				'views' => isset($usage['views'][$m]) ? $usage['views'][$m] : 0,
				'downloads' => $downloads,
				'remoteClicks' => $clicks,
				'requests' => $downloads + $clicks,
			);
		}
		return $rows;
	}

	public static function emptyUsage() {
		return array('views' => array(), 'downloads' => array(), 'clicks' => array(), 'formats' => array(), 'chapters' => array());
	}

	/**
	 * Chapter of each submission file (setting chapterId), when it has one.
	 */
	protected static function chapterOfFiles($fileIds) {
		$map = array();
		foreach (array_chunk($fileIds, 500) as $chunk) {
			$rows = Capsule::table('submission_file_settings')
				->whereIn('submission_file_id', $chunk)
				->where('setting_name', 'chapterId')
				->get(array('submission_file_id', 'setting_value'));
			foreach ($rows as $row) {
				if ((int) $row->setting_value) $map[(int) $row->submission_file_id] = (int) $row->setting_value;
			}
		}
		return $map;
	}

	protected static function add(&$map, $month, $n) {
		$map[$month] = (isset($map[$month]) ? $map[$month] : 0) + $n;
	}
}
