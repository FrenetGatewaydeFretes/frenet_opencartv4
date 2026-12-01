<?php
declare(strict_types=1);

namespace Frenet\Tests\Quote;

use Frenet\Quote\Item;
use Frenet\Quote\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase {
	public function testBuildsTheBodyOfTheFrenetApi(): void {
		$request = new Request('01310100', '20040020', 'BR', 150.5, 'DESCONTO10', [new Item(0.5, 16.0, 2.0, 11.0, 3, 'CAM-AZ-M', 'Moda|Camisetas')], '4.1.0.4');

		self::assertSame([
			'SellerCEP'            => '01310100',
			'RecipientCEP'         => '20040020',
			'RecipientDocument'    => '',
			'RecipientCountry'     => 'BR',
			'ShipmentInvoiceValue' => 150.5,
			'Coupom'               => 'DESCONTO10',
			'PlatformName'         => 'OpenCart4',
			'PlatformVersion'      => '4.1.0.4',
			'ShippingItemArray'    => [[
				'Weight'    => 0.5,
				'Length'    => 16.0,
				'Height'    => 2.0,
				'Width'     => 11.0,
				'Diameter'  => 0,
				'SKU'       => 'CAM-AZ-M',
				'Category'  => 'Moda|Camisetas',
				'isFragile' => false,
				'Quantity'  => 3
			]]
		], $request->toArray());
	}

	public function testBuildsThePackageRequestWithTheValueOfItsItems(): void {
		$request = new Request('01310100', '20040020', 'BR', 270.0, 'DESCONTO10', [new Item(15.0, 40.0, 30.0, 30.0, 3, 'SACO', 'Rações', 90.0)], '4.1.0.4');
		$package = $request->withItems([new Item(15.0, 40.0, 30.0, 30.0, 2, 'SACO', 'Rações', 90.33)]);

		self::assertSame(180.66, $package->toArray()['ShipmentInvoiceValue']);
		self::assertSame(2, $package->getItems()[0]->getQuantity());
		self::assertSame('DESCONTO10', $package->toArray()['Coupom']);
		self::assertSame(270.0, $request->toArray()['ShipmentInvoiceValue']);
		self::assertSame(3, $request->getItems()[0]->getQuantity());
	}
}
