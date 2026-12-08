<?php

/**
 * @file plugins/generic/indicadores/IndicadoresPlugin.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresPlugin
 * @ingroup plugins_generic_indicadores
 *
 * @brief Usage indicators of the books of a press: statistics, clicks to
 *        remote PDFs, COUNTER R5.1 reports with SUSHI, and the
 *        oai_openaire format for OpenAIRE.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

class IndicadoresPlugin extends GenericPlugin {

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if ($success) {
			// Registered unconditionally: generic plugins load before the
			// request context is known, so getEnabled() is checked inside
			// each callback.
			HookRegistry::register('APIHandler::endpoints', array($this, 'addEndpoints'));
			HookRegistry::register('LoadHandler', array($this, 'loadPageHandler'));
			HookRegistry::register('OAI::metadataFormats', array($this, 'addOaiFormat'));
		}
		return $success;
	}

	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	public function getDisplayName() {
		return __('plugins.generic.indicadores.displayName');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	public function getDescription() {
		return __('plugins.generic.indicadores.description');
	}

	/**
	 * @copydoc Plugin::getInstallMigration()
	 */
	public function getInstallMigration() {
		$this->import('classes.IndicadoresSchemaMigration');
		return new IndicadoresSchemaMigration();
	}

	/**
	 * URL that counts the click and sends the reader to the remote PDF of a
	 * publication format. Used by the theme in place of the remote URL.
	 */
	public function pdfUrl($request, $formatId) {
		return $request->getDispatcher()->url($request, ROUTE_PAGE, null, 'indicadores', 'pdf', (int) $formatId);
	}

	/**
	 * Hook callback for 'APIHandler::endpoints'.
	 *
	 * $args = array(&$endpoints, $apiHandler)
	 *
	 * OMP 3.3 only routes /stats/publications, /stats/editorial and
	 * /stats/users (api/v1/stats/index.php), so the routes hang off
	 * /stats/publications. Their static "/indicadores" segment never matches
	 * the core "/{submissionId}/abstract" and "/{submissionId}/galley" routes.
	 *
	 * NOTE: APIHandler keys role assignments by handler *method name*; every
	 * method used here starts with "indicadores".
	 *
	 * @return boolean false, to let other hooks run
	 */
	public function addEndpoints($hookName, $args) {
		$endpoints =& $args[0];
		$handler = $args[1];

		if (!is_a($handler, 'PKPStatsPublicationHandler')) {
			return false;
		}
		$context = Application::get()->getRequest()->getContext();
		if (!$context || !$this->getEnabled($context->getId())) {
			return false;
		}

		$roles = array(ROLE_ID_MANAGER);
		$base = $handler->getEndpointPattern() . '/indicadores';

		$this->import('api.v1.IndicadoresStatsController');
		$stats = new IndicadoresStatsController($this);
		$this->route($endpoints, 'GET', $base . '/books', $stats, 'indicadoresBooks', $roles);
		$this->route($endpoints, 'GET', $base . '/books/{submissionId:\d+}', $stats, 'indicadoresBook', $roles);
		$this->route($endpoints, 'GET', $base . '/counter/{report:tr|ir}', $stats, 'indicadoresCounter', $roles);

		$this->import('api.v1.IndicadoresSettingsController');
		$settings = new IndicadoresSettingsController($this);
		$this->route($endpoints, 'GET', $base . '/settings', $settings, 'indicadoresGetSettings', $roles);
		$this->route($endpoints, 'PUT', $base . '/settings', $settings, 'indicadoresEditSettings', $roles);
		$this->route($endpoints, 'GET', $base . '/sushi/clientes', $settings, 'indicadoresSushiClients', $roles);
		$this->route($endpoints, 'POST', $base . '/sushi/clientes', $settings, 'indicadoresAddSushiClient', $roles);
		$this->route($endpoints, 'PUT', $base . '/sushi/clientes/{clienteId:\d+}', $settings, 'indicadoresEditSushiClient', $roles);
		$this->route($endpoints, 'DELETE', $base . '/sushi/clientes/{clienteId:\d+}', $settings, 'indicadoresDeleteSushiClient', $roles);

		return false;
	}

	/**
	 * Hook callback for 'LoadHandler': the public pages
	 *   /indicadores/pdf/{formatId}  count a click and redirect to the PDF
	 *   /sushi/r51/...               COUNTER_SUSHI
	 *
	 * $args = array(&$page, &$op, &$sourceFile)
	 */
	public function loadPageHandler($hookName, $args) {
		$page = $args[0];
		$op = $args[1];
		$context = Application::get()->getRequest()->getContext();
		if (!$context || !$this->getEnabled($context->getId())) {
			return false;
		}
		if ($page === 'indicadores' && $op === 'pdf') {
			$this->import('pages.IndicadoresHandler');
			define('HANDLER_CLASS', 'IndicadoresHandler');
			return true;
		}
		if ($page === 'sushi' && $op === 'r51') {
			$this->import('pages.IndicadoresSushiHandler');
			IndicadoresSushiHandler::$plugin = $this;
			define('HANDLER_CLASS', 'IndicadoresSushiHandler');
			return true;
		}
		return false;
	}

	/**
	 * Hook callback for 'OAI::metadataFormats'.
	 *
	 * $args = array($namesOnly, $identifier, &$formats)
	 *
	 * Offered in the OAI of each press that turned it on (setting openaire).
	 */
	public function addOaiFormat($hookName, $args) {
		$namesOnly = $args[0];
		$formats =& $args[2];

		$context = Application::get()->getRequest()->getContext();
		if (!$context || !$this->getEnabled($context->getId()) || !$this->getSetting($context->getId(), 'openaire')) {
			return false;
		}
		$this->import('classes.oai.IndicadoresOaiOpenaire');
		if ($namesOnly) {
			$formats = array_merge($formats, array(IndicadoresOaiOpenaire::PREFIX));
		} else {
			$formats = array_merge($formats, array(
				IndicadoresOaiOpenaire::PREFIX => new IndicadoresOaiOpenaire(IndicadoresOaiOpenaire::PREFIX, IndicadoresOaiOpenaire::SCHEMA, IndicadoresOaiOpenaire::NS),
			));
		}
		return false;
	}

	/**
	 * Append one route definition.
	 */
	protected function route(&$endpoints, $method, $pattern, $controller, $name, $roles) {
		if (!isset($endpoints[$method])) {
			$endpoints[$method] = array();
		}
		$endpoints[$method][] = array(
			'pattern' => $pattern,
			'handler' => array($controller, $name),
			'roles' => $roles,
		);
	}
}
