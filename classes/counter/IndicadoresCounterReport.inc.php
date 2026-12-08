<?php

/**
 * @file plugins/generic/indicadores/classes/counter/IndicadoresCounterReport.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresCounterReport
 * @ingroup plugins_generic_indicadores
 *
 * @brief COUNTER Release 5.1 reports, JSON (SUSHI) and tabular (TSV):
 *          TR  Title Report: books (Data_Type Book)
 *          IR  Item Report: chapters (Data_Type Book_Segment), with their book
 *
 *        Pure builder: it gets the items already counted. Metrics:
 *          Total_Item_Investigations  views + downloads + remote PDF clicks
 *          Total_Item_Requests        downloads + remote PDF clicks
 *        The Unique_* metrics need per-session data that OMP 3.3 does not
 *        keep in `metrics`, so they are not reported.
 *
 *        Item input:
 *          title, doi, isbn, proprietaryId, uri, yop,
 *          investigations [YYYYMM => n], requests [YYYYMM => n],
 *          parent {title, doi, isbn, proprietaryId}   (IR only)
 */

class IndicadoresCounterReport {

	const RELEASE = '5.1';

	const REPORTS = array(
		'TR' => array('name' => 'Title Report', 'dataType' => 'Book'),
		'IR' => array('name' => 'Item Report', 'dataType' => 'Book_Segment'),
	);

	const METRICS = array('Total_Item_Investigations', 'Total_Item_Requests');

	/**
	 * @param string $reportId TR | IR
	 * @param array $header {institutionName, institutionId, platform, publisher, createdBy, registryRecord}
	 * @param array $items
	 * @param string $from YYYYMM
	 * @param string $to YYYYMM
	 * @param string|null $created ISO 8601, for reproducible output
	 * @return array the report as the SUSHI JSON structure
	 */
	public static function build($reportId, $header, $items, $from, $to, $created = null) {
		$report = self::REPORTS[$reportId];
		$out = array(
			'Report_Header' => array(
				'Report_Name' => $report['name'],
				'Report_ID' => $reportId,
				'Release' => self::RELEASE,
				'Institution_Name' => $header['institutionName'],
				'Institution_ID' => array('Proprietary' => array($header['institutionId'])),
				'Report_Filters' => array(
					'Begin_Date' => self::beginDate($from),
					'End_Date' => self::endDate($to),
					'Data_Type' => array($report['dataType']),
					'Metric_Type' => self::METRICS,
					'Access_Method' => array('Regular'),
				),
				'Report_Attributes' => array(
					'Attributes_To_Show' => array('Data_Type', 'YOP', 'Access_Type', 'Access_Method'),
				),
				'Created' => $created ?: gmdate('Y-m-d\TH:i:s\Z'),
				'Created_By' => $header['createdBy'],
			),
			'Report_Items' => array(),
		);
		if (!empty($header['registryRecord'])) {
			$out['Report_Header']['Registry_Record'] = $header['registryRecord'];
		}

		foreach ($items as $item) {
			$performance = array();
			foreach (array('Total_Item_Investigations' => 'investigations', 'Total_Item_Requests' => 'requests') as $metric => $key) {
				$byMonth = array();
				foreach (isset($item[$key]) ? $item[$key] : array() as $month => $n) {
					if ($n > 0 && $month >= $from && $month <= $to) $byMonth[self::isoMonth($month)] = (int) $n;
				}
				if ($byMonth) {
					ksort($byMonth);
					$performance[$metric] = $byMonth;
				}
			}
			// Zero-usage items are left out
			if (!$performance) continue;

			$entry = array();
			$entry[$reportId === 'TR' ? 'Title' : 'Item'] = $item['title'];
			$entry['Item_ID'] = self::itemId($item);
			$entry['Platform'] = $header['platform'];
			$entry['Publisher'] = $header['publisher'];
			$entry['Publisher_ID'] = array('Proprietary' => array($header['institutionId']));
			if ($reportId === 'IR' && !empty($item['parent'])) {
				$entry['Item_Parent'] = array(
					'Item_Name' => $item['parent']['title'],
					'Item_ID' => self::itemId($item['parent']),
					'Data_Type' => 'Book',
				);
			}
			$entry['Attribute_Performance'] = array(array(
				'Data_Type' => $report['dataType'],
				'YOP' => $item['yop'] ? (string) $item['yop'] : '0001',
				'Access_Type' => 'Open',
				'Access_Method' => 'Regular',
				'Performance' => $performance,
			));
			$out['Report_Items'][] = $entry;
		}
		return $out;
	}

	/**
	 * Tabular form (tab-separated) of a report built by build().
	 */
	public static function toTsv($report, $from, $to) {
		$h = $report['Report_Header'];
		$filters = $h['Report_Filters'];
		$months = self::isoMonths($from, $to);
		$isTr = $h['Report_ID'] === 'TR';

		$rows = array(
			array('Report_Name', $h['Report_Name']),
			array('Report_ID', $h['Report_ID']),
			array('Release', $h['Release']),
			array('Institution_Name', $h['Institution_Name']),
			array('Institution_ID', 'Proprietary:' . $h['Institution_ID']['Proprietary'][0]),
			array('Metric_Types', implode('; ', $filters['Metric_Type'])),
			array('Report_Filters', 'Data_Type=' . implode('|', $filters['Data_Type']) . '; Access_Method=' . implode('|', $filters['Access_Method'])),
			array('Report_Attributes', 'Attributes_To_Show=' . implode('|', $h['Report_Attributes']['Attributes_To_Show'])),
			array('Exceptions', ''),
			array('Reporting_Period', 'Begin_Date=' . $filters['Begin_Date'] . '; End_Date=' . $filters['End_Date']),
			array('Created', $h['Created']),
			array('Created_By', $h['Created_By']),
			array('Registry_Record', isset($h['Registry_Record']) ? $h['Registry_Record'] : ''),
			array(),
		);

		$columns = $isTr
			? array('Title', 'Publisher', 'Publisher_ID', 'Platform', 'DOI', 'Proprietary_ID', 'ISBN', 'Print_ISSN', 'Online_ISSN', 'URI')
			: array('Item', 'Publisher', 'Publisher_ID', 'Platform', 'DOI', 'Proprietary_ID', 'ISBN', 'Print_ISSN', 'Online_ISSN', 'URI',
				'Parent_Title', 'Parent_DOI', 'Parent_Proprietary_ID', 'Parent_ISBN', 'Parent_Data_Type');
		$columns = array_merge($columns, array('Data_Type', 'YOP', 'Access_Type', 'Access_Method', 'Metric_Type', 'Reporting_Period_Total'));
		foreach ($months as $m) $columns[] = date('M-Y', strtotime($m . '-01'));
		$rows[] = $columns;

		foreach ($report['Report_Items'] as $item) {
			$id = $item['Item_ID'];
			$base = array(
				$isTr ? $item['Title'] : $item['Item'],
				$item['Publisher'],
				'Proprietary:' . $item['Publisher_ID']['Proprietary'][0],
				$item['Platform'],
				isset($id['DOI']) ? $id['DOI'] : '',
				isset($id['Proprietary']) ? $id['Proprietary'] : '',
				isset($id['ISBN']) ? $id['ISBN'] : '',
				'', '',
				isset($id['URI']) ? $id['URI'] : '',
			);
			if (!$isTr) {
				$parent = isset($item['Item_Parent']) ? $item['Item_Parent'] : null;
				$pid = $parent ? $parent['Item_ID'] : array();
				$base = array_merge($base, array(
					$parent ? $parent['Item_Name'] : '',
					isset($pid['DOI']) ? $pid['DOI'] : '',
					isset($pid['Proprietary']) ? $pid['Proprietary'] : '',
					isset($pid['ISBN']) ? $pid['ISBN'] : '',
					$parent ? 'Book' : '',
				));
			}
			foreach ($item['Attribute_Performance'] as $attr) {
				foreach (self::METRICS as $metric) {
					if (!isset($attr['Performance'][$metric])) continue;
					$byMonth = $attr['Performance'][$metric];
					$row = array_merge($base, array($attr['Data_Type'], $attr['YOP'], $attr['Access_Type'], $attr['Access_Method'], $metric, array_sum($byMonth)));
					foreach ($months as $m) $row[] = isset($byMonth[$m]) ? $byMonth[$m] : 0;
					$rows[] = $row;
				}
			}
		}

		$lines = array();
		foreach ($rows as $row) {
			$lines[] = implode("\t", array_map(function ($v) {
				return str_replace(array("\t", "\r", "\n"), ' ', (string) $v);
			}, $row));
		}
		return implode("\r\n", $lines) . "\r\n";
	}

	protected static function itemId($item) {
		$id = array();
		if (!empty($item['doi'])) $id['DOI'] = $item['doi'];
		if (!empty($item['isbn'])) $id['ISBN'] = $item['isbn'];
		if (!empty($item['proprietaryId'])) $id['Proprietary'] = $item['proprietaryId'];
		if (!empty($item['uri'])) $id['URI'] = $item['uri'];
		return $id;
	}

	public static function beginDate($from) {
		return substr($from, 0, 4) . '-' . substr($from, 4, 2) . '-01';
	}

	public static function endDate($to) {
		return date('Y-m-t', strtotime(substr($to, 0, 4) . '-' . substr($to, 4, 2) . '-01'));
	}

	protected static function isoMonth($month) {
		return substr($month, 0, 4) . '-' . substr($month, 4, 2);
	}

	protected static function isoMonths($from, $to) {
		$months = array();
		$t = strtotime(self::beginDate($from));
		while (($m = date('Ym', $t)) <= $to) {
			$months[] = self::isoMonth($m);
			$t = strtotime('+1 month', $t);
		}
		return $months;
	}
}
