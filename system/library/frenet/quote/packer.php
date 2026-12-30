<?php
namespace Frenet\Quote;

/**
 * Splits the cart lines into packages up to a weight, filling each one in cart order before opening the next, as the
 * Multi Quote of the Frenet module for Magento 2.
 */
final class Packer {
	/**
	 * @var int
	 */
	private const SCALE = 10000;

	/**
	 * @var int
	 */
	private const PRECISION = 6;

	/**
	 * Packages of the lines, splitting the quantity of a line between packages when it does not fit the current one.
	 *
	 * @param array<int, Item> $items
	 * @param float            $max_weight
	 *
	 * @throws Exception
	 *
	 * @return array<int, array<int, Item>>
	 */
	public static function pack(array $items, float $max_weight): array {
		foreach ($items as $item) {
			if ($item->getWeight() > $max_weight) {
				$message = 'one unit of ' . $item->getSku() . ' weighs ' . $item->getWeight()
					. ' kg, more than the package limit of ' . $max_weight . ' kg';

				throw new Exception($message);
			}
		}

		$capacity = (int)floor(self::scale($max_weight));
		$packages = [];

		foreach ($items as $item) {
			if ($packages === []) {
				$packages[] = [];
			}

			$last = count($packages) - 1;
			$quantity = $item->getQuantity();

			if ($item->getWeight() <= 0) {
				$packages[$last][] = $item;

				continue;
			}

			$unit = max(1, (int)ceil(self::scale($item->getWeight())));
			$per_package = intdiv($capacity, $unit);

			if ($per_package < 1) {
				$message = 'one unit of ' . $item->getSku() . ' does not fit a package of ' . $max_weight . ' kg';

				throw new Exception($message);
			}

			$remaining = max(0, (int)floor(self::scale($max_weight - self::weigh($packages[$last]))));
			$first = min($quantity, intdiv($remaining, $unit));
			$left = $quantity - $first;

			if ($first > 0) {
				$packages[$last][] = $item->withQuantity($first);
			}

			for ($full = intdiv($left, $per_package); $full > 0; $full--) {
				$packages[] = [$item->withQuantity($per_package)];
			}

			if ($left % $per_package > 0) {
				$packages[] = [$item->withQuantity($left % $per_package)];
			}
		}

		return $packages;
	}

	/**
	 * Weight in tenths of a gram, without the noise of the float multiplication.
	 *
	 * @param float $weight
	 *
	 * @return float
	 */
	private static function scale(float $weight): float {
		return round($weight * self::SCALE, self::PRECISION);
	}

	/**
	 * Weight of a package in kilograms.
	 *
	 * @param array<int, Item> $package
	 *
	 * @return float
	 */
	private static function weigh(array $package): float {
		$total = 0.0;

		foreach ($package as $item) {
			$total += $item->getWeight() * $item->getQuantity();
		}

		return $total;
	}
}
