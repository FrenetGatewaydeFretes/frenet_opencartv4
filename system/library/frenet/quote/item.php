<?php
namespace Frenet\Quote;

/**
 * Cart line sent to the Frenet API: unit weight in kg, measures in cm, quantity, SKU, categories and unit price.
 */
class Item {
	public function __construct(
		private float $weight,
		private float $length,
		private float $height,
		private float $width,
		private int $quantity,
		private string $sku,
		private string $category,
		private float $value = 0.0
	) {}

	/**
	 * Weight of one unit in kilograms.
	 *
	 * @return float
	 */
	public function getWeight(): float {
		return $this->weight;
	}

	/**
	 * SKU sent to the Frenet API.
	 *
	 * @return string
	 */
	public function getSku(): string {
		return $this->sku;
	}

	/**
	 * Quantity of the line.
	 *
	 * @return int
	 */
	public function getQuantity(): int {
		return $this->quantity;
	}

	/**
	 * Selling price of one unit, the part of the declared value each unit adds to its package.
	 *
	 * @return float
	 */
	public function getValue(): float {
		return $this->value;
	}

	/**
	 * Same line with another quantity, for the part of it that goes in one package.
	 *
	 * @param int $quantity
	 *
	 * @return self
	 */
	public function withQuantity(int $quantity): self {
		$item = clone $this;
		$item->quantity = $quantity;

		return $item;
	}

	/**
	 * Item in the ShippingItemArray format of the Frenet API.
	 *
	 * @return array<string, bool|float|int|string>
	 */
	public function toArray(): array {
		return [
			'Weight'    => $this->weight,
			'Length'    => $this->length,
			'Height'    => $this->height,
			'Width'     => $this->width,
			'Diameter'  => 0,
			'SKU'       => $this->sku,
			'Category'  => $this->category,
			'isFragile' => false,
			'Quantity'  => $this->quantity
		];
	}
}
