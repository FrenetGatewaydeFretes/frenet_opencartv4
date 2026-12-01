<?php
declare(strict_types=1);

namespace Frenet\Tests;

use Frenet\Config;
use Opencart\System\Engine\Config as CoreConfig;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase {
	public function testReadsTheShippingFrenetSettings(): void {
		$config = $this->createConfig([
			'shipping_frenet_status'     => '1',
			'shipping_frenet_token'      => 'abc123',
			'shipping_frenet_postcode'   => '01310100',
			'shipping_frenet_msg_prazo'  => ' %s - em até %d dia(s) ',
			'shipping_frenet_sort_order' => '3'
		]);

		self::assertTrue($config->isEnabled());
		self::assertSame('abc123', $config->getToken());
		self::assertSame('01310100', $config->getOriginPostcode());
		self::assertSame('%s - em até %d dia(s)', $config->getDeliveryTimeMessage());
		self::assertSame(3, $config->getSortOrder());
	}

	public function testReturnsEmptyValuesWhenNothingIsSaved(): void {
		$config = $this->createConfig([]);

		self::assertFalse($config->isEnabled());
		self::assertSame('', $config->getToken());
		self::assertSame('', $config->getOriginPostcode());
		self::assertSame('', $config->getDeliveryTimeMessage());
		self::assertSame(0, $config->getSortOrder());
		self::assertFalse($config->isDebug());
	}

	public function testRemovesThePostcodeMaskAndTokenSpaces(): void {
		$config = $this->createConfig([
			'shipping_frenet_token'    => "  abc123 \n",
			'shipping_frenet_postcode' => '01310-100'
		]);

		self::assertSame('abc123', $config->getToken());
		self::assertSame('01310100', $config->getOriginPostcode());
	}

	public function testFallsBackToTheTokenOfVersionOneUntilTheSettingsAreSaved(): void {
		self::assertSame('legacy', $this->createConfig(['shipping_frenet_contrato_token' => ' legacy '])->getToken());
		self::assertSame('new', $this->createConfig(['shipping_frenet_token' => 'new', 'shipping_frenet_contrato_token' => 'legacy'])->getToken());
	}

	public function testReadsTheTimeoutTheAttemptsAndTheDebugSwitch(): void {
		$config = $this->createConfig(['shipping_frenet_timeout' => '8', 'shipping_frenet_attempts' => '2', 'shipping_frenet_debug' => '1']);

		self::assertSame(8, $config->getTimeout());
		self::assertSame(2, $config->getAttempts());
		self::assertTrue($config->isDebug());
	}

	public function testUsesTheDefaultTimeoutAndAttemptsWhenNothingIsSaved(): void {
		$config = $this->createConfig([]);

		self::assertSame(Config::TIMEOUT_DEFAULT, $config->getTimeout());
		self::assertSame(Config::ATTEMPTS_DEFAULT, $config->getAttempts());
	}

	#[TestWith(['0', Config::TIMEOUT_MIN, Config::ATTEMPTS_MIN])]
	#[TestWith(['1', Config::TIMEOUT_MIN, Config::ATTEMPTS_MIN])]
	#[TestWith(['99', Config::TIMEOUT_MAX, Config::ATTEMPTS_MAX])]
	#[TestWith(['-5', Config::TIMEOUT_MIN, Config::ATTEMPTS_MIN])]
	public function testKeepsTheTimeoutAndAttemptsWithinTheSupportedRange(string $saved, int $timeout, int $attempts): void {
		$config = $this->createConfig(['shipping_frenet_timeout' => $saved, 'shipping_frenet_attempts' => $saved]);

		self::assertSame($timeout, $config->getTimeout());
		self::assertSame($attempts, $config->getAttempts());
	}

	public function testUsesTheDefaultTimeoutAndAttemptsWhenTheSavedValueIsNotANumber(): void {
		$config = $this->createConfig(['shipping_frenet_timeout' => 'abc', 'shipping_frenet_attempts' => ['2']]);

		self::assertSame(Config::TIMEOUT_DEFAULT, $config->getTimeout());
		self::assertSame(Config::ATTEMPTS_DEFAULT, $config->getAttempts());
	}

	public function testReadsTheDeliveryTimeTheTaxClassAndTheGeoZone(): void {
		$config = $this->createConfig([
			'shipping_frenet_delivery_time'   => '0',
			'shipping_frenet_additional_days' => '2',
			'shipping_frenet_tax_class_id'    => '9',
			'shipping_frenet_geo_zone_id'     => '4'
		]);

		self::assertFalse($config->isDeliveryTimeShown());
		self::assertSame(2, $config->getAdditionalDays());
		self::assertSame(9, $config->getTaxClassId());
		self::assertSame(4, $config->getGeoZoneId());
		self::assertTrue($this->createConfig(['shipping_frenet_delivery_time' => '1'])->isDeliveryTimeShown());
	}

	public function testShowsTheDeliveryTimeWithoutExtraDaysTaxOrGeoZoneWhenNothingIsSaved(): void {
		$config = $this->createConfig([]);

		self::assertTrue($config->isDeliveryTimeShown());
		self::assertSame(0, $config->getAdditionalDays());
		self::assertSame(0, $config->getTaxClassId());
		self::assertSame(0, $config->getGeoZoneId());
	}

	public function testNeverReadsNegativeDaysOrIds(): void {
		$config = $this->createConfig(['shipping_frenet_additional_days' => '-3', 'shipping_frenet_tax_class_id' => '-1', 'shipping_frenet_geo_zone_id' => 'abc']);

		self::assertSame(0, $config->getAdditionalDays());
		self::assertSame(0, $config->getTaxClassId());
		self::assertSame(0, $config->getGeoZoneId());
	}

	public function testShowsTheSimulatorWithTheDefaultLimitWhenNothingIsSaved(): void {
		$config = $this->createConfig([]);

		self::assertTrue($config->isSimulatorEnabled());
		self::assertSame(Config::SIMULATOR_LIMIT_DEFAULT, $config->getSimulatorLimit());
	}

	public function testReadsTheSimulatorSettings(): void {
		$config = $this->createConfig(['shipping_frenet_simulator' => '0', 'shipping_frenet_simulator_limit' => '0']);

		self::assertFalse($config->isSimulatorEnabled());
		self::assertSame(0, $config->getSimulatorLimit());
		self::assertTrue($this->createConfig(['shipping_frenet_simulator' => '1'])->isSimulatorEnabled());
		self::assertSame(15, $this->createConfig(['shipping_frenet_simulator_limit' => '15'])->getSimulatorLimit());
	}

	#[TestWith(['-5', 0], 'negative')]
	#[TestWith(['abc', Config::SIMULATOR_LIMIT_DEFAULT], 'text')]
	public function testNeverReadsANegativeSimulatorLimit(string $saved, int $limit): void {
		self::assertSame($limit, $this->createConfig(['shipping_frenet_simulator_limit' => $saved])->getSimulatorLimit());
	}

	public function testReadsTheUnitClassesTheStoreOwnerMapped(): void {
		$config = $this->createConfig(['shipping_frenet_weight_class_id' => '5', 'shipping_frenet_length_class_id' => '3']);

		self::assertSame(5, $config->getWeightClassId());
		self::assertSame(3, $config->getLengthClassId());
		self::assertSame(0, $this->createConfig([])->getWeightClassId());
		self::assertSame(0, $this->createConfig([])->getLengthClassId());
	}

	public function testReadsTheDefaultUnitClassesOfTheStore(): void {
		$config = $this->createConfig(['config_weight_class_id' => '2', 'config_length_class_id' => 3]);

		self::assertSame(2, $config->getStoreWeightClassId());
		self::assertSame(3, $config->getStoreLengthClassId());
	}

	public function testReadsNoDefaultUnitClassWhenTheStoreHasNone(): void {
		$config = $this->createConfig(['config_weight_class_id' => 'kg', 'config_length_class_id' => '-1']);

		self::assertSame(0, $config->getStoreWeightClassId());
		self::assertSame(0, $config->getStoreLengthClassId());
		self::assertSame(0, $this->createConfig([])->getStoreWeightClassId());
	}

	public function testReadsTheVirtualFeeOnlyWhenItIsOnAndGreaterThanZero(): void {
		self::assertSame(4.9, $this->createConfig(['shipping_frenet_virtual_fee' => '1', 'shipping_frenet_virtual_fee_amount' => ' 4,90 '])->getVirtualFee());
		self::assertSame(12.5, $this->createConfig(['shipping_frenet_virtual_fee' => 1, 'shipping_frenet_virtual_fee_amount' => '12.5'])->getVirtualFee());
		self::assertSame(0.0, $this->createConfig(['shipping_frenet_virtual_fee' => '0', 'shipping_frenet_virtual_fee_amount' => '4.90'])->getVirtualFee());
		self::assertSame(0.0, $this->createConfig(['shipping_frenet_virtual_fee' => '1', 'shipping_frenet_virtual_fee_amount' => '-1'])->getVirtualFee());
		self::assertSame(0.0, $this->createConfig(['shipping_frenet_virtual_fee' => '1', 'shipping_frenet_virtual_fee_amount' => 'abc'])->getVirtualFee());
		self::assertSame(0.0, $this->createConfig([])->getVirtualFee());
	}

	public function testReadsTheVirtualFeeNameTrimmed(): void {
		self::assertSame('Embalagem &amp; manuseio', $this->createConfig(['shipping_frenet_virtual_fee_name' => ' Embalagem &amp; manuseio '])->getVirtualFeeName());
		self::assertSame('', $this->createConfig([])->getVirtualFeeName());
	}

	public function testReadsTheMinimumMeasuresAndTheDefaultWeight(): void {
		$config = $this->createConfig([
			'shipping_frenet_minimum_height' => '3',
			'shipping_frenet_minimum_width'  => '12,5',
			'shipping_frenet_minimum_length' => '18',
			'shipping_frenet_default_weight' => '0.3'
		]);

		self::assertSame(3.0, $config->getMinimumHeight());
		self::assertSame(12.5, $config->getMinimumWidth());
		self::assertSame(18.0, $config->getMinimumLength());
		self::assertSame(0.3, $config->getDefaultWeight());
	}

	public function testFallsBackToTheCorreiosMinimumsWhenTheValueIsEmptyOrNotPositive(): void {
		$config = $this->createConfig(['shipping_frenet_minimum_height' => '0', 'shipping_frenet_minimum_width' => '-4', 'shipping_frenet_minimum_length' => 'abc']);

		self::assertSame(Config::DEFAULT_HEIGHT, $config->getMinimumHeight());
		self::assertSame(Config::DEFAULT_WIDTH, $config->getMinimumWidth());
		self::assertSame(Config::DEFAULT_LENGTH, $config->getMinimumLength());
		self::assertSame(Config::DEFAULT_WEIGHT, $config->getDefaultWeight());
	}

	public function testParsesPositiveNumbersTypedInTheAdmin(): void {
		self::assertSame(12.5, Config::parsePositive(' 12,5 '));
		self::assertSame(0.0004, Config::parsePositive('0.0004'));
		self::assertSame(2.0, Config::parsePositive(2));
		self::assertNull(Config::parsePositive('0'));
		self::assertNull(Config::parsePositive('-3'));
		self::assertNull(Config::parsePositive('abc'));
		self::assertNull(Config::parsePositive(null));
		self::assertNull(Config::parsePositive(['1']));
	}

	public function testReadsAListAsEmptyAndKeepsBooleansAndNumbers(): void {
		$config = $this->createConfig(['shipping_frenet_token' => ['abc'], 'shipping_frenet_status' => true, 'shipping_frenet_sort_order' => 4]);

		self::assertSame('', $config->getToken());
		self::assertTrue($config->isEnabled());
		self::assertSame(4, $config->getSortOrder());
	}

	public function testKeepsThePackageSplitOffWithA30KgLimitUntilTheStoreOwnerChangesIt(): void {
		$config = $this->createConfig([]);

		self::assertFalse($config->isPackageSplitEnabled());
		self::assertSame(30.0, $config->getPackageMaxWeight());
		self::assertSame(5000, $config->getMaxUnitQuantity());
	}

	#[TestWith(['25,5', 25.5], 'comma decimals')]
	#[TestWith(['0', 30.0], 'zero')]
	#[TestWith(['-10', 30.0], 'negative')]
	#[TestWith(['abc', 30.0], 'not a number')]
	public function testReadsThePackageMaxWeight(string $value, float $weight): void {
		$config = $this->createConfig(['shipping_frenet_package_split' => '1', 'shipping_frenet_package_max_weight' => $value]);

		self::assertTrue($config->isPackageSplitEnabled());
		self::assertSame($weight, $config->getPackageMaxWeight());
	}

	#[TestWith(['', 5000], 'nothing saved')]
	#[TestWith(['0', 5000], 'zero')]
	#[TestWith(['-3', 5000], 'negative')]
	#[TestWith(['2.5', 5000], 'not a whole number')]
	#[TestWith(['120', 120], 'whole number')]
	public function testReadsTheMaximumQuantityPerLine(string $value, int $quantity): void {
		self::assertSame($quantity, $this->createConfig(['shipping_frenet_max_unit_quantity' => $value])->getMaxUnitQuantity());
	}

	/**
	 * Config filled with the given settings.
	 *
	 * @param array<string, mixed> $settings
	 *
	 * @return Config
	 */
	private function createConfig(array $settings): Config {
		$core = new CoreConfig();

		foreach ($settings as $key => $value) {
			$core->set($key, $value);
		}

		return new Config($core);
	}
}
