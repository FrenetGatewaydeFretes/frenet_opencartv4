<?php
namespace Frenet\Quote;

use Frenet\Config;
use Frenet\Postcode;
use Opencart\System\Library\Cart\Length;
use Opencart\System\Library\Cart\Weight;

/**
 * Turns the OpenCart cart and shipping address into a quote request with the shipped products only, in kg and cm.
 */
class Builder {
	/**
	 * @var array<int, array<string, int>>
	 */
	private array $unknown_units = [];

	public function __construct(
		private Config $config,
		private Weight $weight,
		private Length $length,
		private int $weight_class_id,
		private int $length_class_id,
		private string $platform_version
	) {}

	/**
	 * Request for the products of Cart::getProducts() that require shipping, whose weight and total are line totals.
	 *
	 * @param array<string, mixed>                             $address
	 * @param array<int|string, array<string, mixed>>          $products
	 * @param array<int, array{sku: string, category: string}> $catalog
	 * @param string                                           $coupon
	 *
	 * @throws Exception
	 *
	 * @return Request
	 */
	public function build(array $address, array $products, array $catalog, string $coupon): Request {
		if ($this->weight->getUnit($this->weight_class_id) === '') {
			$message = $this->weight_class_id === 0
				? 'The store has no weight class with the unit kg: choose the kilogram class in the Frenet settings'
				: 'The weight class mapped to kilograms does not exist: ' . $this->weight_class_id;

			throw new Exception($message);
		}

		if ($this->length->getUnit($this->length_class_id) === '') {
			$message = $this->length_class_id === 0
				? 'The store has no length class with the unit cm: choose the centimetre class in the Frenet settings'
				: 'The length class mapped to centimetres does not exist: ' . $this->length_class_id;

			throw new Exception($message);
		}

		$this->unknown_units = [];
		$default_weight = $this->config->getDefaultWeight();
		$minimum_length = $this->config->getMinimumLength();
		$minimum_height = $this->config->getMinimumHeight();
		$minimum_width = $this->config->getMinimumWidth();
		$max_quantity = $this->config->getMaxUnitQuantity();

		$items = [];
		$invoice_value = 0.0;

		foreach ($this->filterShipped($products) as $product) {
			$quantity = (int)$this->getNumber($product['quantity'] ?? 0);
			$details = $catalog[(int)$this->getNumber($product['product_id'] ?? 0)]
				?? ['sku' => $this->decode($product['model'] ?? ''), 'category' => ''];
			$weight_class_id = $this->getKnownClass(
				$this->weight,
				'weight_class_id',
				['weight'],
				$product,
				$this->config->getStoreWeightClassId(),
				$this->weight_class_id
			);
			$length_class_id = $this->getKnownClass(
				$this->length,
				'length_class_id',
				['length', 'height', 'width'],
				$product,
				$this->config->getStoreLengthClassId(),
				$this->length_class_id
			);
			$weight = $this->toKilograms($this->getNumber($product['weight'] ?? 0) / $quantity, $weight_class_id);
			$unit_value = $this->getNumber($product['total'] ?? 0) / $quantity;
			$quoted = min($quantity, $max_quantity);

			$items[] = new Item(
				$weight > 0 ? $weight : $default_weight,
				$this->atLeast(
					$this->toCentimetres($this->getNumber($product['length'] ?? 0), $length_class_id),
					$minimum_length
				),
				$this->atLeast(
					$this->toCentimetres($this->getNumber($product['height'] ?? 0), $length_class_id),
					$minimum_height
				),
				$this->atLeast(
					$this->toCentimetres($this->getNumber($product['width'] ?? 0), $length_class_id),
					$minimum_width
				),
				$quoted,
				$details['sku'],
				$details['category'],
				$unit_value
			);

			$invoice_value += $unit_value * $quoted;
		}

		if ($items === []) {
			throw new Exception('No product in the cart requires shipping');
		}

		$country = $this->decode($address['iso_code_2'] ?? '');

		return new Request(
			$this->config->getOriginPostcode(),
			(string)preg_replace('/\D/', '', $this->decode($address['postcode'] ?? '')),
			$country !== '' ? $country : Postcode::COUNTRY,
			round($invoice_value, 2),
			$coupon,
			$items,
			$this->platform_version
		);
	}

	/**
	 * Products of the last request whose weight or length class the store does not have, with the class used instead.
	 *
	 * @return array<int, array<string, int>>
	 */
	public function getUnknownUnits(): array {
		return $this->unknown_units;
	}

	/**
	 * Products of Cart::getProducts() that go into the quote: the ones that require shipping.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 *
	 * @return array<int|string, array<string, mixed>>
	 */
	public function filterShipped(array $products): array {
		return array_filter(
			$products,
			fn (array $product): bool => $this->getNumber($product['quantity'] ?? 0) >= 1
				&& (bool)($product['shipping'] ?? false)
		);
	}

	/**
	 * Class of the line when the store has it or nothing is measured, else the store default class, else Frenet's.
	 *
	 * @param Length|Weight        $unit
	 * @param string               $field
	 * @param array<int, string>   $measures
	 * @param array<string, mixed> $product
	 * @param int                  $store_class_id
	 * @param int                  $frenet_class_id
	 *
	 * @return int
	 */
	private function getKnownClass(
		Length|Weight $unit,
		string $field,
		array $measures,
		array $product,
		int $store_class_id,
		int $frenet_class_id
	): int {
		$class_id = (int)$this->getNumber($product[$field] ?? 0);
		$measured = array_filter(
			$measures,
			fn (string $measure): bool => $this->getNumber($product[$measure] ?? 0) > 0
		);

		if ($measured === [] || $unit->getUnit($class_id) !== '') {
			return $class_id;
		}

		$known = $unit->getUnit($store_class_id) !== '' ? $store_class_id : $frenet_class_id;

		$this->unknown_units[] = [
			'product_id'     => (int)$this->getNumber($product['product_id'] ?? 0),
			$field           => $class_id,
			'converted_from' => $known
		];

		return $known;
	}

	/**
	 * Measure raised to the minimum and rounded to tenths of a millimetre.
	 *
	 * @param float $value
	 * @param float $minimum
	 *
	 * @return float
	 */
	private function atLeast(float $value, float $minimum): float {
		return round(max($value, $minimum), 2);
	}

	/**
	 * Weight converted by the core from the class of the product to the kilogram class, without the conversion noise.
	 *
	 * @param float $value
	 * @param int   $from
	 *
	 * @return float
	 */
	private function toKilograms(float $value, int $from): float {
		return round($this->weight->convert($value, $from, $this->weight_class_id), 6);
	}

	/**
	 * Measure converted by the core from the class of the product to the centimetre class.
	 *
	 * @param float $value
	 * @param int   $from
	 *
	 * @return float
	 */
	private function toCentimetres(float $value, int $from): float {
		return $this->length->convert($value, $from, $this->length_class_id);
	}

	/**
	 * Number of a cart field, zero when it is empty or not a number.
	 *
	 * @param mixed $value
	 *
	 * @return float
	 */
	private function getNumber(mixed $value): float {
		return is_numeric($value) ? (float)$value : 0.0;
	}

	/**
	 * Plain text of a cart or address value, which OpenCart keeps HTML-escaped.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	private function decode(mixed $value): string {
		return is_scalar($value) ? trim(html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8')) : '';
	}
}
