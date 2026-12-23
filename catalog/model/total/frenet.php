<?php
namespace Opencart\Catalog\Model\Extension\Opencartfrenetv4\Total;

use Frenet\Config as FrenetConfig;
use Frenet\GeoZone;
use Frenet\VirtualFee;
use Opencart\System\Engine\Model;

/**
 * Frenet order total: the virtual products fee in a line of its own, which a free shipping coupon does not discount as it discounts the shipping.
 */
class Frenet extends Model {
	/**
	 * Adds the virtual products fee and its tax to the totals: always without shipped products, otherwise only with a Frenet rate.
	 *
	 * @param array<int, array<string, mixed>> $totals
	 * @param array<int, float>                $taxes
	 * @param float                            $total
	 *
	 * @return void
	 */
	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		$this->autoloader->register('Frenet', DIR_EXTENSION . 'opencartfrenetv4/system/library/frenet/');

		$config = new FrenetConfig($this->config);

		if (!$config->isEnabled()) {
			return;
		}

		$virtual_fee = new VirtualFee($config);
		$fee = $virtual_fee->getAmount($this->cart->getProducts(), $this->session->data['shipping_method'] ?? null);

		if ($fee <= 0 || (!$this->cart->hasShipping() && !$this->isInGeoZone($config->getGeoZoneId()))) {
			return;
		}

		$this->load->language('extension/opencartfrenetv4/total/frenet');

		$totals[] = [
			'extension'  => 'opencartfrenetv4',
			'code'       => 'frenet',
			'title'      => $virtual_fee->getName($this->language->get('text_frenet_virtual_fee')),
			'value'      => $fee,
			'sort_order' => (int)$this->config->get('total_frenet_sort_order')
		];

		foreach ($this->tax->getRates($fee, $config->getTaxClassId()) as $tax_rate) {
			$tax_rate_id = (int)$tax_rate['tax_rate_id'];

			$taxes[$tax_rate_id] = ($taxes[$tax_rate_id] ?? 0.0) + (float)$tax_rate['amount'];
		}

		$total += $fee;
	}

	/**
	 * Whether the payment address of a cart without shipping, or the store address before the buyer gives one, is in the Frenet geo zone.
	 *
	 * @param int $geo_zone_id
	 *
	 * @return bool
	 */
	private function isInGeoZone(int $geo_zone_id): bool {
		if ($geo_zone_id === 0) {
			return true;
		}

		$address = $this->session->data['payment_address'] ?? [
			'country_id' => $this->config->get('config_country_id'),
			'zone_id'    => $this->config->get('config_zone_id')
		];

		return (new GeoZone($this->db, DB_PREFIX))->contains($geo_zone_id, is_array($address) ? $address : []);
	}
}
