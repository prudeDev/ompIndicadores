<?php

/**
 * @file plugins/generic/indicadores/api/v1/IndicadoresSettingsController.inc.php
 *
 * Copyright (c) 2026 VLIM
 * Author: David Prudencio
 * Distributed under the GNU GPL v3. See <https://www.gnu.org/licenses/>.
 *
 * @class IndicadoresSettingsController
 * @ingroup plugins_generic_indicadores
 *
 * @brief Settings of the plugin: OpenAIRE format, COUNTER registry record
 *        and the libraries allowed to use SUSHI.
 */

import('plugins.generic.indicadores.classes.IndicadoresSchemaMigration');
import('plugins.generic.indicadores.classes.IndicadoresSushiClientDAO');
import('plugins.generic.indicadores.classes.lib.IndicadoresApiResponse');

class IndicadoresSettingsController {

	/** @var IndicadoresPlugin */
	protected $plugin;

	public function __construct($plugin) {
		$this->plugin = $plugin;
	}

	/**
	 * GET /stats/publications/indicadores/settings
	 */
	public function indicadoresGetSettings($slimRequest, $response, $args) {
		return $response->withJson($this->view(), 200);
	}

	/**
	 * PUT /stats/publications/indicadores/settings
	 *
	 * Body (JSON, every field optional):
	 *   openaire        bool    offer the oai_openaire format in the OAI
	 *   registryRecord  string  URL of the press in the COUNTER Registry
	 */
	public function indicadoresEditSettings($slimRequest, $response, $args) {
		$context = Application::get()->getRequest()->getContext();
		$params = (array) $slimRequest->getParsedBody();

		$errors = array();
		$unknown = array_diff(array_keys($params), array('openaire', 'registryRecord'));
		foreach ($unknown as $field) $errors[$field] = array(__('plugins.generic.indicadores.settings.unknownField'));
		if (isset($params['registryRecord']) && $params['registryRecord'] !== '' && !preg_match('#^https://#', (string) $params['registryRecord'])) {
			$errors['registryRecord'] = array(__('plugins.generic.indicadores.settings.url'));
		}
		if ($errors) return IndicadoresApiResponse::validation($response, $errors);

		if (array_key_exists('openaire', $params)) {
			$this->plugin->updateSetting($context->getId(), 'openaire', (bool) $params['openaire'], 'bool');
		}
		if (array_key_exists('registryRecord', $params)) {
			$this->plugin->updateSetting($context->getId(), 'registryRecord', trim((string) $params['registryRecord']), 'string');
		}
		return $response->withJson($this->view(), 200);
	}

	/**
	 * GET /stats/publications/indicadores/sushi/clientes
	 */
	public function indicadoresSushiClients($slimRequest, $response, $args) {
		IndicadoresSchemaMigration::ensure();
		$context = Application::get()->getRequest()->getContext();
		return $response->withJson(array('items' => IndicadoresSushiClientDAO::all($context->getId())), 200);
	}

	/**
	 * POST /stats/publications/indicadores/sushi/clientes
	 *
	 * Body: { name, customerId? }. Answers the client with its apiKey: it is
	 * shown only this once.
	 */
	public function indicadoresAddSushiClient($slimRequest, $response, $args) {
		IndicadoresSchemaMigration::ensure();
		$context = Application::get()->getRequest()->getContext();
		$params = (array) $slimRequest->getParsedBody();
		$name = trim((string) (isset($params['name']) ? $params['name'] : ''));
		$customerId = trim((string) (isset($params['customerId']) ? $params['customerId'] : ''));

		$errors = array();
		if ($name === '') $errors['name'] = array(__('form.dataRequired'));
		if ($customerId !== '' && !preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $customerId)) {
			$errors['customerId'] = array(__('plugins.generic.indicadores.sushi.customerId'));
		} elseif ($customerId !== '' && IndicadoresSushiClientDAO::exists($context->getId(), $customerId)) {
			$errors['customerId'] = array(__('plugins.generic.indicadores.sushi.duplicate'));
		}
		if ($errors) return IndicadoresApiResponse::validation($response, $errors);

		return $response->withJson(IndicadoresSushiClientDAO::create($context->getId(), $name, $customerId ?: null), 201);
	}

	/**
	 * PUT /stats/publications/indicadores/sushi/clientes/{clienteId}  Body: { enabled }
	 */
	public function indicadoresEditSushiClient($slimRequest, $response, $args) {
		$client = $this->client($args);
		if (!$client) return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
		$params = (array) $slimRequest->getParsedBody();
		if (!array_key_exists('enabled', $params)) {
			return IndicadoresApiResponse::validation($response, array('enabled' => array(__('form.dataRequired'))));
		}
		IndicadoresSushiClientDAO::setEnabled($client['id'], (bool) $params['enabled']);
		return $response->withJson(IndicadoresSushiClientDAO::get($client['id']), 200);
	}

	/**
	 * DELETE /stats/publications/indicadores/sushi/clientes/{clienteId}
	 */
	public function indicadoresDeleteSushiClient($slimRequest, $response, $args) {
		$client = $this->client($args);
		if (!$client) return $response->withStatus(404)->withJsonError('api.404.resourceNotFound');
		IndicadoresSushiClientDAO::delete($client['id']);
		return $response->withJson($client, 200);
	}

	protected function client($args) {
		IndicadoresSchemaMigration::ensure();
		$context = Application::get()->getRequest()->getContext();
		$client = IndicadoresSushiClientDAO::get($args['clienteId']);
		return $client && $client['contextId'] === (int) $context->getId() ? $client : null;
	}

	protected function view() {
		$request = Application::get()->getRequest();
		$context = $request->getContext();
		$dispatcher = $request->getDispatcher();
		return array(
			'openaire' => (bool) $this->plugin->getSetting($context->getId(), 'openaire'),
			'registryRecord' => $this->plugin->getSetting($context->getId(), 'registryRecord') ?: null,
			'oaiUrl' => $dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'oai') . '?verb=ListRecords&metadataPrefix=oai_openaire',
			'sushiUrl' => $dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'sushi', 'r51'),
		);
	}
}
