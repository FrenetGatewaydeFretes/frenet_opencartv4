<?php
namespace Opencart\Admin\Controller\Extension\Opencartfrenetv4\Total;

use Frenet\Platform;
use Opencart\System\Engine\Controller;

/**
 * Frenet order total: charges the virtual products fee on carts without shipped products; the fee is set in Frenet.
 */
class Frenet extends Controller {
	/**
	 * @var string
	 */
	private const ROUTE = 'extension/opencartfrenetv4/total/frenet';

	/**
	 * @var string
	 */
	private const SHIPPING_ROUTE = 'extension/opencartfrenetv4/shipping/frenet';

	/**
	 * Form with the position of the total and a link to the Frenet settings, where the fee is turned on.
	 *
	 * @return void
	 */
	public function index(): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$user_token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $user_token)],
			[
				'text' => $this->language->get('text_extension'),
				'href' => $this->url->link('marketplace/extension', $user_token . '&type=total')
			],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link(self::ROUTE, $user_token)]
		];

		$data['save'] = $this->url->link((new Platform(VERSION))->getRoute(self::ROUTE, 'save'), $user_token);
		$data['back'] = $this->url->link('marketplace/extension', $user_token . '&type=total');
		$data['shipping_settings'] = $this->url->link(self::SHIPPING_ROUTE, $user_token);
		$data['total_frenet_sort_order'] = (int)$this->config->get('total_frenet_sort_order');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	/**
	 * Saves the position of the total, keeping it on, and answers JSON.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->user->hasPermission('modify', self::ROUTE)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$sort_order = (int)($this->request->post['total_frenet_sort_order'] ?? 0);

			$this->saveSettings($sort_order);

			$json['success'] = $this->language->get('text_success');
			$json['total_frenet_sort_order'] = $sort_order;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput((string)json_encode($json));
	}

	/**
	 * Turns the total on in the position of the shipping total, when the core or the Frenet settings install it.
	 *
	 * @return void
	 */
	public function install(): void {
		$this->saveSettings((int)$this->config->get('total_shipping_sort_order'));
	}

	/**
	 * Saves the total as on, in the position given.
	 *
	 * @param int $sort_order
	 *
	 * @return void
	 */
	private function saveSettings(int $sort_order): void {
		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('total_frenet', [
			'total_frenet_status'     => 1,
			'total_frenet_sort_order' => $sort_order
		]);
	}
}
