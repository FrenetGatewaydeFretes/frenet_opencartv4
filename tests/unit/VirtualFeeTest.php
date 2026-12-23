<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Config;
use Frenet\VirtualFee;
use Opencart\System\Engine\Config as CoreConfig;
use PHPUnit\Framework\TestCase;

final class VirtualFeeTest extends TestCase {
	private const SHIPPED = ['product_id' => 40, 'quantity' => 1, 'shipping' => '1'];

	private const NOT_SHIPPED = ['product_id' => 49, 'quantity' => 1, 'shipping' => '0'];

	private const FRENET_METHOD = ['code' => 'frenet.PAC', 'cost' => 25.9];

	public function testChargesTheFeeOnceForACartWithOnlyProductsThatAreNotShipped(): void {
		$fee = $this->createFee('1', '4,90');

		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED]));
		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED, ['quantity' => 3] + self::NOT_SHIPPED]));
		self::assertSame(4.9, $fee->getAmount([self::NOT_SHIPPED], ['code' => 'flat.flat']));
	}

	public function testChargesTheFeeOnceForAMixedCartOnlyWithAFrenetRate(): void {
		$fee = $this->createFee('1', '4.90');
		$products = [self::SHIPPED, self::NOT_SHIPPED, ['quantity' => 3] + self::NOT_SHIPPED];

		self::assertSame(4.9, $fee->getAmount($products, self::FRENET_METHOD));
		self::assertSame(4.9, $fee->getAmount($products, 'frenet.PAC'));
		self::assertSame(0.0, $fee->getAmount($products));
		self::assertSame(0.0, $fee->getAmount($products, ['code' => 'flat.flat']));
		self::assertSame(0.0, $fee->getAmount($products, 'flat.flat'));
		self::assertSame(0.0, $fee->getAmount($products, ['code' => 'xfrenet.PAC']));
		self::assertSame(0.0, $fee->getAmount($products, ['code' => ['frenet.PAC']]));
	}

	public function testDoesNotChargeTheFeeWhenEveryProductIsShipped(): void {
		$fee = $this->createFee('1', '4.90');

		self::assertSame(0.0, $fee->getAmount([self::SHIPPED]));
		self::assertSame(0.0, $fee->getAmount([self::SHIPPED], self::FRENET_METHOD));
		self::assertSame(0.0, $fee->getAmount([]));
		self::assertSame(0.0, $fee->getAmount([['quantity' => 0] + self::NOT_SHIPPED]));
		self::assertSame(0.0, $fee->getAmount([['quantity' => 'abc'] + self::NOT_SHIPPED]));
		self::assertSame(0.0, $fee->getAmount([['product_id' => 49, 'quantity' => 1]]));
	}

	public function testDoesNotChargeTheFeeWhenItIsOff(): void {
		self::assertSame(0.0, $this->createFee('0', '4.90')->getAmount([self::NOT_SHIPPED]));
		self::assertSame(0.0, $this->createFee('1', '0')->getAmount([self::NOT_SHIPPED]));
		self::assertSame(0.0, $this->createFee('', '')->getAmount([self::NOT_SHIPPED]));
		self::assertSame(0.0, $this->createFee('0', '4.90')->getAmount([self::SHIPPED, self::NOT_SHIPPED], self::FRENET_METHOD));
	}

	public function testNamesTheFeeWithTheSettingsOrTheDefaultOfTheStoreLanguage(): void {
		self::assertSame('Taxa de ativação', $this->createFee('1', '4.90', ' Taxa de ativação ')->getName('Taxa de processamento do pedido'));
		self::assertSame('Taxa de processamento do pedido', $this->createFee('1', '4.90', '  ')->getName('Taxa de processamento do pedido'));
	}

	/**
	 * Fee with the switch, the amount and the name saved in the settings.
	 *
	 * @param string $status
	 * @param string $amount
	 * @param string $name
	 *
	 * @return VirtualFee
	 */
	private function createFee(string $status, string $amount, string $name = ''): VirtualFee {
		$core = new CoreConfig();
		$core->set('shipping_frenet_virtual_fee', $status);
		$core->set('shipping_frenet_virtual_fee_amount', $amount);
		$core->set('shipping_frenet_virtual_fee_name', $name);

		return new VirtualFee(new Config($core));
	}
}
