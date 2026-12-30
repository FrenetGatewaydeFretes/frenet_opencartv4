<?php
namespace Opencart\Admin\Controller\Extension\Opencartfrenetv4\Shipping;

use Frenet\Config as FrenetConfig;
use Frenet\Log as FrenetLog;
use Frenet\Module;
use Frenet\Permission;
use Frenet\Platform;
use Frenet\Postcode;
use Frenet\Simulator\RateLimit;
use Frenet\Tracking;
use Frenet\Tracking\Store as TrackingStore;
use Frenet\UnitClass;
use Opencart\System\Engine\Controller;
use Opencart\System\Library\Language;
use Opencart\System\Library\Log as CoreLog;
use Throwable;

/**
 * Frenet shipping settings, the move of the 1.0.0 settings, the module events and the tracking panel of the order.
 */
class Frenet extends Controller {
	/**
	 * @var string
	 */
	private const ROUTE = 'extension/opencartfrenetv4/shipping/frenet';

	/**
	 * @var string
	 */
	private const PANEL_URL = 'https://painel.frenet.com.br/';

	/**
	 * @var string
	 */
	private const ORDER_ROUTE = 'sale/order';

	/**
	 * @var string
	 */
	private const HISTORY_MARKER = 'fa-comment"></i>';

	/**
	 * @var string
	 */
	private const CARD_START = '<div class="card mb-3">';

	/**
	 * @var string
	 */
	private const TRACKING_FIELD = 'frenet_tracking';

	/**
	 * @var string
	 */
	private const LANGUAGE_DEFAULT = 'en-gb';

	/**
	 * @var string
	 */
	private const EXTENSION = 'opencartfrenetv4';

	/**
	 * @var string
	 */
	private const TOTAL_CODE = 'frenet';

	/**
	 * @var string
	 */
	private const TOTAL_ROUTE = 'extension/opencartfrenetv4/total/frenet';

	/**
	 * @var array<int, string>
	 */
	private const LEGACY_SETTINGS = [
		'shipping_frenet_contrato_codigo',
		'shipping_frenet_contrato_senha',
		'shipping_frenet_contrato_token'
	];

	/**
	 * @var array<int, string>
	 */
	private const FIELDS = [
		'shipping_frenet_status',
		'shipping_frenet_postcode',
		'shipping_frenet_delivery_time',
		'shipping_frenet_msg_prazo',
		'shipping_frenet_additional_days',
		'shipping_frenet_weight_class_id',
		'shipping_frenet_length_class_id',
		'shipping_frenet_minimum_height',
		'shipping_frenet_minimum_width',
		'shipping_frenet_minimum_length',
		'shipping_frenet_default_weight',
		'shipping_frenet_package_split',
		'shipping_frenet_package_max_weight',
		'shipping_frenet_max_unit_quantity',
		'shipping_frenet_timeout',
		'shipping_frenet_attempts',
		'shipping_frenet_simulator',
		'shipping_frenet_simulator_limit',
		'shipping_frenet_virtual_fee',
		'shipping_frenet_virtual_fee_amount',
		'shipping_frenet_virtual_fee_name',
		'shipping_frenet_debug',
		'shipping_frenet_tax_class_id',
		'shipping_frenet_geo_zone_id',
		'shipping_frenet_sort_order'
	];

	/**
	 * Settings form, with the token never shown and the settings of version 1.0.0 moved on the first visit.
	 *
	 * @return void
	 */
	public function index(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$can_modify = $this->user->hasPermission('modify', self::ROUTE);

		$data['migrated'] = $can_modify && $this->migrateLegacySettings();

		if ($can_modify) {
			$this->installFeatures();
		}

		$user_token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/dashboard', $user_token)
			],
			[
				'text' => $this->language->get('text_extension'),
				'href' => $this->url->link('marketplace/extension', $user_token . '&type=shipping')
			],
			[
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link(self::ROUTE, $user_token)
			]
		];

		$platform = new Platform(VERSION);

		$data['save'] = $this->url->link($platform->getRoute(self::ROUTE, 'save'), $user_token);
		$data['alert_url'] = $this->url->link($platform->getRoute(self::ROUTE, 'alert'), $user_token);
		$data['back'] = $this->url->link('marketplace/extension', $user_token . '&type=shipping');

		$config = new FrenetConfig($this->config);
		$units = new UnitClass($this->db, DB_PREFIX);
		$origin_postcode = $config->getOriginPostcode();
		$virtual_fee = FrenetConfig::parsePositive($this->config->get('shipping_frenet_virtual_fee_amount'));
		$virtual_fee_name = $config->getVirtualFeeName();

		$data['alert'] = $this->load->view(self::ROUTE . '_alert', $this->getAlerts($config->getGeoZoneId()));
		$data['token_saved'] = $this->model_setting_setting->getValue('shipping_frenet_token') !== '';
		$data['shipping_frenet_status'] = $config->isEnabled();
		$data['shipping_frenet_postcode'] = Postcode::format($origin_postcode) ?? $origin_postcode;
		$data['shipping_frenet_delivery_time'] = $config->isDeliveryTimeShown();
		$data['shipping_frenet_msg_prazo'] = html_entity_decode($config->getDeliveryTimeMessage(), ENT_COMPAT, 'UTF-8');
		$data['shipping_frenet_additional_days'] = $config->getAdditionalDays();
		$data['shipping_frenet_weight_class_id'] = $config->getWeightClassId() ?: $units->findWeightClassId();
		$data['shipping_frenet_length_class_id'] = $config->getLengthClassId() ?: $units->findLengthClassId();
		$data['shipping_frenet_minimum_height'] = $this->formatNumber($config->getMinimumHeight());
		$data['shipping_frenet_minimum_width'] = $this->formatNumber($config->getMinimumWidth());
		$data['shipping_frenet_minimum_length'] = $this->formatNumber($config->getMinimumLength());
		$data['shipping_frenet_default_weight'] = $this->formatNumber($config->getDefaultWeight());
		$data['shipping_frenet_package_split'] = $config->isPackageSplitEnabled();
		$data['shipping_frenet_package_max_weight'] = $this->formatNumber($config->getPackageMaxWeight());
		$data['shipping_frenet_max_unit_quantity'] = $config->getMaxUnitQuantity();
		$data['max_unit_quantity_default'] = FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT;
		$data['shipping_frenet_timeout'] = $config->getTimeout();
		$data['shipping_frenet_attempts'] = $config->getAttempts();
		$data['shipping_frenet_simulator'] = $config->isSimulatorEnabled();
		$data['shipping_frenet_simulator_limit'] = $config->getSimulatorLimit();
		$data['shipping_frenet_virtual_fee'] = (bool)$this->config->get('shipping_frenet_virtual_fee');
		$data['shipping_frenet_virtual_fee_amount'] = $this->formatAmount($virtual_fee);
		$data['shipping_frenet_virtual_fee_name'] = html_entity_decode($virtual_fee_name, ENT_COMPAT, 'UTF-8');
		$data['shipping_frenet_debug'] = $config->isDebug();
		$data['shipping_frenet_tax_class_id'] = $config->getTaxClassId();
		$data['shipping_frenet_geo_zone_id'] = $config->getGeoZoneId();
		$data['shipping_frenet_sort_order'] = $config->getSortOrder();

		$this->load->model('localisation/weight_class');
		$this->load->model('localisation/length_class');
		$this->load->model('localisation/tax_class');
		$this->load->model('localisation/geo_zone');

		$data['weight_classes'] = $this->model_localisation_weight_class->getWeightClasses();
		$data['length_classes'] = $this->model_localisation_length_class->getLengthClasses();
		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['timeout_min'] = FrenetConfig::TIMEOUT_MIN;
		$data['timeout_max'] = FrenetConfig::TIMEOUT_MAX;
		$data['attempts_min'] = FrenetConfig::ATTEMPTS_MIN;
		$data['attempts_max'] = FrenetConfig::ATTEMPTS_MAX;
		$data['text_version'] = sprintf($this->language->get('text_version'), Module::VERSION);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Saves the settings and answers JSON: the error of each invalid field, or the success with the values as saved.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->language(self::ROUTE);
		$this->load->model('setting/setting');

		$json = [];
		$post = $this->request->post;

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$postcode = Postcode::format((string)($post['shipping_frenet_postcode'] ?? ''));
		$typed_token = trim((string)($post['shipping_frenet_token'] ?? ''));
		$token = $typed_token !== '' ? $typed_token : $this->model_setting_setting->getValue('shipping_frenet_token');

		if (!$json) {
			if ($postcode === null) {
				$json['error']['postcode'] = $this->language->get('error_postcode');
			}

			if (!empty($post['shipping_frenet_status']) && $token === '') {
				$json['error']['token'] = $this->language->get('error_token');
			}

			$simulator_limit = trim((string)($post['shipping_frenet_simulator_limit'] ?? ''));

			if ($simulator_limit !== '' && !ctype_digit($simulator_limit)) {
				$json['error']['simulator_limit'] = $this->language->get('error_simulator_limit');
			}

			$virtual_fee_amount = trim((string)($post['shipping_frenet_virtual_fee_amount'] ?? ''));
			$virtual_fee_typed = !empty($post['shipping_frenet_virtual_fee']) || $virtual_fee_amount !== '';

			if ($virtual_fee_typed && FrenetConfig::parsePositive($virtual_fee_amount) === null) {
				$json['error']['virtual_fee_amount'] = $this->language->get('error_virtual_fee_amount');
			}

			if ($json) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$values = ['shipping_frenet_token' => $token];

			foreach (self::FIELDS as $field) {
				$values[$field] = trim((string)($post[$field] ?? ''));
			}

			$values['shipping_frenet_postcode'] = (string)$postcode;

			[$values, $adjusted] = $this->adjust($values);

			$values['shipping_frenet_package_split'] = $values['shipping_frenet_package_split'] === '1' ? '1' : '0';

			$over_correios = (float)$values['shipping_frenet_package_max_weight'] > FrenetConfig::CORREIOS_MAX_WEIGHT;

			if ($values['shipping_frenet_package_split'] === '1' && $over_correios) {
				$adjusted[] = sprintf(
					$this->language->get('text_package_over_correios'),
					$this->formatNumber(FrenetConfig::CORREIOS_MAX_WEIGHT)
				);
			}

			$virtual_fee = FrenetConfig::parsePositive($values['shipping_frenet_virtual_fee_amount']);

			$values['shipping_frenet_virtual_fee'] = $values['shipping_frenet_virtual_fee'] === '1' ? '1' : '0';
			$values['shipping_frenet_virtual_fee_amount'] = $virtual_fee !== null
				? $this->formatNumber($virtual_fee)
				: '';

			$this->model_setting_setting->editSetting('shipping_frenet', $values);

			if ($values['shipping_frenet_virtual_fee'] === '1' && $this->installTotal()) {
				$adjusted[] = $this->language->get('text_total_installed');
			}

			$json['success'] = implode(' ', array_merge([$this->language->get('text_success')], $adjusted));
			$json['shipping_frenet_token'] = '';
			$json['shipping_frenet_virtual_fee_amount'] = $this->formatAmount($virtual_fee);

			$saved_fields = array_merge(
				[
					'shipping_frenet_postcode',
					'shipping_frenet_additional_days',
					'shipping_frenet_simulator_limit',
					'shipping_frenet_max_unit_quantity'
				],
				array_keys($this->getRanges()),
				array_keys($this->getMinimums())
			);

			foreach ($saved_fields as $field) {
				$json[$field] = $values[$field];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput((string)json_encode($json));
	}

	/**
	 * Registers the events of the module and creates its tables, when Frenet is installed.
	 *
	 * @return void
	 */
	public function install(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->installFeatures();
	}

	/**
	 * Removes the events, the tables and the Frenet order total of the module, when Frenet is uninstalled.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->model('setting/event');

		foreach (array_keys($this->getEvents(new Platform(VERSION))) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/extension');

		$this->model_setting_extension->uninstall('total', self::TOTAL_CODE);

		(new Permission($this->db, DB_PREFIX))->remove(self::TOTAL_ROUTE);

		try {
			RateLimit::dropTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			$this->createLog()->error('Simulator limit table could not be removed: ' . $exception->getMessage());
		}

		try {
			TrackingStore::dropTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			$this->createLog()->error('Tracking table could not be removed: ' . $exception->getMessage());
		}
	}

	/**
	 * Adds the saved tracking code and link to the order, as the event after getOrder() of the sale/order model.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function addTrackingToOrder(string &$route, array &$args, mixed &$output): void {
		if (!is_array($output) || !$output) {
			return;
		}

		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$output = Tracking::addTo($output, $this->findTracking(is_numeric($args[0] ?? null) ? (int)$args[0] : 0));
	}

	/**
	 * Removes the tracking code and link of a deleted order, as the event after deleteOrder() of the sale/order model.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function deleteTracking(string &$route, array &$args, mixed &$output): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$order_id = is_numeric($args[0] ?? null) ? (int)$args[0] : 0;

		try {
			$this->createTrackingStore()->save($order_id, '', '');
		} catch (Throwable $exception) {
			$this->createLog()->error(
				'Tracking of the deleted order ' . $order_id . ' could not be removed: ' . $exception->getMessage()
			);
		}
	}

	/**
	 * Adds the tracking panel to an order with shipping or a saved code, as the event after the sale/order_info view.
	 *
	 * @param string               $route
	 * @param array<string, mixed> $data
	 * @param string               $output
	 *
	 * @return void
	 */
	public function addTrackingPanel(string &$route, array &$data, string &$output): void {
		$order_id = is_numeric($data['order_id'] ?? null) ? (int)$data['order_id'] : 0;
		$marker = $order_id ? strpos($output, self::HISTORY_MARKER) : false;
		$position = $marker !== false ? strrpos(substr($output, 0, $marker), self::CARD_START) : false;

		if ($position === false) {
			return;
		}

		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->model(self::ORDER_ROUTE);

		$order_info = $this->model_sale_order->getOrder($order_id);
		$tracking = $this->findTracking($order_id);

		if (!$order_info || (!Tracking::hasShipping($order_info) && !$tracking)) {
			return;
		}

		$output = substr_replace($output, $this->renderTrackingPanel($order_id, $tracking, $order_info), $position, 0);
	}

	/**
	 * Saves the tracking code and link posted by the panel, as the event after the sale/order history route.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 * @param mixed             $output
	 *
	 * @return void
	 */
	public function saveTracking(string &$route, array &$args, mixed &$output): void {
		if (!isset($this->request->post[self::TRACKING_FIELD])) {
			return;
		}

		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->language(self::ROUTE);

		$order_id = is_numeric($this->request->get['order_id'] ?? null) ? (int)$this->request->get['order_id'] : 0;
		$code = Tracking::fromPost($this->request->post[Tracking::CODE] ?? '');
		$url = Tracking::fromPost($this->request->post[Tracking::URL] ?? '');

		$json = [];

		$is_post = ($this->request->server['REQUEST_METHOD'] ?? '') === 'POST';

		if (!$is_post || !$this->user->hasPermission('modify', self::ORDER_ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_tracking_permission');
		}

		$this->load->model(self::ORDER_ROUTE);

		$order_info = $json ? [] : $this->model_sale_order->getOrder($order_id);

		if (!$json && !$order_info) {
			$json['error']['warning'] = $this->language->get('error_tracking_order');
		}

		foreach ($json ? [] : Tracking::validate($code, $url) as $field => $key) {
			$max_length = $field === 'code' ? Tracking::CODE_MAX_LENGTH : Tracking::URL_MAX_LENGTH;

			$json['error'][$field] = sprintf($this->language->get($key), $max_length);
		}

		if (!$json) {
			try {
				$this->createTrackingStore()->save($order_id, $code, $url);

				$success = $code !== '' ? 'text_tracking_saved' : 'text_tracking_removed';
				$language_code = (string)($order_info['language_code'] ?? '');

				$json = [
					'success'         => $this->language->get($success),
					'comment'         => $this->getTrackingComment($code, $url, $language_code),
					'order_status_id' => (int)($order_info['order_status_id'] ?? 0)
				];
			} catch (Throwable $exception) {
				$this->createLog()->error(
					'Tracking of order ' . $order_id . ' could not be saved: ' . $exception->getMessage()
				);

				$json['error']['warning'] = $this->language->get('error_tracking_save');
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_tracking_warning');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput((string)json_encode($json));
	}

	/**
	 * Unescapes the saved link in the history the panel adds, as the event before the sale/order call route.
	 *
	 * @param string            $route
	 * @param array<int, mixed> $args
	 *
	 * @return void
	 */
	public function restoreTrackingLink(string &$route, array &$args): void {
		$comment = $this->request->post['comment'] ?? null;

		if (!isset($this->request->post[self::TRACKING_FIELD]) || !is_string($comment)) {
			return;
		}

		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$order_id = is_numeric($this->request->get['order_id'] ?? null) ? (int)$this->request->get['order_id'] : 0;
		$tracking = $order_id > 0 ? $this->findTracking($order_id) : [];

		$this->request->post['comment'] = Tracking::restoreUrl($comment, $tracking[Tracking::URL] ?? '');
	}

	/**
	 * Warnings above the form, reloaded by the form after each save so they follow what was saved.
	 *
	 * @return void
	 */
	public function alert(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->language(self::ROUTE);
		$this->load->model('setting/setting');

		$geo_zone_id = (int)$this->model_setting_setting->getValue('shipping_frenet_geo_zone_id');

		$this->response->setOutput($this->load->view(self::ROUTE . '_alert', $this->getAlerts($geo_zone_id)));
	}

	/**
	 * Data of the warnings: the token is missing, or the geo zone chosen for Frenet was deleted.
	 *
	 * @param int $geo_zone_id
	 *
	 * @return array<string, mixed>
	 */
	private function getAlerts(int $geo_zone_id): array {
		$this->load->model('localisation/geo_zone');

		return [
			'token_required'   => $this->model_setting_setting->getValue('shipping_frenet_token') === '',
			'geo_zone_missing' => $geo_zone_id > 0 && !$this->model_localisation_geo_zone->getGeoZone($geo_zone_id),
			'panel_url'        => self::PANEL_URL
		];
	}

	/**
	 * Settings with the numbers within what the quote accepts, and the message of each number that was changed.
	 *
	 * @param array<string, string> $values
	 *
	 * @return array{array<string, string>, array<int, string>}
	 */
	private function adjust(array $values): array {
		$adjusted = [];

		foreach ($this->getRanges() as $field => [$label, $min, $max, $default]) {
			$typed = $values[$field];
			$value = is_numeric($typed) ? max($min, min($max, (int)$typed)) : $default;

			if ($typed !== '' && (string)$value !== $typed) {
				$adjusted[] = sprintf(
					$this->language->get('text_adjusted'),
					$this->language->get($label),
					$value,
					$min,
					$max
				);
			}

			$values[$field] = (string)$value;
		}

		$days = $values['shipping_frenet_additional_days'];
		$additional_days = ctype_digit($days) ? (int)$days : 0;

		if ($days !== '' && (string)$additional_days !== $days) {
			$adjusted[] = sprintf(
				$this->language->get('text_adjusted_min'),
				$this->language->get('entry_additional_days'),
				$additional_days
			);
		}

		$values['shipping_frenet_additional_days'] = (string)$additional_days;

		$typed_limit = $values['shipping_frenet_simulator_limit'];
		$simulator_limit = $typed_limit !== '' ? (int)$typed_limit : FrenetConfig::SIMULATOR_LIMIT_DEFAULT;

		$values['shipping_frenet_simulator_limit'] = (string)$simulator_limit;

		$max_quantity = $values['shipping_frenet_max_unit_quantity'];
		$valid_quantity = ctype_digit($max_quantity) && (int)$max_quantity > 0;

		if ($max_quantity !== '' && !$valid_quantity) {
			$adjusted[] = sprintf(
				$this->language->get('text_default_used'),
				$this->language->get('entry_max_unit_quantity'),
				FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT
			);
		}

		$unit_quantity = $valid_quantity ? (int)$max_quantity : FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT;

		$values['shipping_frenet_max_unit_quantity'] = (string)$unit_quantity;

		foreach ($this->getMinimums() as $field => [$label, $default]) {
			$value = FrenetConfig::parsePositive($values[$field]);

			if ($value === null) {
				$adjusted[] = sprintf(
					$this->language->get('text_default_used'),
					$this->language->get($label),
					$this->formatNumber($default)
				);
				$value = $default;
			}

			$values[$field] = $this->formatNumber($value);
		}

		return [$values, $adjusted];
	}

	/**
	 * Integer settings kept within a range: label, minimum, maximum and default of each.
	 *
	 * @return array<string, array{string, int, int, int}>
	 */
	private function getRanges(): array {
		return [
			'shipping_frenet_timeout' => [
				'entry_timeout',
				FrenetConfig::TIMEOUT_MIN,
				FrenetConfig::TIMEOUT_MAX,
				FrenetConfig::TIMEOUT_DEFAULT
			],
			'shipping_frenet_attempts' => [
				'entry_attempts',
				FrenetConfig::ATTEMPTS_MIN,
				FrenetConfig::ATTEMPTS_MAX,
				FrenetConfig::ATTEMPTS_DEFAULT
			]
		];
	}

	/**
	 * Decimal settings that must be greater than zero: label and default of each.
	 *
	 * @return array<string, array{string, float}>
	 */
	private function getMinimums(): array {
		return [
			'shipping_frenet_minimum_height' => [
				'entry_minimum_height',
				FrenetConfig::DEFAULT_HEIGHT
			],
			'shipping_frenet_minimum_width' => [
				'entry_minimum_width',
				FrenetConfig::DEFAULT_WIDTH
			],
			'shipping_frenet_minimum_length' => [
				'entry_minimum_length',
				FrenetConfig::DEFAULT_LENGTH
			],
			'shipping_frenet_default_weight' => [
				'entry_default_weight',
				FrenetConfig::DEFAULT_WEIGHT
			],
			'shipping_frenet_package_max_weight' => [
				'entry_package_max_weight',
				FrenetConfig::PACKAGE_MAX_WEIGHT_DEFAULT
			]
		];
	}

	/**
	 * Installs the Frenet order total as the core does, unless it is installed, for the fee of carts without shipping.
	 *
	 * @return bool
	 */
	private function installTotal(): bool {
		$this->load->model('setting/extension');

		if ($this->model_setting_extension->getExtensionByCode('total', self::TOTAL_CODE)) {
			return false;
		}

		$this->model_setting_extension->install('total', self::EXTENSION, self::TOTAL_CODE);

		$this->load->model('user/user_group');

		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', self::TOTAL_ROUTE);
		$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', self::TOTAL_ROUTE);

		$this->load->controller((new Platform(VERSION))->getRoute(self::TOTAL_ROUTE, 'install'));

		return true;
	}

	/**
	 * Money for the admin form with two decimals and the decimal point of the admin language, such as 4,90, or empty.
	 *
	 * @param float|null $value
	 *
	 * @return string
	 */
	private function formatAmount(?float $value): string {
		if ($value === null) {
			return '';
		}

		$decimal_point = $this->language->get('decimal_point');
		$decimals = strlen(substr((string)strrchr($this->formatNumber($value), '.'), 1));

		$separator = in_array($decimal_point, [',', '.'], true) ? $decimal_point : '.';

		return number_format($value, max(2, $decimals), $separator, '');
	}

	/**
	 * Registers the events of the module with the separators of this release and creates its tables.
	 *
	 * @return void
	 */
	private function installFeatures(): void {
		$platform = new Platform(VERSION);

		$this->load->model('setting/event');

		foreach ($this->getEvents($platform) as $code => [$description, $trigger, $method]) {
			$action = $platform->getEventAction(self::ROUTE, $method);
			$event = $this->model_setting_event->getEventByCode($code);

			if (!$event || $event['trigger'] !== $trigger || $event['action'] !== $action) {
				$this->model_setting_event->deleteEventByCode($code);
				$this->model_setting_event->addEvent(
					...$platform->getEventArguments($code, $description, $trigger, $action)
				);
			}
		}

		try {
			RateLimit::createTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			$this->createLog()->error(
				'Simulator limit table could not be created, the simulator quotes without the limit until it can: '
				. $exception->getMessage()
			);
		}

		try {
			TrackingStore::createTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			$this->createLog()->error(
				'Tracking table could not be created, it is created when a tracking code is saved: '
				. $exception->getMessage()
			);
		}
	}

	/**
	 * Events of the module by code: description, trigger with the separators of the release and controller method.
	 *
	 * @param Platform $platform
	 *
	 * @return array<string, array{string, string, string}>
	 */
	private function getEvents(Platform $platform): array {
		return [
			'frenet_simulator' => [
				'Frenet shipping simulator on the product page',
				'catalog/view/product/product/after',
				'addSimulator'
			],
			'frenet_tracking_order' => [
				'Frenet tracking code in the order data of the store',
				$platform->getModelTrigger('catalog', 'checkout/order', 'getOrder', 'after'),
				'addTrackingToOrder'
			],
			'frenet_tracking_account' => [
				'Frenet tracking code in the order of My account',
				'catalog/view/account/order_info/after',
				'addTrackingInfo'
			],
			'frenet_tracking_delete' => [
				'Frenet tracking code removed with an order deleted by the store',
				$platform->getModelTrigger('catalog', 'checkout/order', 'deleteOrder', 'after'),
				'deleteTracking'
			],
			'frenet_tracking_admin_order' => [
				'Frenet tracking code in the order data of the admin',
				$platform->getModelTrigger('admin', self::ORDER_ROUTE, 'getOrder', 'after'),
				'addTrackingToOrder'
			],
			'frenet_tracking_admin_delete' => [
				'Frenet tracking code removed with an order deleted by the admin',
				$platform->getModelTrigger('admin', self::ORDER_ROUTE, 'deleteOrder', 'after'),
				'deleteTracking'
			],
			'frenet_tracking_admin_panel' => [
				'Frenet tracking panel on the order of the admin',
				'admin/view/sale/order_info/after',
				'addTrackingPanel'
			],
			'frenet_tracking_admin_save' => [
				'Frenet tracking code saved from the order of the admin',
				$platform->getControllerTrigger('admin', self::ORDER_ROUTE, 'history', 'after'),
				'saveTracking'
			],
			'frenet_tracking_admin_history' => [
				'Frenet tracking link kept as typed in the order history',
				$platform->getControllerTrigger('admin', self::ORDER_ROUTE, 'call', 'before'),
				'restoreTrackingLink'
			]
		];
	}

	/**
	 * Tracking panel of the order, with the routes it posts to and the fields blocked without the modify permission.
	 *
	 * @param int                   $order_id
	 * @param array<string, string> $tracking
	 * @param array<string, mixed>  $order_info
	 *
	 * @return string
	 */
	private function renderTrackingPanel(int $order_id, array $tracking, array $order_info): string {
		$this->load->language(self::ROUTE);

		$platform = new Platform(VERSION);
		$order = 'user_token=' . (string)($this->session->data['user_token'] ?? '') . '&order_id=' . $order_id;
		$store_id = is_numeric($order_info['store_id'] ?? null) ? (int)$order_info['store_id'] : 0;

		$language_code = (string)($order_info['language_code'] ?? '');
		$currency_code = (string)($order_info['currency_code'] ?? '');

		[$call_route, $call_query] = $platform->getHistoryCall($store_id, $language_code, $currency_code);

		$data['frenet_tracking_code'] = $tracking[Tracking::CODE] ?? '';
		$data['frenet_tracking_url'] = $tracking[Tracking::URL] ?? '';
		$data['tracking_code_max_length'] = Tracking::CODE_MAX_LENGTH;
		$data['tracking_url_max_length'] = Tracking::URL_MAX_LENGTH;
		$data['tracking_field'] = self::TRACKING_FIELD;
		$data['tracking_can_modify'] = $this->user->hasPermission('modify', self::ORDER_ROUTE);
		$data['tracking_order_id'] = $order_id;
		$data['tracking_history'] = $this->getLink($platform->getEventAction(self::ORDER_ROUTE, 'history'), $order);
		$data['tracking_call'] = $this->getLink($call_route, $order . '&' . $call_query);

		return $this->load->view(self::ROUTE . '_tracking', $data);
	}

	/**
	 * Comment of the order history for the saved code and link, or for their removal, in the language of the order.
	 *
	 * @param string $code
	 * @param string $url
	 * @param string $language_code
	 *
	 * @return string
	 */
	private function getTrackingComment(string $code, string $url, string $language_code): string {
		$language = $this->getOrderLanguage($language_code);

		if ($code === '') {
			return $language->get('text_tracking_comment_removed');
		}

		$comment = sprintf($language->get('text_tracking_comment'), $code);

		if ($url !== '') {
			$comment .= "\n" . sprintf($language->get('text_tracking_comment_url'), $url);
		}

		return $comment;
	}

	/**
	 * Texts of the module in the language of the order, else in English when the module has no file for that language.
	 *
	 * @param string $language_code
	 *
	 * @return Language
	 */
	private function getOrderLanguage(string $language_code): Language {
		$language = new Language(self::LANGUAGE_DEFAULT);

		foreach (array_unique([$language_code, self::LANGUAGE_DEFAULT]) as $code) {
			if (!preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $code)) {
				continue;
			}

			$language = new Language($code);
			$language->addPath(DIR_LANGUAGE);
			$language->addPath('extension/' . self::EXTENSION, DIR_EXTENSION . self::EXTENSION . '/admin/language/');
			$language->load(self::ROUTE);

			if ($language->get('text_tracking_comment') !== 'text_tracking_comment') {
				break;
			}
		}

		return $language;
	}

	/**
	 * Saved code and link of the order, empty when they cannot be read, so the order screens keep working.
	 *
	 * @param int $order_id
	 *
	 * @return array<string, string>
	 */
	private function findTracking(int $order_id): array {
		try {
			return $this->createTrackingStore()->find($order_id);
		} catch (Throwable $exception) {
			$this->createLog()->error(
				'Tracking of order ' . $order_id . ' could not be read: ' . $exception->getMessage()
			);

			return [];
		}
	}

	/**
	 * Admin link with plain ampersands, for the attributes the panel reads in JavaScript.
	 *
	 * @param string $route
	 * @param string $query
	 *
	 * @return string
	 */
	private function getLink(string $route, string $query): string {
		return str_replace('&amp;', '&', $this->url->link($route, $query));
	}

	/**
	 * Store of the tracking code and link of the orders.
	 *
	 * @return TrackingStore
	 */
	private function createTrackingStore(): TrackingStore {
		return new TrackingStore($this->db, DB_PREFIX);
	}

	/**
	 * Log of the module, with the debug messages only when the debug setting is on.
	 *
	 * @return FrenetLog
	 */
	private function createLog(): FrenetLog {
		return new FrenetLog(new CoreLog(FrenetLog::FILENAME), (new FrenetConfig($this->config))->isDebug());
	}

	/**
	 * Moves the 1.0.0 token to shipping_frenet_token and removes the 1.0.0 settings, telling whether it did.
	 *
	 * @return bool
	 */
	private function migrateLegacySettings(): bool {
		$settings = $this->model_setting_setting->getSetting('shipping_frenet');
		$legacy = array_intersect_key($settings, array_flip(self::LEGACY_SETTINGS));

		if (!$legacy) {
			return false;
		}

		if (trim((string)($settings['shipping_frenet_token'] ?? '')) === '') {
			$settings['shipping_frenet_token'] = trim((string)($settings['shipping_frenet_contrato_token'] ?? ''));
		}

		$this->model_setting_setting->editSetting('shipping_frenet', array_diff_key($settings, $legacy));

		return true;
	}

	/**
	 * Decimal number for an input, without trailing zeros.
	 *
	 * @param float $value
	 *
	 * @return string
	 */
	private function formatNumber(float $value): string {
		return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
	}
}
