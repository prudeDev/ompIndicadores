<?php

/**
 * @file plugins/generic/indicadores/classes/IndicadoresRobots.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresRobots
 * @ingroup plugins_generic_indicadores
 *
 * @brief Robot detection by user agent, following the patterns of the
 *        COUNTER robots list (github.com/atmire/COUNTER-Robots). The list
 *        here is a compact subset; a fuller one can be put in
 *        robots.txt next to this file, one regular expression per line.
 */

class IndicadoresRobots {

	/** Patterns matched case-insensitively against the user agent. */
	const PATTERNS = array(
		'bot', 'crawl', 'spider', 'slurp', 'scrap', 'fetch', 'archiver', 'indexer', 'harvest',
		'curl', 'wget', 'python-requests', 'python-urllib', 'libwww', 'httpclient', 'okhttp', 'java/',
		'go-http-client', 'axios', 'node-fetch', 'phantomjs', 'headless', 'selenium', 'puppeteer', 'playwright',
		'facebookexternalhit', 'whatsapp', 'telegram', 'slack', 'discord', 'preview', 'linkcheck',
		'validator', 'monitor', 'pingdom', 'uptime', 'zotero', 'mendeley', 'citeulike', 'checker',
		'feedfetcher', 'mediapartners', 'lighthouse', 'pagespeed', 'gtmetrix', 'nutch', 'heritrix',
	);

	/** @var array|null patterns from robots.txt */
	protected static $extra = null;

	/**
	 * Whether a user agent belongs to a robot. An empty user agent counts as
	 * a robot.
	 */
	public static function isRobot($userAgent) {
		$userAgent = strtolower(trim((string) $userAgent));
		if ($userAgent === '') {
			return true;
		}
		foreach (self::PATTERNS as $pattern) {
			if (strpos($userAgent, $pattern) !== false) {
				return true;
			}
		}
		foreach (self::extra() as $regex) {
			if (@preg_match('~' . str_replace('~', '\~', $regex) . '~i', $userAgent)) {
				return true;
			}
		}
		return false;
	}

	protected static function extra() {
		if (self::$extra === null) {
			self::$extra = array();
			$file = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'robots.txt';
			if (is_readable($file)) {
				foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
					$line = trim($line);
					if ($line !== '' && $line[0] !== '#') self::$extra[] = $line;
				}
			}
		}
		return self::$extra;
	}
}
