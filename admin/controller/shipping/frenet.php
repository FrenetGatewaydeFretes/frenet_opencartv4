<?php
namespace Opencart\Admin\Controller\Extension\Opencartfrenetv4\Shipping;

use Frenet\Config as FrenetConfig;
use Frenet\Log as FrenetLog;
use Frenet\Module;
use Frenet\Permission;
use Frenet\Platform;
use Frenet\Postcode;
use Frenet\Simulator\RateLimit;
use Frenet\UnitClass;
use Opencart\System\Engine\Controller;
use Opencart\System\Library\Log as CoreLog;
use Throwable;

/**
 * Frenet shipping settings: the form, its AJAX save, the move of the settings of version 1.0.0 and the simulator event.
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
	private const EVENT_CODE = 'frenet_simulator';

	/**
	 * @var string
	 */
	private const EVENT_TRIGGER = 'catalog/view/product/product/after';

	/**
	 * @var string
	 */
	private const EVENT_DESCRIPTION = 'Frenet shipping simulator on the product page';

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
			$this->installSimulator();
		}

		$user_token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $user_token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $user_token . '&type=shipping')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $user_token)]
		];

		$platform = new Platform(VERSION);

		$data['save'] = $this->url->link($platform->getRoute(self::ROUTE, 'save'), $user_token);
		$data['alert_url'] = $this->url->link($platform->getRoute(self::ROUTE, 'alert'), $user_token);
		$data['back'] = $this->url->link('marketplace/extension', $user_token . '&type=shipping');

		$config = new FrenetConfig($this->config);
		$units = new UnitClass($this->db, DB_PREFIX);

		$data['alert'] = $this->load->view(self::ROUTE . '_alert', $this->getAlerts($config->getGeoZoneId()));
		$data['token_saved'] = $this->model_setting_setting->getValue('shipping_frenet_token') !== '';
		$data['shipping_frenet_status'] = $config->isEnabled();
		$data['shipping_frenet_postcode'] = Postcode::format($config->getOriginPostcode()) ?? $config->getOriginPostcode();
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
		$data['shipping_frenet_virtual_fee_amount'] = $this->formatAmount(FrenetConfig::parsePositive($this->config->get('shipping_frenet_virtual_fee_amount')));
		$data['shipping_frenet_virtual_fee_name'] = html_entity_decode($config->getVirtualFeeName(), ENT_COMPAT, 'UTF-8');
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

			if ((!empty($post['shipping_frenet_virtual_fee']) || $virtual_fee_amount !== '') && FrenetConfig::parsePositive($virtual_fee_amount) === null) {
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

			if ($values['shipping_frenet_package_split'] === '1' && (float)$values['shipping_frenet_package_max_weight'] > FrenetConfig::CORREIOS_MAX_WEIGHT) {
				$adjusted[] = sprintf($this->language->get('text_package_over_correios'), $this->formatNumber(FrenetConfig::CORREIOS_MAX_WEIGHT));
			}

			$virtual_fee = FrenetConfig::parsePositive($values['shipping_frenet_virtual_fee_amount']);

			$values['shipping_frenet_virtual_fee'] = $values['shipping_frenet_virtual_fee'] === '1' ? '1' : '0';
			$values['shipping_frenet_virtual_fee_amount'] = $virtual_fee !== null ? $this->formatNumber($virtual_fee) : '';

			$this->model_setting_setting->editSetting('shipping_frenet', $values);

			if ($values['shipping_frenet_virtual_fee'] === '1' && $this->installTotal()) {
				$adjusted[] = $this->language->get('text_total_installed');
			}

			$json['success'] = implode(' ', array_merge([$this->language->get('text_success')], $adjusted));
			$json['shipping_frenet_token'] = '';
			$json['shipping_frenet_virtual_fee_amount'] = $this->formatAmount($virtual_fee);

			foreach (array_merge(['shipping_frenet_postcode', 'shipping_frenet_additional_days', 'shipping_frenet_simulator_limit', 'shipping_frenet_max_unit_quantity'], array_keys($this->getRanges()), array_keys($this->getMinimums())) as $field) {
				$json[$field] = $values[$field];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput((string)json_encode($json));
	}

	/**
	 * Registers the simulator event and creates the table of its limit, when Frenet is installed.
	 *
	 * @return void
	 */
	public function install(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->installSimulator();
	}

	/**
	 * Removes the simulator event, the table of its limit and the Frenet order total, when Frenet is uninstalled.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);

		$this->load->model('setting/extension');

		$this->model_setting_extension->uninstall('total', self::TOTAL_CODE);

		(new Permission($this->db, DB_PREFIX))->remove(self::TOTAL_ROUTE);

		try {
			RateLimit::dropTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			(new FrenetLog(new CoreLog(FrenetLog::FILENAME), false))->error('Simulator limit table could not be removed: ' . $exception->getMessage());
		}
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

		$this->response->setOutput($this->load->view(self::ROUTE . '_alert', $this->getAlerts((int)$this->model_setting_setting->getValue('shipping_frenet_geo_zone_id'))));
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
				$adjusted[] = sprintf($this->language->get('text_adjusted'), $this->language->get($label), $value, $min, $max);
			}

			$values[$field] = (string)$value;
		}

		$days = $values['shipping_frenet_additional_days'];
		$additional_days = ctype_digit($days) ? (int)$days : 0;

		if ($days !== '' && (string)$additional_days !== $days) {
			$adjusted[] = sprintf($this->language->get('text_adjusted_min'), $this->language->get('entry_additional_days'), $additional_days);
		}

		$values['shipping_frenet_additional_days'] = (string)$additional_days;

		$simulator_limit = $values['shipping_frenet_simulator_limit'];
		$values['shipping_frenet_simulator_limit'] = (string)($simulator_limit !== '' ? (int)$simulator_limit : FrenetConfig::SIMULATOR_LIMIT_DEFAULT);

		$max_quantity = $values['shipping_frenet_max_unit_quantity'];
		$valid_quantity = ctype_digit($max_quantity) && (int)$max_quantity > 0;

		if ($max_quantity !== '' && !$valid_quantity) {
			$adjusted[] = sprintf($this->language->get('text_default_used'), $this->language->get('entry_max_unit_quantity'), FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT);
		}

		$values['shipping_frenet_max_unit_quantity'] = (string)($valid_quantity ? (int)$max_quantity : FrenetConfig::MAX_UNIT_QUANTITY_DEFAULT);

		foreach ($this->getMinimums() as $field => [$label, $default]) {
			$value = FrenetConfig::parsePositive($values[$field]);

			if ($value === null) {
				$adjusted[] = sprintf($this->language->get('text_default_used'), $this->language->get($label), $this->formatNumber($default));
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
			'shipping_frenet_timeout'  => ['entry_timeout', FrenetConfig::TIMEOUT_MIN, FrenetConfig::TIMEOUT_MAX, FrenetConfig::TIMEOUT_DEFAULT],
			'shipping_frenet_attempts' => ['entry_attempts', FrenetConfig::ATTEMPTS_MIN, FrenetConfig::ATTEMPTS_MAX, FrenetConfig::ATTEMPTS_DEFAULT]
		];
	}

	/**
	 * Decimal settings that must be greater than zero: label and default of each.
	 *
	 * @return array<string, array{string, float}>
	 */
	private function getMinimums(): array {
		return [
			'shipping_frenet_minimum_height'     => ['entry_minimum_height', FrenetConfig::DEFAULT_HEIGHT],
			'shipping_frenet_minimum_width'      => ['entry_minimum_width', FrenetConfig::DEFAULT_WIDTH],
			'shipping_frenet_minimum_length'     => ['entry_minimum_length', FrenetConfig::DEFAULT_LENGTH],
			'shipping_frenet_default_weight'     => ['entry_default_weight', FrenetConfig::DEFAULT_WEIGHT],
			'shipping_frenet_package_max_weight' => ['entry_package_max_weight', FrenetConfig::PACKAGE_MAX_WEIGHT_DEFAULT]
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

		return number_format($value, max(2, $decimals), in_array($decimal_point, [',', '.'], true) ? $decimal_point : '.', '');
	}

	/**
	 * Registers the simulator event with the route separator of this release and creates the table of the limit per IP.
	 *
	 * @return void
	 */
	private function installSimulator(): void {
		$platform = new Platform(VERSION);
		$action = $platform->getEventAction(self::ROUTE, 'addSimulator');

		$this->load->model('setting/event');

		$event = $this->model_setting_event->getEventByCode(self::EVENT_CODE);

		if (!$event || $event['trigger'] !== self::EVENT_TRIGGER || $event['action'] !== $action) {
			$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);
			$this->model_setting_event->addEvent(...$platform->getEventArguments(self::EVENT_CODE, self::EVENT_DESCRIPTION, self::EVENT_TRIGGER, $action));
		}

		try {
			RateLimit::createTable($this->db, DB_PREFIX);
		} catch (Throwable $exception) {
			(new FrenetLog(new CoreLog(FrenetLog::FILENAME), false))->error('Simulator limit table could not be created, the simulator quotes without the limit until it can: ' . $exception->getMessage());
		}
	}

	/**
	 * Moves the token saved by version 1.0.0 to shipping_frenet_token and removes the settings of 1.0.0, telling whether it did.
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
