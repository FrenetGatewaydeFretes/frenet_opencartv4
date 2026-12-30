<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Platform;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlatformTest extends TestCase {
	#[TestWith(['4.0.0.0'])]
	#[TestWith(['4.0.2.3'])]
	#[TestWith(['4.1.0.4'])]
	public function testBuildsRoutesWithTheSeparatorEveryReleaseAccepts(string $version): void {
		self::assertSame('extension/opencartfrenetv4/shipping/frenet|save', (new Platform($version))->getRoute('extension/opencartfrenetv4/shipping/frenet', 'save'));
	}

	#[TestWith(['4.0.0.0', '|'])]
	#[TestWith(['4.0.1.1', '|'])]
	#[TestWith(['4.0.2.0', '.'])]
	#[TestWith(['4.1.0.4', '.'])]
	public function testBuildsEventActionsWithTheSeparatorOfTheRelease(string $version, string $separator): void {
		self::assertSame('extension/opencartfrenetv4/shipping/frenet' . $separator . 'addSimulator', (new Platform($version))->getEventAction('extension/opencartfrenetv4/shipping/frenet', 'addSimulator'));
	}

	public function testPassesTheEventAsSeparateArgumentsOnTheFirstRelease(): void {
		self::assertSame(
			['frenet_simulator', 'Frenet simulator', 'catalog/view/product/product/after', 'extension/x|y', true, 0],
			(new Platform('4.0.0.0'))->getEventArguments('frenet_simulator', 'Frenet simulator', 'catalog/view/product/product/after', 'extension/x|y')
		);
	}

	#[TestWith(['4.0.1.0'])]
	#[TestWith(['4.1.0.4'])]
	public function testPassesTheEventAsOneArrayFromTheSecondRelease(string $version): void {
		self::assertSame(
			[[
				'code'        => 'frenet_simulator',
				'description' => 'Frenet simulator',
				'trigger'     => 'catalog/view/product/product/after',
				'action'      => 'extension/x.y',
				'status'      => false,
				'sort_order'  => 2
			]],
			(new Platform($version))->getEventArguments('frenet_simulator', 'Frenet simulator', 'catalog/view/product/product/after', 'extension/x.y', false, 2)
		);
	}

	#[TestWith(['4.0.0.0', 'admin/controller/sale/order|history/after'])]
	#[TestWith(['4.0.1.1', 'admin/controller/sale/order|history/after'])]
	#[TestWith(['4.0.2.0', 'admin/controller/sale/order.history/after'])]
	#[TestWith(['4.1.0.4', 'admin/controller/sale/order.history/after'])]
	public function testBuildsControllerTriggersWithTheSeparatorOfTheRelease(string $version, string $trigger): void {
		self::assertSame($trigger, (new Platform($version))->getControllerTrigger('admin', 'sale/order', 'history', 'after'));
	}

	#[TestWith(['4.0.0.0', 'catalog/model/checkout/order/getOrder/after'])]
	#[TestWith(['4.0.2.3', 'catalog/model/checkout/order/getOrder/after'])]
	#[TestWith(['4.1.0.0', 'catalog/model/checkout/order.getOrder/after'])]
	#[TestWith(['4.1.0.4', 'catalog/model/checkout/order.getOrder/after'])]
	public function testBuildsModelTriggersWithTheSeparatorOfTheRelease(string $version, string $trigger): void {
		self::assertSame($trigger, (new Platform($version))->getModelTrigger('catalog', 'checkout/order', 'getOrder', 'after'));
	}

	#[TestWith(['4.0.0.0', 'sale/order|call', 'action=sale/order|addHistory'])]
	#[TestWith(['4.0.1.1', 'sale/order|call', 'action=sale/order|addHistory'])]
	#[TestWith(['4.0.2.0', 'sale/order.call', 'action=sale/order.addHistory&store_id=2&language=pt-br'])]
	#[TestWith(['4.0.2.3', 'sale/order.call', 'action=sale/order.addHistory&store_id=2&language=pt-br'])]
	#[TestWith(['4.1.0.0', 'sale/order.call', 'call=history_add&store_id=2&language=pt-br&currency=BRL'])]
	#[TestWith(['4.1.0.4', 'sale/order.call', 'call=history_add&store_id=2&language=pt-br&currency=BRL'])]
	public function testBuildsTheHistoryCallOfTheRelease(string $version, string $route, string $query): void {
		self::assertSame([$route, $query], (new Platform($version))->getHistoryCall(2, 'pt-br', 'BRL'));
	}

	public function testEncodesTheStoreOfTheHistoryCall(): void {
		self::assertSame(['sale/order.call', 'call=history_add&store_id=0&language=en%26x&currency=US%20D'], (new Platform('4.1.0.4'))->getHistoryCall(0, 'en&x', 'US D'));
	}

	#[TestWith(['4.0.0.0', true, false])]
	#[TestWith(['4.0.2.3', true, false])]
	#[TestWith(['4.1.0.0', false, false])]
	#[TestWith(['4.1.0.3', false, true])]
	#[TestWith(['4.1.0.4', false, true])]
	public function testKnowsWherePromotionsAndSkuLive(string $version, bool $special_table, bool $sku_in_code): void {
		$platform = new Platform($version);

		self::assertSame($special_table, $platform->hasProductSpecialTable());
		self::assertSame($sku_in_code, $platform->hasSkuInProductCode());
	}

	public function testAddsEveryValueOfTheVariantOnTheFirstRelease(): void {
		self::assertSame(['226' => '15', '227' => '17'], (new Platform('4.0.0.0'))->getVariantOptions(['226' => '15', '227' => '17'], []));
	}

	#[TestWith(['4.0.1.0'])]
	#[TestWith(['4.0.2.1'])]
	public function testAddsTheValuesOfTheVariantListedInTheOverride(string $version): void {
		$platform = new Platform($version);

		self::assertSame(['226' => '15'], $platform->getVariantOptions(['226' => '15', '227' => '17'], ['226']));
		self::assertSame([], $platform->getVariantOptions(['226' => '15'], ['226' => '1']));
	}

	#[TestWith(['4.0.2.2'])]
	#[TestWith(['4.1.0.4'])]
	public function testAddsTheValuesOfTheVariantKeyedInTheOverride(string $version): void {
		$platform = new Platform($version);

		self::assertSame(['226' => '15'], $platform->getVariantOptions(['226' => '15', '227' => '17'], ['226' => '1']));
		self::assertSame([], $platform->getVariantOptions(['226' => '15'], ['226']));
	}

	#[TestWith(['4.0.0.0', false])]
	#[TestWith(['4.1.0.3', false])]
	#[TestWith(['4.1.0.4', true])]
	public function testKnowsWhetherTheCartButtonAddsTheVariantOrItsMaster(string $version, bool $variant): void {
		self::assertSame($variant, (new Platform($version))->addsVariantToCart());
	}

	public function testTreatsAnUnknownVersionAsTheFirstRelease(): void {
		$platform = new Platform('');

		self::assertSame('extension/x|y', $platform->getEventAction('extension/x', 'y'));
		self::assertCount(6, $platform->getEventArguments('code', 'description', 'trigger', 'action'));
		self::assertTrue($platform->hasProductSpecialTable());
		self::assertFalse($platform->hasSkuInProductCode());
	}

	public function testKeepsTheVersion(): void {
		self::assertSame('4.0.2.3', (new Platform('4.0.2.3'))->getVersion());
	}
}
