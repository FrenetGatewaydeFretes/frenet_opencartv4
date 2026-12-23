<?php
namespace Frenet;

/**
 * Virtual products fee of a cart: the fixed fee of the settings, charged once when the cart has a product that is not shipped.
 */
final class VirtualFee {
	public function __construct(private Config $config) {}

	/**
	 * Fee charged on the cart: 0 when the fee is off, no product is virtual or shipped products go without a Frenet rate.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 * @param mixed                                   $shipping_method
	 *
	 * @return float
	 */
	public function getAmount(array $products, mixed $shipping_method = null): float {
		$fee = $this->config->getVirtualFee();

		if ($fee <= 0 || !$this->hasProduct($products, false)) {
			return 0.0;
		}

		if ($this->hasProduct($products, true) && !self::isFrenetMethod($shipping_method)) {
			return 0.0;
		}

		return $fee;
	}

	/**
	 * Name of the fee shown to the buyer: the one of the settings, or the default of the store language when it is blank.
	 *
	 * @param string $default
	 *
	 * @return string
	 */
	public function getName(string $default): string {
		$name = $this->config->getVirtualFeeName();

		return $name !== '' ? $name : $default;
	}

	/**
	 * Whether the cart has a product with the quantity above zero that is shipped, or not shipped.
	 *
	 * @param array<int|string, array<string, mixed>> $products
	 * @param bool                                    $shipped
	 *
	 * @return bool
	 */
	private function hasProduct(array $products, bool $shipped): bool {
		foreach ($products as $product) {
			$quantity = $product['quantity'] ?? 0;

			if (is_numeric($quantity) && $quantity > 0 && (bool)($product['shipping'] ?? true) === $shipped) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the shipping method of the session, an array since OpenCart 4.0.2.0 and its code before, is a Frenet rate.
	 *
	 * @param mixed $shipping_method
	 *
	 * @return bool
	 */
	private static function isFrenetMethod(mixed $shipping_method): bool {
		$code = is_array($shipping_method) ? ($shipping_method['code'] ?? '') : $shipping_method;

		return is_string($code) && str_starts_with($code, 'frenet.');
	}
}
